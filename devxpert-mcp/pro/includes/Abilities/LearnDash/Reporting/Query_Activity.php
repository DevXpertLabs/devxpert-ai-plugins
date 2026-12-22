<?php
/**
 * Ability: learndash/query-activity
 *
 * The general-purpose reporting query: who did what, when, across courses,
 * users, groups and step types.
 *
 * Wraps `learndash_reports_get_activity()`, which is the same primitive
 * LearnDash's own reporting screens use, so the numbers here match what an
 * admin sees rather than being a parallel reimplementation that drifts.
 *
 * That function accepts roughly thirty arguments. Exposing all of them would
 * make the schema unreadable and most are internals (`dry_run`,
 * `suppress_filters_all`, raw `orderby_order` SQL). This surfaces the filters
 * that answer real questions and keeps the rest at LearnDash's defaults — in
 * particular it never exposes `orderby_order`, which is interpolated into the
 * query as SQL.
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

final class Query_Activity extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'query-activity',
			'slug_label'     => __( 'LearnDash Query Activity', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/query-activity',
			'args'           => array(
				'label'               => __( 'Query LearnDash activity records', 'devxpert-mcp' ),
				'description'         => __( 'The general reporting query across LearnDash activity: who started or completed what, and when. Filter by courses, users, groups, step type (course, lesson, topic, quiz, access) and completion status, and narrow by date range. This is the same data source as LearnDash\'s own reporting screens, so the numbers agree with what an admin sees. Pass users as ids, logins or emails. For one learner in one course, get-user-progress is more direct.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'course_ids'      => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Restrict to these course post ids.',
						),
						'users'           => array(
							'type'        => 'array',
							'items'       => array( 'type' => array( 'string', 'integer' ) ),
							'description' => 'Restrict to these learners — ids, logins or email addresses.',
						),
						'group_ids'       => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Restrict to members of these group post ids.',
						),
						'activity_types'  => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'access', 'course', 'lesson', 'topic', 'quiz' ),
							),
							'description' => 'Restrict to these activity types. `access` is enrolment rather than work done.',
						),
						'activity_status' => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'NOT_STARTED', 'IN_PROGRESS', 'COMPLETED' ),
							),
							'description' => 'Restrict to these completion states. Defaults to all three.',
						),
						'search'          => array(
							'type'        => 'string',
							'description' => 'Free-text match against the step title and the learner name.',
						),
						'time_start'      => array(
							'type'        => 'string',
							'description' => 'Only activity at or after this UTC time. `YYYY-MM-DD` or `YYYY-MM-DD HH:MM:SS`.',
						),
						'time_end'        => array(
							'type'        => 'string',
							'description' => 'Only activity at or before this UTC time.',
						),
						'per_page'        => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 200,
							'default'     => 25,
							'description' => 'Max rows per page.',
						),
						'page'            => array(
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
			if ( ! function_exists( 'learndash_reports_get_activity' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_reports_get_activity()' );
			}

			$args = array(
				'per_page'     => max( 1, min( 200, (int) ( $input['per_page'] ?? 25 ) ) ),
				'paged'        => max( 1, (int) ( $input['page'] ?? 1 ) ),
				'date_format'  => 'Y-m-d H:i:s',
				'include_meta' => false,
			);

			foreach ( array( 'course_ids', 'group_ids' ) as $key ) {
				if ( ! empty( $input[ $key ] ) ) {
					$args[ $key ] = array_values( array_map( 'intval', (array) $input[ $key ] ) );
				}
			}

			$unresolved = array();
			if ( ! empty( $input['users'] ) ) {
				list( $user_ids, $unresolved ) = LearnDash_Guard::resolve_users( (array) $input['users'] );

				// An unresolved learner must not silently widen the query to
				// everyone — that would answer a different question.
				if ( empty( $user_ids ) ) {
					return LearnDash_Guard::failure(
						sprintf(
							/* translators: %s: comma-separated list of user references */
							__( 'None of the supplied users matched a WordPress account: %s. Refusing to run unfiltered, which would report on everyone.', 'devxpert-mcp' ),
							implode( ', ', $unresolved )
						),
						'learndash_user_not_found'
					);
				}

				$args['user_ids'] = $user_ids;
			}

			if ( ! empty( $input['activity_types'] ) ) {
				$args['activity_types'] = array_values( array_map( 'strval', (array) $input['activity_types'] ) );
			}

			if ( ! empty( $input['activity_status'] ) ) {
				$args['activity_status'] = array_values( array_map( 'strtoupper', array_map( 'strval', (array) $input['activity_status'] ) ) );
			}

			$search = trim( (string) ( $input['search'] ?? '' ) );
			if ( '' !== $search ) {
				$args['s'] = $search;
			}

			foreach ( array( 'time_start', 'time_end' ) as $key ) {
				$value = trim( (string) ( $input[ $key ] ?? '' ) );
				if ( '' !== $value ) {
					$args[ $key ]             = $value;
					$args[ $key . '_is_gmt' ] = true;
				}
			}

			$result = LearnDash_Guard::normalize( \learndash_reports_get_activity( $args ) );

			$rows  = array();
			$items = is_array( $result ) && isset( $result['results'] ) ? (array) $result['results'] : array();

			foreach ( $items as $row ) {
				$row    = (array) $row;
				$rows[] = array(
					'activity_id'   => isset( $row['activity_id'] ) ? (int) $row['activity_id'] : null,
					'user_id'       => isset( $row['user_id'] ) ? (int) $row['user_id'] : null,
					'user_name'     => isset( $row['display_name'] ) ? (string) $row['display_name'] : null,
					'course_id'     => isset( $row['course_id'] ) ? (int) $row['course_id'] : null,
					'post_id'       => isset( $row['post_id'] ) ? (int) $row['post_id'] : null,
					'post_title'    => isset( $row['post_title'] ) ? (string) $row['post_title'] : null,
					'activity_type' => isset( $row['activity_type'] ) ? (string) $row['activity_type'] : null,
					'status'        => isset( $row['activity_status'] ) ? (string) $row['activity_status'] : null,
					'started'       => isset( $row['activity_started'] ) ? (int) $row['activity_started'] : null,
					'completed'     => isset( $row['activity_completed'] ) ? (int) $row['activity_completed'] : null,
				);
			}

			$data = array(
				'activity' => $rows,
				'returned' => count( $rows ),
				'total'    => isset( $result['total_items'] ) ? (int) $result['total_items'] : null,
				'page'     => $args['paged'],
				'per_page' => $args['per_page'],
			);

			if ( ! empty( $unresolved ) ) {
				$data['unresolved'] = $unresolved;
				$data['warnings']   = array(
					sprintf(
						/* translators: %s: comma-separated list of user references */
						__( 'These did not match any WordPress user and were excluded from the filter: %s.', 'devxpert-mcp' ),
						implode( ', ', $unresolved )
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
