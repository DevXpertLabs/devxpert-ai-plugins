<?php
/**
 * Ability: learndash/reset-user-progress
 *
 * Destructive tier, and the most destructive ability in the suite.
 *
 * `learndash_delete_course_progress()` does more than clear a percentage. It
 * removes the course's entry from the learner's `_sfwd-course_progress`, drops
 * the `course_completed_{id}` marker, and then walks `_sfwd-quizzes` deleting
 * every quiz attempt recorded against that course — scores, answers and
 * timestamps included. None of it is recoverable, and a learner who had
 * finished the course loses the evidence they ever did.
 *
 * Hence the double guardrail (D20): `confirm_user_email`, resolved server-side
 * so the learner must actually have been looked up, plus a separate
 * `confirm_data_loss` named for the consequence rather than the action. The
 * response reports what was destroyed so the caller can see the size of it.
 *
 * Enrolment itself is untouched — the learner keeps access and simply starts
 * again. Use `unenroll-user` to take access away instead.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Progress
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Progress;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Reset_User_Progress extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'reset-user-progress',
			'slug_label'     => __( 'LearnDash Reset User Progress (destructive)', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/reset-user-progress',
			'args'           => array(
				'label'               => __( 'Erase a learner\'s progress through a LearnDash course (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Erase everything a learner has done in one course: step completions, the course completion record, and every quiz attempt they made on it — scores, answers and timestamps. DESTRUCTIVE AND IRREVERSIBLE; there is no undo and no trash. Requires confirm_user_email to match the learner\'s email address AND confirm_data_loss=true. Their enrolment is not touched, so they keep access and start again from zero. The response reports how many steps and quiz attempts were destroyed. If you meant to remove access rather than erase history, use unenroll-user.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'course_id', 'confirm_user_email', 'confirm_data_loss' ),
					'properties' => array(
						'user'               => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'course_id'          => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course whose progress is being erased.',
						),
						'confirm_user_email' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 254,
							'description' => "MUST equal the target learner's email address on this site. Aborts otherwise.",
						),
						'confirm_data_loss'  => array(
							'type'        => 'boolean',
							'description' => 'Must be true. Acknowledges that step completions and every quiz attempt for this course will be permanently destroyed.',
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
						'sub_group' => 'progress-destructive',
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

			$mismatch = LearnDash_Guard::confirm_user_email(
				(string) ( $input['confirm_user_email'] ?? '' ),
				$user
			);
			if ( null !== $mismatch ) {
				return $mismatch;
			}

			if ( empty( $input['confirm_data_loss'] ) ) {
				return LearnDash_Guard::failure(
					__( 'confirm_data_loss must be true. This erases step completions and every quiz attempt for this course, permanently and with no undo. Nothing was changed.', 'devxpert-mcp' ),
					'learndash_data_loss_unconfirmed'
				);
			}

			$course_id = (int) ( $input['course_id'] ?? 0 );
			$course    = LearnDash_Guard::resolve_post( $course_id, 'course' );

			if ( null === $course ) {
				return LearnDash_Guard::not_found_envelope( 'course', $course_id );
			}

			if ( ! function_exists( 'learndash_delete_course_progress' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_delete_course_progress()' );
			}

			$user_id = (int) $user->ID;

			// Measure before destroying, so the response can report the size of
			// what was lost rather than just confirming it happened.
			$steps_before = function_exists( 'learndash_course_get_completed_steps' )
				? (int) \learndash_course_get_completed_steps( $user_id, $course_id )
				: 0;

			$attempts_before = $this->attempt_count( $user_id, $course_id );

			$was_status = function_exists( 'learndash_course_status' )
				? (string) \learndash_course_status( $course_id, $user_id, true )
				: '';

			\learndash_delete_course_progress( $course_id, $user_id );

			// `learndash_delete_course_progress()` clears the user-meta half
			// only. LearnDash keeps a parallel record in the user-activity
			// table, and `learndash_course_status()` reads THAT — so without
			// this second pass the course still reports "completed" with zero
			// completed steps, and the ability would not do what its name says.
			$activity_cleared = $this->clear_activity( $user_id, $course_id );

			$still_enrolled = function_exists( 'sfwd_lms_has_access' )
				? (bool) \sfwd_lms_has_access( $course_id, $user_id )
				: null;

			return LearnDash_Guard::success(
				array(
					'user'                    => LearnDash_Guard::summarize_user( $user ),
					'course'                  => LearnDash_Guard::summarize_post( $course ),
					'previous_status'         => $was_status,
					'steps_cleared'           => $steps_before,
					'quiz_attempts_destroyed' => $attempts_before,
					'activity_rows_cleared'   => $activity_cleared,
					'still_enrolled'          => $still_enrolled,
					'reversible'              => false,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * Clear the user-activity rows that record this learner's work on a course.
	 *
	 * Walks the course and each of its steps and removes the matching activity
	 * row. Deliberately skips the `access` activity type: that row is the
	 * enrolment itself, and this ability promises to leave enrolment intact.
	 *
	 * Bounded by the course's step count and built only from public functions,
	 * rather than deleting straight out of the activity table.
	 *
	 * @param int $user_id   Learner id.
	 * @param int $course_id Course post id.
	 * @return int Rows removed.
	 */
	private function clear_activity( int $user_id, int $course_id ): int {
		if ( ! function_exists( 'learndash_get_user_activity' ) || ! function_exists( 'learndash_delete_user_activity' ) ) {
			return 0;
		}

		$targets = array( array( $course_id, 'course' ) );

		if ( function_exists( 'learndash_course_get_lessons' ) ) {
			foreach ( (array) \learndash_course_get_lessons( $course_id ) as $lesson ) {
				if ( ! $lesson instanceof \WP_Post ) {
					continue;
				}

				$targets[] = array( (int) $lesson->ID, 'lesson' );
				$targets   = array_merge( $targets, $this->quiz_targets( $course_id, (int) $lesson->ID ) );

				if ( function_exists( 'learndash_course_get_topics' ) ) {
					foreach ( (array) \learndash_course_get_topics( $course_id, (int) $lesson->ID ) as $topic ) {
						if ( ! $topic instanceof \WP_Post ) {
							continue;
						}
						$targets[] = array( (int) $topic->ID, 'topic' );
						$targets   = array_merge( $targets, $this->quiz_targets( $course_id, (int) $topic->ID ) );
					}
				}
			}
		}

		$targets = array_merge( $targets, $this->quiz_targets( $course_id, $course_id ) );

		$deleted = 0;
		foreach ( $targets as $target ) {
			list( $post_id, $type ) = $target;

			$activity = \learndash_get_user_activity(
				array(
					'user_id'       => $user_id,
					'course_id'     => $course_id,
					'post_id'       => $post_id,
					'activity_type' => $type,
				)
			);

			if ( is_object( $activity ) && ! empty( $activity->activity_id ) ) {
				\learndash_delete_user_activity( (int) $activity->activity_id );
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Activity targets for the quizzes hanging off one parent step.
	 *
	 * @param int $course_id Course post id.
	 * @param int $parent_id Course, lesson or topic id.
	 * @return array<int, array{0: int, 1: string}>
	 */
	private function quiz_targets( int $course_id, int $parent_id ): array {
		if ( ! function_exists( 'learndash_course_get_quizzes' ) ) {
			return array();
		}

		$targets = array();
		foreach ( (array) \learndash_course_get_quizzes( $course_id, $parent_id ) as $quiz ) {
			if ( $quiz instanceof \WP_Post ) {
				$targets[] = array( (int) $quiz->ID, 'quiz' );
			}
		}

		return $targets;
	}

	/**
	 * How many quiz attempts this learner has recorded against one course.
	 *
	 * Read straight from the `_sfwd-quizzes` user meta because that is what
	 * `learndash_delete_course_progress()` itself walks — counting anything else
	 * would report a number that does not match what gets destroyed.
	 *
	 * @param int $user_id   Learner id.
	 * @param int $course_id Course post id.
	 * @return int
	 */
	private function attempt_count( int $user_id, int $course_id ): int {
		$attempts = get_user_meta( $user_id, '_sfwd-quizzes', true );

		if ( ! is_array( $attempts ) ) {
			return 0;
		}

		$count = 0;
		foreach ( $attempts as $attempt ) {
			if ( is_array( $attempt ) && isset( $attempt['course'] ) && (int) $attempt['course'] === $course_id ) {
				++$count;
			}
		}

		return $count;
	}
}
