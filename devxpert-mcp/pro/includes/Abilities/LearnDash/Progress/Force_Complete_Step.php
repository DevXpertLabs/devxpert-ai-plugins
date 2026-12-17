<?php
/**
 * Ability: learndash/force-complete-step
 *
 * Destructive tier. Marks a step complete while bypassing every requirement
 * LearnDash would normally enforce.
 *
 * `learndash_process_mark_complete()` with `$force = true` skips prerequisites,
 * required quizzes, assignment approval and video progression. That is
 * occasionally the right tool — a learner blocked by a quiz that was later
 * deleted, say — but it writes a completion the learner did not earn, and a
 * course marked complete this way can issue a certificate.
 *
 * Kept as its own ability rather than a `force` flag on `mark-step-complete`
 * precisely so the bypass is visible in the tool list instead of buried in a
 * schema, and gated on a flag named for the consequence rather than a generic
 * confirm (D20).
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

final class Force_Complete_Step extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'force-complete-step',
			'slug_label'     => __( 'LearnDash Force Complete Step (destructive)', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/force-complete-step',
			'args'           => array(
				'label'               => __( 'Force a LearnDash step complete, bypassing requirements (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Mark a step complete for a learner while skipping every requirement LearnDash would normally enforce: prerequisites, required quizzes, assignment approval and video progression. DESTRUCTIVE — it records a completion the learner did not earn, and completing the last step this way can issue a certificate. Requires confirm_bypass_requirements=true. Try mark-step-complete first; it reports plainly when a requirement is blocking, and that reason is usually worth knowing before overriding it.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'step_id', 'confirm_bypass_requirements' ),
					'properties' => array(
						'user'                        => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'step_id'                     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The lesson, topic or quiz post id to force complete.',
						),
						'course_id'                   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course the step belongs to. Resolved from the step when omitted.',
						),
						'confirm_bypass_requirements' => array(
							'type'        => 'boolean',
							'description' => 'Must be true. Acknowledges that prerequisites, quiz requirements, assignment approval and video progression will all be skipped.',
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
			if ( empty( $input['confirm_bypass_requirements'] ) ) {
				return LearnDash_Guard::failure(
					__( 'confirm_bypass_requirements must be true. This ability skips prerequisites, quiz requirements, assignment approval and video progression, so the bypass has to be acknowledged. Nothing was changed.', 'devxpert-pro' ),
					'learndash_bypass_unconfirmed'
				);
			}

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
					__( 'Could not work out which course that step belongs to. Pass course_id explicitly.', 'devxpert-pro' ),
					'learndash_course_unresolved'
				);
			}

			if ( ! function_exists( 'learndash_process_mark_complete' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_process_mark_complete()' );
			}

			$user_id = (int) $user->ID;

			\learndash_process_mark_complete( $user_id, $step_id, false, $course_id, true );

			$course_status = function_exists( 'learndash_course_status' )
				? (string) \learndash_course_status( $course_id, $user_id, true )
				: '';

			return LearnDash_Guard::success(
				array(
					'user'                  => LearnDash_Guard::summarize_user( $user ),
					'step'                  => LearnDash_Guard::summarize_post( $step ),
					'course_id'             => $course_id,
					'forced'                => true,
					'course_status'         => $course_status,
					'requirements_bypassed' => true,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
