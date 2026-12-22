<?php
/**
 * Ability: learndash/attach-step
 *
 * Attaches an existing lesson, topic or quiz to a course, under a chosen parent.
 *
 * Delegates the whole operation to `learndash_course_add_child_to_parent()`,
 * which validates the parent/child pairing itself — course accepts lessons and
 * quizzes, a lesson accepts topics and quizzes, a topic accepts only quizzes,
 * and a quiz accepts nothing. Reimplementing that matrix here would be a second
 * copy to drift; instead we translate its bare `false` into a message that says
 * which pairing was rejected.
 *
 * Also sets the primary course for the step, so the step resolves back to this
 * course when it is shared across several.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Structure
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Structure;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Attach_Step extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'attach-step',
			'slug_label'     => __( 'LearnDash Attach Step', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/attach-step',
			'args'           => array(
				'label'               => __( 'Attach a step to a LearnDash course', 'devxpert-mcp' ),
				'description'         => __( 'Attach an existing lesson, topic or quiz to a course under a chosen parent. Valid pairings: a course accepts lessons and quizzes; a lesson accepts topics and quizzes; a topic accepts quizzes only. Omit parent_id to attach directly to the course. The step must already exist — create it with manage-lesson, manage-topic or manage-quiz first. Setting set_primary=true (the default) makes this course the step\'s primary course, which matters when a step is shared across several courses.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course_id', 'step_id' ),
					'properties' => array(
						'course_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course the step is being added to.',
						),
						'step_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The lesson, topic or quiz post id to attach.',
						),
						'parent_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The parent step to nest under — a lesson or topic id. Omit to attach directly to the course.',
						),
						'set_primary' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Make this course the step\'s primary course.',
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
						'sub_group' => 'structure',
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
			$step_id   = (int) ( $input['step_id'] ?? 0 );
			$parent_id = (int) ( $input['parent_id'] ?? 0 );

			$course = LearnDash_Guard::resolve_post( $course_id, 'course' );
			if ( null === $course ) {
				return LearnDash_Guard::not_found_envelope( 'course', $course_id );
			}

			$step = get_post( $step_id );
			if ( ! $step instanceof \WP_Post ) {
				return LearnDash_Guard::not_found_envelope( 'step', $step_id );
			}

			if ( $parent_id <= 0 ) {
				$parent_id = $course_id;
			} elseif ( ! get_post( $parent_id ) instanceof \WP_Post ) {
				return LearnDash_Guard::not_found_envelope( 'parent step', $parent_id );
			}

			if ( ! function_exists( 'learndash_course_add_child_to_parent' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_course_add_child_to_parent()' );
			}

			$attached = \learndash_course_add_child_to_parent( $course_id, $step_id, $parent_id );

			if ( ! $attached ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: 1: child post type, 2: parent post type */
						__( 'LearnDash rejected attaching a %1$s under a %2$s. Valid pairings: course accepts lesson and quiz; lesson accepts topic and quiz; topic accepts quiz only. Nothing was changed.', 'devxpert-mcp' ),
						(string) get_post_type( $step_id ),
						(string) get_post_type( $parent_id )
					),
					'learndash_invalid_step_pairing'
				);
			}

			// Write the primary course directly rather than through
			// `learndash_set_primary_course_for_step()`. That helper only acts
			// when the course is ALREADY in the step's secondary list
			// (`ld-course-steps-functions.php:612`), and the secondary markers
			// are written during the deferred steps rebuild — so immediately
			// after attaching, its precondition is false and the call silently
			// does nothing. The step then sits in the outline with no
			// `course_id` meta, `learndash_get_course_id()` cannot resolve it,
			// and anything keyed on the step's course (mark-step-complete,
			// progress) fails with a confusing "which course?" error.
			if ( $input['set_primary'] ?? true ) {
				if ( ! function_exists( 'learndash_update_setting' ) ) {
					return LearnDash_Guard::missing_api_envelope( 'learndash_update_setting()' );
				}
				\learndash_update_setting( $step_id, 'course', $course_id );
			}

			if ( function_exists( 'learndash_course_set_steps_dirty' ) ) {
				\learndash_course_set_steps_dirty( $course_id );
			}

			$primary_course = function_exists( 'learndash_get_course_id' )
				? (int) \learndash_get_course_id( $step_id )
				: 0;

			$data = array(
				'course_id'      => $course_id,
				'step'           => LearnDash_Guard::summarize_post( $step ),
				'parent_id'      => $parent_id,
				'primary_course' => $primary_course,
				'step_count'     => function_exists( 'learndash_course_get_steps_count' )
					? (int) \learndash_course_get_steps_count( $course_id )
					: null,
			);

			// Report rather than assume: a step with no resolvable primary
			// course is attached but unusable by the progress abilities.
			if ( ( $input['set_primary'] ?? true ) && $primary_course !== $course_id ) {
				$data['warnings'] = array(
					__( 'The step was attached but its primary course did not resolve to this course. Progress abilities will need course_id passed explicitly.', 'devxpert-mcp' ),
				);
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
