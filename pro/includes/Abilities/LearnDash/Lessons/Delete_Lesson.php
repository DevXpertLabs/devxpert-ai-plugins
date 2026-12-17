<?php
/**
 * Ability: learndash/delete-lesson
 *
 * Destructive tier.
 *
 * `confirm_title` is resolved server-side against the live record at execute
 * time and compared case-insensitively, so an agent must have actually read
 * the lesson before it can delete it (D18).
 *
 * Deleting the post does not tidy the course outlines that referenced it, so
 * every affected course is marked steps-dirty and reported back. Use
 * detach-step when the intent is only to remove it from one course.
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

final class Delete_Lesson extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-lesson',
			'slug_label'     => __( 'LearnDash Delete Lesson (destructive)', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/delete-lesson',
			'args'           => array(
				'label'               => __( 'Delete a LearnDash lesson (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Permanently delete or trash a lesson. DESTRUCTIVE. Requires confirm_title to exactly match the lesson\'s current title. Any topics and quizzes nested under it are NOT deleted — they survive as orphans — and the lesson is removed from every course outline that contained it; the response lists the affected course ids. Prefer force=false, which trashes the lesson and is reversible. To remove a lesson from one course without deleting it, use detach-step instead.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'lesson_id', 'confirm_title' ),
					'properties' => array(
						'lesson_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The lesson post id to delete.',
						),
						'confirm_title' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the lesson's current title on this site. Aborts otherwise.",
						),
						'force'         => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'false moves the lesson to the trash (reversible). true deletes it permanently.',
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
						'sub_group' => 'lessons-destructive',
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
			return LearnDash_Guard::delete_post_flow( 'lesson', 'lesson', $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
