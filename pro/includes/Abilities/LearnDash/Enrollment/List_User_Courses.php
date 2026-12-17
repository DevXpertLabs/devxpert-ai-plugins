<?php
/**
 * Ability: learndash/list-user-courses
 *
 * Lists the courses one learner can access, with their status in each.
 *
 * `learndash_user_get_enrolled_courses()` is the right primitive because it
 * unions the three ways access is granted — direct enrolment meta, group
 * membership, and courses left open to everyone. Reading the enrolment meta
 * alone would under-report; listing every published course would over-report.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Enrollment
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Enrollment;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_User_Courses extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-user-courses',
			'slug_label'     => __( 'LearnDash List User Courses', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-user-courses',
			'args'           => array(
				'label'               => __( 'List the courses a LearnDash learner can access', 'devxpert-pro' ),
				'description'         => __( 'List every course a learner can access, whether that access came from direct enrolment, from a group they belong to, or from the course being open to everyone. Returns each course with the learner\'s status and completion percentage. Pass the learner as a user id, login or email. Note this is "can access", not "was enrolled in" — use get-access-info on a single course to see which of the three applies.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user' ),
					'properties' => array(
						'user'             => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'include_progress' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Include per-course status and completion percentage. Set false for a faster id-and-title listing on learners with many courses.',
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
						'sub_group' => 'enrollment',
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
			list( $user, $error ) = LearnDash_Guard::require_user( $input );
			if ( null !== $error ) {
				return $error;
			}

			if ( ! function_exists( 'learndash_user_get_enrolled_courses' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_user_get_enrolled_courses()' );
			}

			$user_id     = (int) $user->ID;
			$course_ids  = array_values( array_map( 'intval', (array) \learndash_user_get_enrolled_courses( $user_id ) ) );
			$with_detail = ( $input['include_progress'] ?? true );

			$rows = array();
			foreach ( $course_ids as $course_id ) {
				$course = LearnDash_Guard::resolve_post( $course_id, 'course' );
				if ( null === $course ) {
					continue;
				}

				$row = array(
					'id'    => $course_id,
					'title' => (string) $course->post_title,
				);

				if ( $with_detail ) {
					if ( function_exists( 'learndash_course_status' ) ) {
						$row['status'] = (string) \learndash_course_status( $course_id, $user_id, true );
					}

					if ( function_exists( 'learndash_course_get_completed_steps' ) ) {
						$completed = (int) \learndash_course_get_completed_steps( $user_id, $course_id );
						$total     = function_exists( 'learndash_course_get_steps_count' )
							? (int) \learndash_course_get_steps_count( $course_id )
							: 0;

						$row['steps_completed'] = $completed;
						$row['steps_total']     = $total;
						$row['percentage']      = $total > 0 ? (int) round( ( $completed / $total ) * 100 ) : 0;
					}
				}

				$rows[] = $row;
			}

			return LearnDash_Guard::success(
				array(
					'user'    => LearnDash_Guard::summarize_user( $user ),
					'courses' => $rows,
					'total'   => count( $rows ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
