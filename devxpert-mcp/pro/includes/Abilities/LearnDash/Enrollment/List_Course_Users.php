<?php
/**
 * Ability: learndash/list-course-users
 *
 * Lists the learners enrolled in one course.
 *
 * `learndash_get_users_for_course()` returns a `WP_User_Query` rather than a
 * list, and its result already unions direct enrolment with group-derived
 * access, which is what makes it the right primitive here — a query against
 * `course_{id}_access_from` meta alone would silently miss everyone whose
 * access comes from a group.
 *
 * Administrators are excluded by default, matching LearnDash's own reporting
 * screens: an admin can open every course, so counting them as enrolled would
 * inflate every number an agent reports.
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

final class List_Course_Users extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-course-users',
			'slug_label'     => __( 'LearnDash List Course Users', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-course-users',
			'args'           => array(
				'label'               => __( 'List the learners enrolled in a LearnDash course', 'devxpert-mcp' ),
				'description'         => __( 'List everyone enrolled in a course, including learners whose access comes from a group rather than direct enrolment. Administrators are excluded by default because they can open every course and would inflate the count; pass include_admins=true to include them. Returns each learner with their enrolment date and course status. Use get-user-progress for one learner\'s detail.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course_id' ),
					'properties' => array(
						'course_id'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course post id.',
						),
						'include_admins' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Include administrators, who have access to every course regardless of enrolment.',
						),
						'per_page'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max learners per page.',
						),
						'page'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => 'Page number (1-indexed).',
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
			$course_id = (int) ( $input['course_id'] ?? 0 );
			$course    = LearnDash_Guard::resolve_post( $course_id, 'course' );

			if ( null === $course ) {
				return LearnDash_Guard::not_found_envelope( 'course', $course_id );
			}

			if ( ! function_exists( 'learndash_get_users_for_course' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_get_users_for_course()' );
			}

			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
			$page     = max( 1, (int) ( $input['page'] ?? 1 ) );

			$query = \learndash_get_users_for_course(
				$course_id,
				array(
					'number' => $per_page,
					'paged'  => $page,
				),
				empty( $input['include_admins'] )
			);

			// Returns a WP_User_Query on success, or an empty array when the
			// course has no learners at all — not the same shape, so both have
			// to be handled or an empty course fatals.
			if ( ! $query instanceof \WP_User_Query ) {
				return LearnDash_Guard::success(
					array(
						'course'   => LearnDash_Guard::summarize_post( $course ),
						'learners' => array(),
						'total'    => 0,
						'page'     => $page,
						'per_page' => $per_page,
					)
				);
			}

			$rows = array();
			foreach ( (array) $query->get_results() as $result ) {
				$learner = LearnDash_Guard::resolve_user( $result );
				if ( null === $learner ) {
					continue;
				}

				$row = LearnDash_Guard::summarize_user( $learner );

				if ( function_exists( 'ld_course_access_from' ) ) {
					$from               = (int) \ld_course_access_from( $course_id, (int) $learner->ID );
					$row['enrolled_at'] = $from > 0 ? gmdate( 'Y-m-d H:i:s', $from ) : null;
				}

				if ( function_exists( 'learndash_course_status' ) ) {
					$row['status'] = (string) \learndash_course_status( $course_id, (int) $learner->ID, true );
				}

				$rows[] = $row;
			}

			return LearnDash_Guard::success(
				array(
					'course'   => LearnDash_Guard::summarize_post( $course ),
					'learners' => $rows,
					'total'    => (int) $query->get_total(),
					'page'     => $page,
					'per_page' => $per_page,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
