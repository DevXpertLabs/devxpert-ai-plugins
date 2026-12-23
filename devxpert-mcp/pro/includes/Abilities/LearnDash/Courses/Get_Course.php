<?php
/**
 * Ability: learndash/get-course
 *
 * Returns one course's post fields plus its full LearnDash settings blob and a
 * step count.
 *
 * Settings are read through `learndash_get_setting()` rather than the raw
 * `_sfwd-courses` post meta, because that helper strips the per-type key prefix
 * (`sfwd-courses_course_price_type` → `course_price_type`) and is the same
 * accessor manage-course writes through. Reading and writing via different
 * paths is how settings drift.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Courses
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Courses;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Course extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-course',
			'slug_label'     => __( 'LearnDash Get Course', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-course',
			'args'           => array(
				'label'               => __( 'Get one LearnDash course', 'devxpert-mcp' ),
				'description'         => __( 'Fetch a single course by id: its post fields, its full LearnDash settings (access mode, price, prerequisites, certificate, progression) and how many steps it contains. Use get-course-structure for the actual lesson/topic/quiz tree.', 'devxpert-mcp' ),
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
						'sub_group' => 'courses',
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

			$steps = null;
			if ( function_exists( 'learndash_course_get_steps_count' ) ) {
				$steps = (int) \learndash_course_get_steps_count( $course_id );
			}

			return LearnDash_Guard::success(
				array(
					'course'     => LearnDash_Guard::summarize_post( $course ),
					'content'    => (string) $course->post_content,
					'settings'   => LearnDash_Guard::settings_of( $course ),
					'step_count' => $steps,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
