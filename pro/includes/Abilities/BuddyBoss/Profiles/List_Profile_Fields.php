<?php
/**
 * Ability: buddyboss/list-profile-fields
 *
 * The xProfile schema — field groups with their fields nested inside.
 *
 * Built on `xprofile/groups` with `fetch_fields`, not on the flat
 * `xprofile/fields` collection, because the grouping is not decoration: a field
 * is addressed by id but *belongs* to a group, group deletion takes every field
 * in it, and BuddyBoss's own profile screens are laid out group by group. An
 * agent that only saw a flat list would have no way to see that structure.
 *
 * This is a resolver, so it carries the two things a subsequent write needs and
 * a rendered profile does not: the field `type`, which decides what shape a
 * value must take, and the permitted `options` for the field types that
 * constrain their values.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Profiles
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Profiles;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Profile_Fields extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-profile-fields',
			'slug_label'     => __( 'BuddyBoss List Profile Fields', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-profile-fields',
			'args'           => array(
				'label'               => __( 'List the xProfile field groups and fields', 'devxpert-pro' ),
				'description'         => __( 'Returns this community\'s profile schema: each field group with its fields nested inside, and for every field the id, type, whether it is required, and the options a value must be chosen from. Call this before writing profile data — the field id is what a write addresses, and the type decides what shape the value has to take. Pass user_id to get one member\'s current values alongside the schema, which is what you want when editing rather than surveying. Field groups matter beyond layout: deleting a group deletes every field inside it.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'user_id'           => array(
							'type'        => 'integer',
							'description' => 'Include this member\'s current value for each field. Omit to return the schema alone.',
						),
						'member_type'       => array(
							'type'        => 'string',
							'description' => 'Only the groups shown to this profile type. See list-community-taxonomies.',
						),
						'hide_empty_groups' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Omit groups that contain no fields.',
						),
						'profile_group_id'  => array(
							'type'        => 'integer',
							'description' => 'Return only this one field group.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'data'    => array( 'type' => 'object' ),
					),
				),
				'meta'                => array(
					'devxpert' => array(
						'sub_group' => 'profiles',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'xprofile' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$user_id = isset( $input['user_id'] ) ? (int) $input['user_id'] : 0;

			$params = array(
				'fetch_fields'      => true,
				'hide_empty_groups' => ! empty( $input['hide_empty_groups'] ),
				'per_page'          => 100,
			);

			// Values only come back when a user is named — asking for field data
			// without one makes BuddyBoss fall back to the logged-in user, which
			// would quietly return the operator's own profile as if it were the
			// schema's default.
			if ( $user_id > 0 ) {
				$params['user_id']          = $user_id;
				$params['fetch_field_data'] = true;
			}

			if ( ! empty( $input['profile_group_id'] ) ) {
				$params['profile_group_id'] = (int) $input['profile_group_id'];
			}

			$member_type = trim( (string) ( $input['member_type'] ?? '' ) );
			if ( '' !== $member_type ) {
				$params['member_type'] = $member_type;
			}

			$response = BuddyBoss_Guard::dispatch( 'GET', 'xprofile/groups', $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$groups      = array();
			$field_count = 0;

			foreach ( (array) $envelope['data'] as $group ) {
				$group  = (array) $group;
				$fields = array();

				foreach ( (array) ( $group['fields'] ?? array() ) as $field ) {
					$fields[] = $this->summarize_field( (array) $field, $user_id > 0 );
					++$field_count;
				}

				$groups[] = array(
					'id'          => isset( $group['id'] ) ? (int) $group['id'] : null,
					'name'        => $group['name'] ?? null,
					'description' => $group['description']['raw'] ?? null,
					'field_count' => count( $fields ),
					'fields'      => $fields,
				);
			}

			return BuddyBoss_Guard::success(
				array(
					'field_groups'    => $groups,
					'group_count'     => count( $groups ),
					'field_count'     => $field_count,
					// Stated rather than implied: a caller that passed no user_id
					// and then reads `value: null` off every field should not
					// conclude the community's profiles are empty.
					'includes_values' => $user_id > 0,
					'user_id'         => $user_id > 0 ? $user_id : null,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Reduce one field record to what a write needs.
	 *
	 * Drops `_links`, the rendered-HTML copy of every value, and the visibility
	 * scaffolding — the same trim `get-member` applies, for the same reason: the
	 * raw records are several times larger than the part anyone acts on.
	 *
	 * @param array<string, mixed> $field      Raw field record.
	 * @param bool                 $with_value Whether a value was requested.
	 * @return array<string, mixed>
	 */
	private function summarize_field( array $field, bool $with_value ): array {
		$options = array();
		foreach ( (array) ( $field['options'] ?? array() ) as $option ) {
			$option = (array) $option;
			if ( isset( $option['name'] ) ) {
				$options[] = (string) $option['name'];
			}
		}

		$row = array(
			'id'          => isset( $field['id'] ) ? (int) $field['id'] : null,
			'name'        => $field['name'] ?? null,
			'type'        => $field['type'] ?? null,
			'is_required' => ! empty( $field['is_required'] ),
			'options'     => $options,
		);

		if ( $with_value ) {
			$row['value'] = $field['data']['value']['raw'] ?? null;
		}

		return $row;
	}
}
