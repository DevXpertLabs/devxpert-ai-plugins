<?php
/**
 * Ability: learndash/get-course-structure
 *
 * Returns a course's full outline — lessons, their topics, and quizzes at
 * course, lesson and topic level — as a nested tree.
 *
 * Reads through `learndash_course_get_lessons()` / `..._topics()` /
 * `..._quizzes()` rather than the deprecated `learndash_get_course_steps()`
 * family, which LearnDash 5.0.0 retired.
 *
 * This is the orientation ability for the structure sub-group: attach-step,
 * detach-step and reorder-steps all expect ids the agent learned from here.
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

final class Get_Course_Structure extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-course-structure',
			'slug_label'     => __( 'LearnDash Get Course Structure', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-course-structure',
			'args'           => array(
				'label'               => __( 'Get a LearnDash course outline', 'devxpert-mcp' ),
				'description'         => __( 'Return the full outline of a course as a nested tree: its lessons in order, the topics under each lesson, and quizzes wherever they sit (course level, lesson level or topic level). Also returns section headings and a total step count. Use this before attach-step, detach-step or reorder-steps, which all operate on ids from this tree.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course_id' ),
					'properties' => array(
						'course_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course post id. See list-courses.',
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
			$course    = LearnDash_Guard::resolve_post( $course_id, 'course' );

			if ( null === $course ) {
				return LearnDash_Guard::not_found_envelope( 'course', $course_id );
			}

			if ( ! function_exists( 'learndash_course_get_lessons' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_course_get_lessons()' );
			}

			$lessons = array();
			foreach ( (array) \learndash_course_get_lessons( $course_id ) as $lesson ) {
				if ( ! $lesson instanceof \WP_Post ) {
					continue;
				}

				$topics = array();
				if ( function_exists( 'learndash_course_get_topics' ) ) {
					foreach ( (array) \learndash_course_get_topics( $course_id, $lesson->ID ) as $topic ) {
						if ( ! $topic instanceof \WP_Post ) {
							continue;
						}
						$topics[] = array(
							'topic'   => LearnDash_Guard::summarize_post( $topic ),
							'quizzes' => $this->quizzes_under( $course_id, $topic->ID ),
						);
					}
				}

				$lessons[] = array(
					'lesson'  => LearnDash_Guard::summarize_post( $lesson ),
					'topics'  => $topics,
					'quizzes' => $this->quizzes_under( $course_id, $lesson->ID ),
				);
			}

			$sections = array();
			if ( function_exists( 'learndash_course_get_sections' ) ) {
				$sections = LearnDash_Guard::normalize( \learndash_course_get_sections( $course_id ) );
			}

			$step_count = null;
			if ( function_exists( 'learndash_course_get_steps_count' ) ) {
				$step_count = (int) \learndash_course_get_steps_count( $course_id );
			}

			return LearnDash_Guard::success(
				array(
					'course'         => LearnDash_Guard::summarize_post( $course ),
					'sections'       => $sections,
					'lessons'        => $lessons,
					'course_quizzes' => $this->quizzes_under( $course_id, $course_id ),
					'step_count'     => $step_count,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * Quizzes attached directly to one parent step.
	 *
	 * @param int $course_id Course post id.
	 * @param int $parent_id Course, lesson or topic post id.
	 * @return array<int, array<string, mixed>>
	 */
	private function quizzes_under( int $course_id, int $parent_id ): array {
		if ( ! function_exists( 'learndash_course_get_quizzes' ) ) {
			return array();
		}

		$rows = array();
		foreach ( (array) \learndash_course_get_quizzes( $course_id, $parent_id ) as $quiz ) {
			if ( $quiz instanceof \WP_Post ) {
				$rows[] = LearnDash_Guard::summarize_post( $quiz );
			}
		}

		return $rows;
	}
}
