<?php
/**
 * Ability: learndash/manage-group-membership
 *
 * Adds learners to a group and removes them from it.
 *
 * Loops `ld_update_group_access()` per user rather than calling
 * `learndash_set_groups_users()`. The bulk setter replaces the entire member
 * list, so an agent that passed only the people it wanted to add would silently
 * remove everyone else in the group — a data-loss bug that looks like a
 * successful call.
 *
 * Adding someone grants them every course the group carries; removing them
 * revokes it, unless they also hold the course directly. Their progress is
 * untouched either way.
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

final class Manage_Group_Membership extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-group-membership',
			'slug_label'     => __( 'LearnDash Manage Group Membership', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-group-membership',
			'args'           => array(
				'label'               => __( 'Add or remove LearnDash group members', 'devxpert-mcp' ),
				'description'         => __( 'Add learners to a group or remove them from it. Pass add and/or remove as arrays of user ids, logins or email addresses — this is incremental, so members you do not mention are left alone. Adding someone grants every course the group carries; removing them revokes that access unless they also hold the course directly. Progress is never deleted. The response reports the resulting member count and names anything that could not be resolved to a user.', 'devxpert-mcp' ),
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
							'description' => 'Learners to add — user ids, logins or email addresses.',
						),
						'remove'   => array(
							'type'        => 'array',
							'items'       => array( 'type' => array( 'string', 'integer' ) ),
							'description' => 'Learners to remove — user ids, logins or email addresses.',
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
					__( 'Supply at least one of add or remove. Neither was given, so there was nothing to do.', 'devxpert-mcp' ),
					'learndash_empty_update'
				);
			}

			list( $add_ids, $add_missing )       = LearnDash_Guard::resolve_users( $add_refs );
			list( $remove_ids, $remove_missing ) = LearnDash_Guard::resolve_users( $remove_refs );

			if ( ! function_exists( 'ld_update_group_access' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'ld_update_group_access()' );
			}

			$added = array();
			foreach ( $add_ids as $user_id ) {
				\ld_update_group_access( $user_id, $group_id, false );
				$added[] = $user_id;
			}

			$removed = array();
			foreach ( $remove_ids as $user_id ) {
				\ld_update_group_access( $user_id, $group_id, true );
				$removed[] = $user_id;
			}

			$members = function_exists( 'learndash_get_groups_user_ids' )
				? (array) \learndash_get_groups_user_ids( $group_id, true )
				: array();

			$data = array(
				'group'        => LearnDash_Guard::summarize_post( $group ),
				'added'        => $added,
				'removed'      => $removed,
				'member_count' => count( $members ),
			);

			$missing = array_merge( $add_missing, $remove_missing );
			if ( ! empty( $missing ) ) {
				$data['unresolved'] = $missing;
				$data['warnings']   = array(
					sprintf(
						/* translators: %s: comma-separated list of unresolved user references */
						__( 'These did not match any WordPress user and were skipped: %s.', 'devxpert-mcp' ),
						implode( ', ', $missing )
					),
				);
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
