<?php
/**
 * Ability: buddyboss/manage-group
 *
 * Create and update social groups.
 *
 * Covers the group record itself — name, description, privacy, parent, type.
 * The per-component switches that decide what a group can DO (its forum, its
 * media permissions, who may invite) live on a separate route and are handled by
 * `manage-group-settings`, because they are a different shape entirely: a flat
 * bag of option toggles rather than fields on a record.
 *
 * `status` is the parameter with consequences. Moving a group from public to
 * hidden does not merely change a label — it removes the group and its activity
 * from every directory and feed, which to its members looks indistinguishable
 * from the group having been deleted. That is a legitimate thing to want and not
 * destructive enough to gate, but it is called out rather than left as one enum
 * value among three.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Groups
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Groups;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Group extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-group',
			'slug_label'     => __( 'BuddyBoss Manage Group', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-group',
			'args'           => array(
				'label'               => __( 'Create or update a social group', 'devxpert-mcp' ),
				'description'         => __( 'Creates a group or updates an existing one: name, description, privacy status, parent group and group types. Note that `types` REPLACES the group\'s types — use append_types or remove_types to change them one at a time. Group types only exist when the site has enabled them; list-community-taxonomies reports which are available, and an empty list there means the feature is off rather than unconfigured. Use manage-group-settings for what a group can do — its forum, media permissions and who may invite — which lives on a different route. Changing status to hidden removes the group and its activity from every directory and feed, which to members is hard to distinguish from deletion, so change it deliberately. Deleting a group is delete-group, which is gated.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'       => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create needs name. update needs group_id.',
						),
						'group_id'     => array(
							'type'        => 'integer',
							'description' => 'Required for update. See list-groups.',
						),
						'name'         => array(
							'type'        => 'string',
							'description' => 'The group name.',
						),
						'description'  => array(
							'type'        => 'string',
							'description' => 'The group description.',
						),
						'status'       => array(
							'type'        => 'string',
							'enum'        => array( 'public', 'private', 'hidden' ),
							'description' => 'public is listed and joinable; private is listed but needs a request; hidden is visible only to members.',
						),
						'parent_id'    => array(
							'type'        => 'integer',
							'description' => 'Nest under this group. 0 for top level.',
						),
						'types'        => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Group type slugs, REPLACING whatever the group has now. See list-community-taxonomies. Use append_types to add without clearing the rest.',
						),
						'append_types' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'update only. Add these group types, keeping the existing ones.',
						),
						'remove_types' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'update only. Remove these group types, leaving the others.',
						),
						'creator_id'   => array(
							'type'        => 'integer',
							'description' => 'create only. Who owns the group; defaults to the account running this.',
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
						'sub_group' => 'groups',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'groups' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$action = (string) ( $input['action'] ?? '' );

			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be create or update. Use delete-group to remove one.', 'devxpert-mcp' ),
					'devxpert_invalid_action'
				);
			}

			$params = array();

			foreach ( array( 'name', 'description', 'status' ) as $key ) {
				$value = (string) ( $input[ $key ] ?? '' );
				if ( '' !== $value ) {
					$params[ $key ] = $value;
				}
			}

			// array_key_exists, not empty(): parent_id 0 means "move to top
			// level", which is a real request and not an absent one.
			if ( array_key_exists( 'parent_id', $input ) ) {
				$params['parent_id'] = (int) $input['parent_id'];
			}

			// Sent as a COMMA-SEPARATED STRING, not an array, despite the route's
			// own schema declaring `types` as an array with string items.
			// `bp_rest_validate_group_types()` and its sanitizer both call
			// `explode( ',', $value )`, so passing the array the schema asks for
			// throws a TypeError inside BuddyBoss and the ability dies with an
			// opaque "unexpected exception". The array shape is kept here because
			// it is the better interface; only the wire format is a string.
			foreach ( array( 'types', 'append_types', 'remove_types' ) as $key ) {
				if ( empty( $input[ $key ] ) ) {
					continue;
				}

				$params[ $key ] = implode(
					',',
					array_map( 'strval', (array) $input[ $key ] )
				);
			}

			if ( 'create' === $action ) {
				if ( '' === (string) ( $input['name'] ?? '' ) ) {
					return BuddyBoss_Guard::failure(
						__( 'create needs a name.', 'devxpert-mcp' ),
						'devxpert_missing_name'
					);
				}

				if ( ! empty( $input['creator_id'] ) ) {
					$params['creator_id'] = (int) $input['creator_id'];
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'POST', 'groups', $params )
				);
			} else {
				$group_id = (int) ( $input['group_id'] ?? 0 );

				if ( $group_id <= 0 ) {
					return BuddyBoss_Guard::failure(
						__( 'update needs group_id. Use list-groups to find it.', 'devxpert-mcp' ),
						'devxpert_missing_group_id'
					);
				}

				if ( empty( $params ) ) {
					return BuddyBoss_Guard::failure(
						__( 'Nothing to update — pass at least one of name, description, status, parent_id, types, append_types or remove_types.', 'devxpert-mcp' ),
						'devxpert_nothing_to_update'
					);
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'PUT', 'groups/' . $group_id, $params )
				);
			}

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$data = array(
				'action' => $action,
				'group'  => array(
					'id'           => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'name'         => $raw['name'] ?? null,
					'slug'         => $raw['slug'] ?? null,
					'status'       => $raw['status'] ?? null,
					'parent_id'    => isset( $raw['parent_id'] ) ? (int) $raw['parent_id'] : 0,
					'member_count' => isset( $raw['members_count'] ) ? (int) $raw['members_count'] : null,
					'types'        => array_values( (array) ( $raw['types'] ?? array() ) ),
					'link'         => $raw['link'] ?? null,
				),
			);

			if ( 'hidden' === ( $raw['status'] ?? '' ) ) {
				$data['warnings'] = array(
					__( 'This group is hidden: it and its activity no longer appear in any directory or feed, and only its members can see it exists.', 'devxpert-mcp' ),
				);
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
