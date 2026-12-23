<?php
/**
 * Ability: learndash/delete-group
 *
 * Destructive tier.
 *
 * A group is an access grant, so deleting one revokes every course it was
 * granting to every member. For a learner whose only route to a course was
 * this group, that is the course gone. The blast radius is therefore measured
 * before the delete and reported back, and the guardrail is the group's title
 * resolved server-side (D18).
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

final class Delete_Group extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-group',
			'slug_label'     => __( 'LearnDash Delete Group (destructive)', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/delete-group',
			'args'           => array(
				'label'               => __( 'Delete a LearnDash group (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete or trash a group. DESTRUCTIVE. Requires confirm_title to exactly match the group\'s current title. Every member loses the course access this group was granting them, which for a learner with no other enrolment means losing the course entirely — the response reports how many members and courses were affected. Their progress is not deleted. Prefer force=false, which trashes the group and is reversible.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'group_id', 'confirm_title' ),
					'properties' => array(
						'group_id'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The group post id to delete.',
						),
						'confirm_title' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the group's current title on this site. Aborts otherwise.",
						),
						'force'         => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'false trashes the group (reversible). true deletes it permanently.',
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
						'sub_group' => 'groups-destructive',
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

			// Measure the blast radius before the delete, not after.
			$members = function_exists( 'learndash_get_groups_user_ids' )
				? count( (array) \learndash_get_groups_user_ids( $group_id ) )
				: 0;
			$courses = function_exists( 'learndash_group_enrolled_courses' )
				? count( (array) \learndash_group_enrolled_courses( $group_id ) )
				: 0;

			$envelope = LearnDash_Guard::delete_post_flow( 'group', 'group', $input );

			if ( ! empty( $envelope['success'] ) ) {
				$envelope['data']['members_affected'] = $members;
				$envelope['data']['courses_revoked']  = $courses;
				$envelope['data']['progress_kept']    = true;
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
