<?php
/**
 * Ability: learndash/delete-course
 *
 * Destructive tier. Deleting a course does NOT delete its lessons, topics or
 * quizzes — they survive as orphans still carrying a `course_id` pointing at a
 * post that no longer exists, invisible in the admin and unreachable by
 * learners. That is a materially different outcome from "the course and its
 * content are gone", so a course that still has steps requires a second,
 * separately-named acknowledgement (D20) rather than being silently deleted.
 *
 * Enrolment records and progress activity for the course are likewise left
 * behind; LearnDash has no cascade for them either.
 *
 * `confirm_title` is resolved server-side against the live record at execute
 * time and compared case-insensitively, so an agent must have actually read the
 * course before it can delete it (D18).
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

final class Delete_Course extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-course',
			'slug_label'     => __( 'LearnDash Delete Course (destructive)', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/delete-course',
			'args'           => array(
				'label'               => __( 'Delete a LearnDash course (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Permanently delete or trash a course. DESTRUCTIVE. Requires confirm_title to exactly match the course\'s current title. Deleting a course does NOT delete its lessons, topics or quizzes — they are left orphaned and unreachable — so if the course still has steps you must also pass confirm_orphan_steps=true. Enrolment and progress records are also left behind. Prefer force=false, which moves the course to the trash and is reversible.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course_id', 'confirm_title' ),
					'properties' => array(
						'course_id'            => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course post id to delete.',
						),
						'confirm_title'        => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the course's current title on this site. Aborts otherwise.",
						),
						'confirm_orphan_steps' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required to be true when the course still has lessons, topics or quizzes. Acknowledges that those steps will be left orphaned rather than deleted.',
						),
						'force'                => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'false moves the course to the trash (reversible). true deletes it permanently.',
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
						'sub_group' => 'courses-destructive',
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

			$mismatch = LearnDash_Guard::confirm_title(
				(string) ( $input['confirm_title'] ?? '' ),
				(string) $course->post_title
			);
			if ( null !== $mismatch ) {
				return $mismatch;
			}

			$step_count = 0;
			if ( function_exists( 'learndash_course_get_steps_count' ) ) {
				$step_count = (int) \learndash_course_get_steps_count( $course_id );
			}

			if ( $step_count > 0 && empty( $input['confirm_orphan_steps'] ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: %d: number of course steps */
						__( 'This course still has %d step(s). Deleting it will leave them orphaned rather than deleting them. Pass confirm_orphan_steps=true to proceed. Nothing was deleted.', 'devxpert-pro' ),
						$step_count
					),
					'learndash_orphan_steps_unconfirmed'
				);
			}

			$force   = ! empty( $input['force'] );
			$title   = (string) $course->post_title;
			$deleted = $force
				? wp_delete_post( $course_id, true )
				: wp_trash_post( $course_id );

			if ( ! $deleted ) {
				return LearnDash_Guard::failure(
					__( 'WordPress refused to delete the course. It may already be gone, or a plugin blocked the deletion.', 'devxpert-pro' ),
					'learndash_delete_failed'
				);
			}

			return LearnDash_Guard::success(
				array(
					'course_id'      => $course_id,
					'title'          => $title,
					'permanent'      => $force,
					'orphaned_steps' => $step_count,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
