<?php
/**
 * Ability: learndash/list-quiz-attempts
 *
 * Every quiz a learner has attempted, with score and pass/fail.
 *
 * Reads `learndash_get_user_profile_quiz_attempts()`, which returns the
 * `_sfwd-quizzes` user meta grouped by course. Deliberately NOT
 * `learndash_get_user_quiz_attempts()` — LearnDash deprecated that in 5.0.0.
 *
 * Attempt history is stored per learner, not per quiz, which is why this is
 * keyed on a user and optionally narrowed to a quiz rather than the other way
 * round. For aggregate statistics across all learners of one quiz, use
 * get-quiz-statistics.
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

final class List_Quiz_Attempts extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-quiz-attempts',
			'slug_label'     => __( 'LearnDash List Quiz Attempts', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-quiz-attempts',
			'args'           => array(
				'label'               => __( 'List a learner\'s LearnDash quiz attempts', 'devxpert-pro' ),
				'description'         => __( 'List every quiz attempt a learner has made, with score, percentage, points, pass/fail and when it happened. Narrow to a single quiz with quiz_id or a single course with course_id. Attempt history is stored per learner, so this is keyed on a user; for statistics across everyone who took one quiz, use get-quiz-statistics. Note that reset-user-progress permanently destroys these records.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user' ),
					'properties' => array(
						'user'      => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'quiz_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only attempts at this quiz post id.',
						),
						'course_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only attempts made within this course post id.',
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
			list( $user, $error ) = LearnDash_Guard::require_user( $input );
			if ( null !== $error ) {
				return $error;
			}

			$user_id   = (int) $user->ID;
			$quiz_id   = (int) ( $input['quiz_id'] ?? 0 );
			$course_id = (int) ( $input['course_id'] ?? 0 );

			$raw = get_user_meta( $user_id, '_sfwd-quizzes', true );
			$raw = is_array( $raw ) ? $raw : array();

			$rows   = array();
			$passed = 0;

			foreach ( $raw as $attempt ) {
				if ( ! is_array( $attempt ) ) {
					continue;
				}

				$attempt_quiz   = isset( $attempt['quiz'] ) ? (int) $attempt['quiz'] : 0;
				$attempt_course = isset( $attempt['course'] ) ? (int) $attempt['course'] : 0;

				if ( $quiz_id > 0 && $attempt_quiz !== $quiz_id ) {
					continue;
				}
				if ( $course_id > 0 && $attempt_course !== $course_id ) {
					continue;
				}

				$is_pass = ! empty( $attempt['pass'] );
				if ( $is_pass ) {
					++$passed;
				}

				$quiz_post = $attempt_quiz > 0 ? get_post( $attempt_quiz ) : null;
				$time      = isset( $attempt['time'] ) ? (int) $attempt['time'] : 0;

				$rows[] = array(
					'quiz_id'      => $attempt_quiz,
					'quiz_title'   => $quiz_post instanceof \WP_Post ? (string) $quiz_post->post_title : null,
					'course_id'    => $attempt_course,
					'passed'       => $is_pass,
					'percentage'   => isset( $attempt['percentage'] ) ? (float) $attempt['percentage'] : null,
					'score'        => isset( $attempt['score'] ) ? (int) $attempt['score'] : null,
					'count'        => isset( $attempt['count'] ) ? (int) $attempt['count'] : null,
					'points'       => isset( $attempt['points'] ) ? (int) $attempt['points'] : null,
					'total_points' => isset( $attempt['total_points'] ) ? (int) $attempt['total_points'] : null,
					'attempted_at' => $time > 0 ? gmdate( 'Y-m-d H:i:s', $time ) : null,
					'timestamp'    => $time > 0 ? $time : null,
				);
			}

			// Newest first — an agent asking about attempts almost always wants
			// the latest one.
			usort(
				$rows,
				static function ( $a, $b ) {
					return (int) ( $b['timestamp'] ?? 0 ) <=> (int) ( $a['timestamp'] ?? 0 );
				}
			);

			return LearnDash_Guard::success(
				array(
					'user'     => LearnDash_Guard::summarize_user( $user ),
					'attempts' => $rows,
					'total'    => count( $rows ),
					'passed'   => $passed,
					'failed'   => count( $rows ) - $passed,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
