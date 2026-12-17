<?php
/**
 * Ability: learndash/get-lesson
 *
 * Returns one lesson's post fields plus its full LearnDash settings blob.
 *
 * Settings are read through `learndash_get_setting()` rather than the raw
 * `_sfwd-*` post meta, because that helper strips the per-type key prefix and
 * is the same accessor manage-lesson writes through. Reading and writing via
 * different paths is how settings drift.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Lessons
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Lessons;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Lesson extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-lesson',
			'slug_label'     => __( 'LearnDash Get Lesson', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-lesson',
			'args'           => array(
				'label'               => __( 'Get one LearnDash lesson', 'devxpert-pro' ),
				'description'         => __( 'Fetch a single lesson by id: its post fields and its full LearnDash settings (release schedule, sample/preview flag, assignment upload rules, video progression). Use get-course-structure to see where it sits in a course.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'lesson_id' ),
					'properties' => array(
						'lesson_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The lesson post id. See list-lessons.',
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
						'sub_group' => 'lessons',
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
			$post_id = (int) ( $input['lesson_id'] ?? 0 );
			$post    = LearnDash_Guard::resolve_post( $post_id, 'lesson' );

			if ( null === $post ) {
				return LearnDash_Guard::not_found_envelope( 'lesson', $post_id );
			}

			return LearnDash_Guard::success(
				array(
					'lesson'   => LearnDash_Guard::summarize_post( $post ),
					'content'  => (string) $post->post_content,
					'settings' => LearnDash_Guard::settings_of( $post ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
