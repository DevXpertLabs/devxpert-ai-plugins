<?php
/**
 * Ability: learndash/detach-step
 *
 * Removes a lesson, topic or quiz from a course's outline without deleting the
 * post itself.
 *
 * LearnDash ships `learndash_course_add_child_to_parent()` but no removal
 * counterpart, so this rewrites the steps tree: read it, prune the target
 * wherever it sits, write it back through `set_steps_keeping_sections()` so the
 * course's section headings survive.
 *
 * Detaching a lesson takes its topics and quizzes with it — they are nested
 * inside it in the tree — which is a bigger change than the caller may expect,
 * so that case is reported explicitly rather than silently.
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

final class Detach_Step extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'detach-step',
			'slug_label'     => __( 'LearnDash Detach Step', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/detach-step',
			'args'           => array(
				'label'               => __( 'Detach a step from a LearnDash course', 'devxpert-pro' ),
				'description'         => __( 'Remove a lesson, topic or quiz from a course outline. The post itself is NOT deleted — it remains in the library and can be attached to another course, or deleted separately with delete-lesson, delete-topic or delete-quiz. Detaching a lesson also removes the topics and quizzes nested under it from this course\'s outline; the response reports how many were affected.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course_id', 'step_id' ),
					'properties' => array(
						'course_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course to remove the step from.',
						),
						'step_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The lesson, topic or quiz post id to detach. See get-course-structure.',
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

			$course = LearnDash_Guard::resolve_post( $course_id, 'course' );
			if ( null === $course ) {
				return LearnDash_Guard::not_found_envelope( 'course', $course_id );
			}

			$step = get_post( $step_id );
			if ( ! $step instanceof \WP_Post ) {
				return LearnDash_Guard::not_found_envelope( 'step', $step_id );
			}

			$steps_object = LearnDash_Guard::course_steps( $course_id );
			if ( null === $steps_object ) {
				return LearnDash_Guard::missing_api_envelope( 'LDLMS_Factory_Post::course_steps()' );
			}

			$before = (int) ( function_exists( 'learndash_course_get_steps_count' )
				? \learndash_course_get_steps_count( $course_id )
				: 0 );

			$tree  = (array) $steps_object->get_steps( 'h' );
			$found = false;
			$tree  = LearnDash_Guard::prune_step( $tree, $step_id, $found );

			if ( ! $found ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: 1: step post id, 2: course post id */
						__( 'Step %1$d is not part of course %2$d, so there was nothing to detach.', 'devxpert-pro' ),
						$step_id,
						$course_id
					),
					'learndash_step_not_in_course'
				);
			}

			$steps_object->set_steps_keeping_sections( $tree );

			if ( function_exists( 'learndash_course_set_steps_dirty' ) ) {
				\learndash_course_set_steps_dirty( $course_id );
			}

			$after = (int) ( function_exists( 'learndash_course_get_steps_count' )
				? \learndash_course_get_steps_count( $course_id )
				: 0 );

			return LearnDash_Guard::success(
				array(
					'course_id'     => $course_id,
					'step'          => LearnDash_Guard::summarize_post( $step ),
					'steps_removed' => max( 0, $before - $after ),
					'step_count'    => $after,
					'post_deleted'  => false,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
