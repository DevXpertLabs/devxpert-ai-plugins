<?php
/**
 * Ability: learndash/get-user-progress
 *
 * Reports how far a learner has got through one course.
 *
 * Returns the course-level summary plus a per-step breakdown, because "60%
 * complete" rarely answers the question an agent is actually being asked —
 * which lesson are they stuck on, did they fail a quiz, what is next. The step
 * list carries the completion flag for each lesson, its topics, and the quizzes
 * at every level.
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

final class Get_User_Progress extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-user-progress',
			'slug_label'     => __( 'LearnDash Get User Progress', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-user-progress',
			'args'           => array(
				'label'               => __( 'Get a learner\'s progress through a LearnDash course', 'devxpert-pro' ),
				'description'         => __( 'Report how far a learner has got through one course: overall status and percentage, the completion date if finished, and a per-step breakdown showing which lessons, topics and quizzes are done. Pass include_steps=false for just the summary. Pass the learner as a user id, login or email.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'course_id' ),
					'properties' => array(
						'user'          => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'course_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course post id.',
						),
						'include_steps' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Include the per-step completion breakdown.',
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
						'sub_group' => 'progress',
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

			$course_id = (int) ( $input['course_id'] ?? 0 );
			$course    = LearnDash_Guard::resolve_post( $course_id, 'course' );

			if ( null === $course ) {
				return LearnDash_Guard::not_found_envelope( 'course', $course_id );
			}

			$user_id = (int) $user->ID;

			$status = function_exists( 'learndash_course_status' )
				? (string) \learndash_course_status( $course_id, $user_id, true )
				: '';

			// Only report a completion date when the learner is actually
			// complete. `learndash_user_get_course_completed_date()` reads an
			// activity row that SURVIVES reset-user-progress, so reporting it
			// unconditionally produces "not_started, 0%, completed on <date>" —
			// a contradiction an agent would reasonably read as "they finished".
			$completed_on = null;
			if ( 'completed' === $status && function_exists( 'learndash_user_get_course_completed_date' ) ) {
				$raw          = (int) \learndash_user_get_course_completed_date( $user_id, $course_id );
				$completed_on = $raw > 0 ? gmdate( 'Y-m-d H:i:s', $raw ) : null;
			}

			$total     = function_exists( 'learndash_course_get_steps_count' )
				? (int) \learndash_course_get_steps_count( $course_id )
				: 0;
			$completed = function_exists( 'learndash_course_get_completed_steps' )
				? (int) \learndash_course_get_completed_steps( $user_id, $course_id )
				: 0;

			$data = array(
				'user'            => LearnDash_Guard::summarize_user( $user ),
				'course'          => LearnDash_Guard::summarize_post( $course ),
				'status'          => $status,
				'steps_completed' => $completed,
				'steps_total'     => $total,
				'percentage'      => $total > 0 ? (int) round( ( $completed / $total ) * 100 ) : 0,
				'completed_on'    => $completed_on,
			);

			if ( $input['include_steps'] ?? true ) {
				$data['steps'] = $this->steps( $user_id, $course_id );
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * Per-step completion for a course, in outline order.
	 *
	 * @param int $user_id   Learner id.
	 * @param int $course_id Course post id.
	 * @return array<int, array<string, mixed>>
	 */
	private function steps( int $user_id, int $course_id ): array {
		if ( ! function_exists( 'learndash_course_get_lessons' ) ) {
			return array();
		}

		$rows = array();

		foreach ( (array) \learndash_course_get_lessons( $course_id ) as $lesson ) {
			if ( ! $lesson instanceof \WP_Post ) {
				continue;
			}

			$rows[] = array(
				'id'        => (int) $lesson->ID,
				'title'     => (string) $lesson->post_title,
				'type'      => 'lesson',
				'completed' => function_exists( 'learndash_is_lesson_complete' )
					? (bool) \learndash_is_lesson_complete( $user_id, (int) $lesson->ID, $course_id )
					: null,
			);

			if ( function_exists( 'learndash_course_get_topics' ) ) {
				foreach ( (array) \learndash_course_get_topics( $course_id, (int) $lesson->ID ) as $topic ) {
					if ( ! $topic instanceof \WP_Post ) {
						continue;
					}

					$rows[] = array(
						'id'        => (int) $topic->ID,
						'title'     => (string) $topic->post_title,
						'type'      => 'topic',
						'parent_id' => (int) $lesson->ID,
						'completed' => function_exists( 'learndash_is_topic_complete' )
							? (bool) \learndash_is_topic_complete( $user_id, (int) $topic->ID, $course_id )
							: null,
					);

					$rows = array_merge( $rows, $this->quizzes( $user_id, $course_id, (int) $topic->ID ) );
				}
			}

			$rows = array_merge( $rows, $this->quizzes( $user_id, $course_id, (int) $lesson->ID ) );
		}

		return array_merge( $rows, $this->quizzes( $user_id, $course_id, $course_id ) );
	}

	/**
	 * Quizzes hanging directly off one parent, with completion.
	 *
	 * @param int $user_id   Learner id.
	 * @param int $course_id Course post id.
	 * @param int $parent_id Course, lesson or topic id.
	 * @return array<int, array<string, mixed>>
	 */
	private function quizzes( int $user_id, int $course_id, int $parent_id ): array {
		if ( ! function_exists( 'learndash_course_get_quizzes' ) ) {
			return array();
		}

		$rows = array();

		foreach ( (array) \learndash_course_get_quizzes( $course_id, $parent_id ) as $quiz ) {
			if ( ! $quiz instanceof \WP_Post ) {
				continue;
			}

			$rows[] = array(
				'id'        => (int) $quiz->ID,
				'title'     => (string) $quiz->post_title,
				'type'      => 'quiz',
				'parent_id' => $parent_id === $course_id ? 0 : $parent_id,
				'completed' => function_exists( 'learndash_is_quiz_complete' )
					? (bool) \learndash_is_quiz_complete( $user_id, (int) $quiz->ID, $course_id )
					: null,
			);
		}

		return $rows;
	}
}
