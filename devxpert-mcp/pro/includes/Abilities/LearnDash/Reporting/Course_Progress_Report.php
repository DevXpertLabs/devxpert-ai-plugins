<?php
/**
 * Ability: learndash/course-progress-report
 *
 * One course, every learner, how far each has got — the cohort view.
 *
 * Built on `learndash_get_users_for_course()` plus the same per-learner
 * progress reads `get-user-progress` uses, rather than
 * `learndash_report_course_users_progress()`. That function returns LearnDash's
 * internal activity shape and hands back every learner at once with no
 * pagination, which on a course of any size is both a large payload and a
 * different data shape from the rest of this suite. Reusing the per-learner
 * reads keeps one definition of "percentage complete" across every ability.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Reporting
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Reporting;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Course_Progress_Report extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'course-progress-report',
			'slug_label'     => __( 'LearnDash Course Progress Report', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/course-progress-report',
			'args'           => array(
				'label'               => __( 'Report progress for everyone in a LearnDash course', 'devxpert-pro' ),
				'description'         => __( 'Report how far every learner in one course has got: their status, completed step count and percentage, plus cohort totals for how many have not started, are in progress, or have finished. Administrators are excluded by default because they can open every course. Paginated — raise per_page for a larger cohort, or filter to one group with group_id.', 'devxpert-pro' ),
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
						'group_id'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only report on learners who belong to this group.',
						),
						'include_admins' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Include administrators, who can open every course regardless of enrolment.',
						),
						'per_page'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 25,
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
						'sub_group' => 'reporting',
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

			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 25 ) ) );
			$page     = max( 1, (int) ( $input['page'] ?? 1 ) );

			$query_args = array(
				'number' => $per_page,
				'paged'  => $page,
			);

			$group_id = (int) ( $input['group_id'] ?? 0 );
			if ( $group_id > 0 ) {
				$group = LearnDash_Guard::resolve_post( $group_id, 'group' );
				if ( null === $group ) {
					return LearnDash_Guard::not_found_envelope( 'group', $group_id );
				}

				$member_ids = function_exists( 'learndash_get_groups_user_ids' )
					? array_map( 'intval', (array) \learndash_get_groups_user_ids( $group_id ) )
					: array();

				if ( empty( $member_ids ) ) {
					return LearnDash_Guard::success(
						array(
							'course'   => LearnDash_Guard::summarize_post( $course ),
							'group_id' => $group_id,
							'learners' => array(),
							'totals'   => $this->totals( array() ),
							'total'    => 0,
							'page'     => $page,
							'per_page' => $per_page,
						)
					);
				}

				$query_args['include'] = $member_ids;
			}

			$query = \learndash_get_users_for_course( $course_id, $query_args, empty( $input['include_admins'] ) );

			if ( ! $query instanceof \WP_User_Query ) {
				return LearnDash_Guard::success(
					array(
						'course'   => LearnDash_Guard::summarize_post( $course ),
						'learners' => array(),
						'totals'   => $this->totals( array() ),
						'total'    => 0,
						'page'     => $page,
						'per_page' => $per_page,
					)
				);
			}

			$steps_total = function_exists( 'learndash_course_get_steps_count' )
				? (int) \learndash_course_get_steps_count( $course_id )
				: 0;

			$rows = array();
			foreach ( (array) $query->get_results() as $result ) {
				$user = LearnDash_Guard::resolve_user( $result );
				if ( null === $user ) {
					continue;
				}

				$user_id   = (int) $user->ID;
				$completed = function_exists( 'learndash_course_get_completed_steps' )
					? (int) \learndash_course_get_completed_steps( $user_id, $course_id )
					: 0;

				$rows[] = array(
					'user'            => LearnDash_Guard::summarize_user( $user ),
					'status'          => function_exists( 'learndash_course_status' )
						? (string) \learndash_course_status( $course_id, $user_id, true )
						: '',
					'steps_completed' => $completed,
					'steps_total'     => $steps_total,
					'percentage'      => $steps_total > 0 ? (int) round( ( $completed / $steps_total ) * 100 ) : 0,
				);
			}

			$data = array(
				'course'      => LearnDash_Guard::summarize_post( $course ),
				'steps_total' => $steps_total,
				'learners'    => $rows,
				'totals'      => $this->totals( $rows ),
				'total'       => (int) $query->get_total(),
				'page'        => $page,
				'per_page'    => $per_page,
			);

			if ( $group_id > 0 ) {
				$data['group_id'] = $group_id;
			}

			// The cohort totals describe this page, not the whole course —
			// saying so avoids a percentage being read as site-wide.
			if ( (int) $query->get_total() > count( $rows ) ) {
				$data['totals_scope'] = 'page';
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * Cohort counts for a page of learner rows.
	 *
	 * @param array<int, array<string, mixed>> $rows Learner rows.
	 * @return array<string, int>
	 */
	private function totals( array $rows ): array {
		$totals = array(
			'not_started' => 0,
			'in_progress' => 0,
			'completed'   => 0,
		);

		foreach ( $rows as $row ) {
			$status = (string) ( $row['status'] ?? '' );
			if ( isset( $totals[ $status ] ) ) {
				++$totals[ $status ];
			}
		}

		return $totals;
	}
}
