<?php
/**
 * Ability: buddyboss/manage-member
 *
 * Update an existing member's community record.
 *
 * **Update only — this cannot create members, deliberately.** `POST /members`
 * exists on the same controller and does create WordPress users, but account
 * creation belongs to the signup flow, which is deny-listed in this suite: it
 * sends activation mail, applies registration rules, and creates a real login
 * for a real person. Exposing it here would make "add a member" a side door
 * around all of that. Creating users is wp-admin's job.
 *
 * What this does change is the community-facing record: profile types, and the
 * display fields BuddyBoss derives a member's name from. For profile FIELD
 * values — the xProfile answers — use `manage-profile-data`, which addresses
 * them by field id.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Members
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Members;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Member extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-member',
			'slug_label'     => __( 'BuddyBoss Manage Member', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-member',
			'args'           => array(
				'label'               => __( 'Update a member\'s community record', 'devxpert-mcp' ),
				'description'         => __( 'Updates an existing member: their profile types and the name BuddyBoss displays for them. This cannot CREATE members — account creation belongs to the signup flow, which sends activation mail and applies registration rules, and is not exposed here; create users in wp-admin. To change profile field answers use manage-profile-data, which addresses fields by id. To remove a member entirely use delete-member, which is gated.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user_id' ),
					'properties' => array(
						'user_id'      => array(
							'type'        => 'integer',
							'description' => 'The member to update. See list-members.',
						),
						'name'         => array(
							'type'        => 'string',
							'description' => 'The display name.',
						),
						'member_types' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Profile type slugs, replacing the current set. See list-community-taxonomies. Pass an empty array to clear them.',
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
						'sub_group' => 'members',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'members' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$user_id = (int) ( $input['user_id'] ?? 0 );

			if ( $user_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'user_id is required. Use list-members to find it.', 'devxpert-mcp' ),
					'devxpert_missing_user_id'
				);
			}

			$params = array();

			$name = (string) ( $input['name'] ?? '' );
			if ( '' !== $name ) {
				$params['name'] = $name;
			}

			// array_key_exists, not empty(): an empty array is the request to
			// clear every profile type, which empty() would discard.
			if ( array_key_exists( 'member_types', $input ) ) {
				$params['member_types'] = array_values( array_map( 'strval', (array) $input['member_types'] ) );
			}

			if ( empty( $params ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Nothing to update — pass name or member_types.', 'devxpert-mcp' ),
					'devxpert_nothing_to_update'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'PUT', 'members/' . $user_id, $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			return BuddyBoss_Guard::success(
				array(
					'user_id' => $user_id,
					'member'  => array(
						'id'           => isset( $raw['id'] ) ? (int) $raw['id'] : null,
						'name'         => $raw['name'] ?? null,
						'user_login'   => $raw['user_login'] ?? null,
						'member_types' => array_values( (array) ( $raw['member_types'] ?? array() ) ),
						'link'         => $raw['link'] ?? null,
					),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
