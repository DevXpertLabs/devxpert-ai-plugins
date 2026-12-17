<?php
/**
 * Ability: learndash/manage-group-leaders
 *
 * Adds and removes the users who lead a group.
 *
 * LearnDash offers only `learndash_set_groups_administrators()`, which replaces
 * the entire leader list — passing just the person you wanted to add would
 * demote everyone else, silently and successfully. So this reads the current
 * list, merges the requested changes into it, and writes the whole thing back.
 * That read-merge-write is the only safe way to use a whole-list setter, and it
 * is why this ability exists rather than exposing the setter directly.
 *
 * Leading a group does NOT grant the leader the group's course access — leaders
 * and members are separate lists. Use manage-group-membership for access.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Groups
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Groups;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Group_Leaders extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-group-leaders',
			'slug_label'     => __( 'LearnDash Manage Group Leaders', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-group-leaders',
			'args'           => array(
				'label'               => __( 'Add or remove LearnDash group leaders', 'devxpert-pro' ),
				'description'         => __( 'Add or remove the users who lead a group. Pass add and/or remove as arrays of user ids, logins or email addresses — this is incremental, so leaders you do not mention keep their role. Leading a group does not grant the leader the group\'s course access; use manage-group-membership for that. A leader normally needs the group_leader role to use their permissions, and the response warns when someone was added who does not have it.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'group_id' ),
					'properties' => array(
						'group_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The group post id.',
						),
						'add'      => array(
							'type'        => 'array',
							'items'       => array( 'type' => array( 'string', 'integer' ) ),
							'description' => 'Users to make leaders — ids, logins or email addresses.',
						),
						'remove'   => array(
							'type'        => 'array',
							'items'       => array( 'type' => array( 'string', 'integer' ) ),
							'description' => 'Users to stop being leaders — ids, logins or email addresses.',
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
						'tab_group' => LearnDash_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = LearnDash_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$group_id = (int) ( $input['group_id'] ?? 0 );
			$group    = LearnDash_Guard::resolve_post( $group_id, 'group' );

			if ( null === $group ) {
				return LearnDash_Guard::not_found_envelope( 'group', $group_id );
			}

			$add_refs    = (array) ( $input['add'] ?? array() );
			$remove_refs = (array) ( $input['remove'] ?? array() );

			if ( empty( $add_refs ) && empty( $remove_refs ) ) {
				return LearnDash_Guard::failure(
					__( 'Supply at least one of add or remove. Neither was given, so there was nothing to do.', 'devxpert-pro' ),
					'learndash_empty_update'
				);
			}

			if ( ! function_exists( 'learndash_get_groups_administrator_ids' ) || ! function_exists( 'learndash_set_groups_administrators' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_set_groups_administrators()' );
			}

			list( $add_ids, $add_missing )       = LearnDash_Guard::resolve_users( $add_refs );
			list( $remove_ids, $remove_missing ) = LearnDash_Guard::resolve_users( $remove_refs );

			// Read first. The setter below replaces the whole list, so writing
			// anything other than current+add-remove would demote people the
			// caller never mentioned.
			$current = array_map( 'intval', (array) \learndash_get_groups_administrator_ids( $group_id, true ) );
			$merged  = LearnDash_Guard::merge_ids( $current, $add_ids, $remove_ids );

			\learndash_set_groups_administrators( $group_id, $merged );

			$rows   = array();
			$no_cap = array();
			foreach ( $merged as $user_id ) {
				$user = LearnDash_Guard::resolve_user( $user_id );
				if ( null === $user ) {
					continue;
				}
				$rows[] = LearnDash_Guard::summarize_user( $user );

				// `group_leader` is registered by LearnDash's own role rather than
				// by core, so the capability sniff has no way to know it is real.
				if ( ! user_can( $user, 'group_leader' ) && ! user_can( $user, 'manage_options' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered by LearnDash via learndash_add_group_admin_role().
					$no_cap[] = (string) $user->user_login;
				}
			}

			$data = array(
				'group'        => LearnDash_Guard::summarize_post( $group ),
				'previous'     => $current,
				'leaders'      => $rows,
				'leader_count' => count( $merged ),
			);

			$warnings = array();

			$missing = array_merge( $add_missing, $remove_missing );
			if ( ! empty( $missing ) ) {
				$data['unresolved'] = $missing;
				$warnings[]         = sprintf(
					/* translators: %s: comma-separated list of unresolved user references */
					__( 'These did not match any WordPress user and were skipped: %s.', 'devxpert-pro' ),
					implode( ', ', $missing )
				);
			}

			if ( ! empty( $no_cap ) ) {
				$warnings[] = sprintf(
					/* translators: %s: comma-separated list of user logins */
					__( 'These leaders do not hold the group_leader capability, so LearnDash will not grant them leader permissions: %s.', 'devxpert-pro' ),
					implode( ', ', $no_cap )
				);
			}

			if ( ! empty( $warnings ) ) {
				$data['warnings'] = $warnings;
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
