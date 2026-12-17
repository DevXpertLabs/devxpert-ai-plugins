<?php
/**
 * Ability: learndash/manage-group-courses
 *
 * Changes which courses a group grants.
 *
 * This is the ability with the widest reach in the suite: adding one course to
 * a group grants it to every member at once, and removing one revokes it from
 * every member at once. The response therefore reports the member count
 * alongside the change, so the size of what just happened is visible rather
 * than implied.
 *
 * Like `manage-group-leaders`, LearnDash offers only a whole-list setter
 * (`learndash_set_group_enrolled_courses()`), so this reads the current course
 * list, merges, and writes it back. Passing the setter a partial list would
 * revoke every course omitted — from everyone in the group.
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

final class Manage_Group_Courses extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-group-courses',
			'slug_label'     => __( 'LearnDash Manage Group Courses', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-group-courses',
			'args'           => array(
				'label'               => __( 'Change which courses a LearnDash group grants', 'devxpert-pro' ),
				'description'         => __( 'Add or remove the courses a group grants. Pass add and/or remove as arrays of course post ids — this is incremental, so courses you do not mention stay assigned. Note the reach: adding a course grants it to every member of the group at once, and removing one revokes it from every member at once, unless they hold that course directly as well. Learner progress is never deleted. The response reports how many members were affected.', 'devxpert-pro' ),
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
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Course post ids to assign to the group.',
						),
						'remove'   => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Course post ids to unassign from the group.',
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

			list( $add, $remove ) = LearnDash_Guard::add_remove( $input );

			if ( empty( $add ) && empty( $remove ) ) {
				return LearnDash_Guard::failure(
					__( 'Supply at least one of add or remove. Neither was given, so there was nothing to do.', 'devxpert-pro' ),
					'learndash_empty_update'
				);
			}

			// Reject anything that is not actually a course before writing —
			// a bad id in the list would otherwise be stored and silently
			// grant nothing.
			$rejected = array();
			foreach ( $add as $course_id ) {
				if ( null === LearnDash_Guard::resolve_post( $course_id, 'course' ) ) {
					$rejected[] = $course_id;
				}
			}

			if ( ! empty( $rejected ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: %s: comma-separated list of post ids */
						__( 'These ids are not courses on this site: %s. Nothing was changed.', 'devxpert-pro' ),
						implode( ', ', $rejected )
					),
					'learndash_not_a_course'
				);
			}

			if ( ! function_exists( 'learndash_group_enrolled_courses' ) || ! function_exists( 'learndash_set_group_enrolled_courses' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_set_group_enrolled_courses()' );
			}

			// Read first. The setter replaces the whole list, so anything other
			// than current+add-remove would revoke courses from every member.
			$current = array_map( 'intval', (array) \learndash_group_enrolled_courses( $group_id, true ) );
			$merged  = LearnDash_Guard::merge_ids( $current, $add, $remove );

			\learndash_set_group_enrolled_courses( $group_id, $merged );

			$members = function_exists( 'learndash_get_groups_user_ids' )
				? count( (array) \learndash_get_groups_user_ids( $group_id, true ) )
				: 0;

			$rows = array();
			foreach ( $merged as $course_id ) {
				$course = LearnDash_Guard::resolve_post( $course_id, 'course' );
				if ( null !== $course ) {
					$rows[] = array(
						'id'    => $course_id,
						'title' => (string) $course->post_title,
					);
				}
			}

			return LearnDash_Guard::success(
				array(
					'group'            => LearnDash_Guard::summarize_post( $group ),
					'previous'         => $current,
					'courses'          => $rows,
					'course_count'     => count( $merged ),
					'members_affected' => $members,
					'progress_kept'    => true,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
