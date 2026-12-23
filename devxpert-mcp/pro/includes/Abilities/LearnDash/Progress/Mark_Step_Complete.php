<?php
/**
 * Ability: learndash/mark-step-complete
 *
 * Marks one lesson, topic or quiz complete for a learner, respecting every
 * requirement LearnDash would normally enforce.
 *
 * Calls `learndash_process_mark_complete()` WITHOUT its `$force` flag, so
 * prerequisites, quiz requirements, assignment approval and video progression
 * all still apply. If the step cannot legitimately be completed yet, LearnDash
 * declines and this reports that rather than pretending it worked — which is
 * why the response re-reads completion afterwards instead of trusting the
 * call's return value.
 *
 * `force-complete-step` is the deliberate escape hatch, kept as a separate
 * destructive ability so bypassing the rules is visible in the tool list rather
 * than hidden behind a boolean here.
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

final class Mark_Step_Complete extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'mark-step-complete',
			'slug_label'     => __( 'LearnDash Mark Step Complete', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/mark-step-complete',
			'args'           => array(
				'label'               => __( 'Mark a LearnDash step complete for a learner', 'devxpert-mcp' ),
				'description'         => __( 'Mark one lesson, topic or quiz complete for a learner. Every requirement LearnDash normally enforces still applies — prerequisites, required quizzes, assignment approval and video progression — so if the step is not legitimately completable yet, this reports completed=false rather than silently doing nothing. Use force-complete-step to override those rules. Pass dry_run=true to recompute progress and see the outcome without writing anything.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'step_id' ),
					'properties' => array(
						'user'      => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'step_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The lesson, topic or quiz post id to mark complete.',
						),
						'course_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course the step belongs to. Resolved from the step when omitted; required only when the step is shared across several courses.',
						),
						'dry_run'   => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Recompute progress without marking anything complete.',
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

			$step_id = (int) ( $input['step_id'] ?? 0 );
			$step    = get_post( $step_id );

			if ( ! $step instanceof \WP_Post ) {
				return LearnDash_Guard::not_found_envelope( 'step', $step_id );
			}

			$course_id = (int) ( $input['course_id'] ?? 0 );
			if ( $course_id <= 0 && function_exists( 'learndash_get_course_id' ) ) {
				$course_id = (int) \learndash_get_course_id( $step_id );
			}

			if ( $course_id <= 0 ) {
				return LearnDash_Guard::failure(
					__( 'Could not work out which course that step belongs to. Pass course_id explicitly — a step shared across several courses has no single answer.', 'devxpert-mcp' ),
					'learndash_course_unresolved'
				);
			}

			if ( ! function_exists( 'learndash_process_mark_complete' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_process_mark_complete()' );
			}

			$user_id = (int) $user->ID;
			$dry_run = ! empty( $input['dry_run'] );
			$before  = $this->is_complete( $user_id, $step, $course_id );

			\learndash_process_mark_complete( $user_id, $step_id, $dry_run, $course_id );

			$after = $dry_run ? $before : $this->is_complete( $user_id, $step, $course_id );

			$data = array(
				'user'         => LearnDash_Guard::summarize_user( $user ),
				'step'         => LearnDash_Guard::summarize_post( $step ),
				'course_id'    => $course_id,
				'dry_run'      => $dry_run,
				'was_complete' => $before,
				'completed'    => $after,
			);

			if ( ! $dry_run && ! $after ) {
				$data['note'] = __( 'LearnDash declined to complete this step. Something it requires is unmet — a prerequisite, a required quiz, assignment approval or video progression. Use force-complete-step to override.', 'devxpert-mcp' );
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * Completion state for a step, dispatched on its post type.
	 *
	 * @param int      $user_id   Learner id.
	 * @param \WP_Post $step      Step post.
	 * @param int      $course_id Course post id.
	 * @return bool|null Null when the post type is not a completable step.
	 */
	private function is_complete( int $user_id, \WP_Post $step, int $course_id ): ?bool {
		$type = (string) $step->post_type;

		if ( LearnDash_Guard::post_type( 'lesson' ) === $type && function_exists( 'learndash_is_lesson_complete' ) ) {
			return (bool) \learndash_is_lesson_complete( $user_id, (int) $step->ID, $course_id );
		}

		if ( LearnDash_Guard::post_type( 'topic' ) === $type && function_exists( 'learndash_is_topic_complete' ) ) {
			return (bool) \learndash_is_topic_complete( $user_id, (int) $step->ID, $course_id );
		}

		if ( LearnDash_Guard::post_type( 'quiz' ) === $type && function_exists( 'learndash_is_quiz_complete' ) ) {
			return (bool) \learndash_is_quiz_complete( $user_id, (int) $step->ID, $course_id );
		}

		return null;
	}
}
