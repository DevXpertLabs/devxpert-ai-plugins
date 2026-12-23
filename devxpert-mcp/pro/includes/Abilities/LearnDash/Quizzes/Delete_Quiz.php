<?php
/**
 * Ability: learndash/delete-quiz
 *
 * Destructive tier.
 *
 * `confirm_title` is resolved server-side against the live record at execute
 * time and compared case-insensitively, so an agent must have actually read
 * the quiz before it can delete it (D18).
 *
 * Deleting the post does not tidy the course outlines that referenced it, so
 * every affected course is marked steps-dirty and reported back. Use
 * detach-step when the intent is only to remove it from one course.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Quizzes
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Quizzes;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Quiz extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-quiz',
			'slug_label'     => __( 'LearnDash Delete Quiz (destructive)', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/delete-quiz',
			'args'           => array(
				'label'               => __( 'Delete a LearnDash quiz (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete or trash a quiz. DESTRUCTIVE. Requires confirm_title to exactly match the quiz\'s current title. Its questions and any recorded attempts are NOT deleted by this — LearnDash stores them against the linked ProQuiz record — and the quiz is removed from every course outline that contained it; the response lists the affected course ids. Prefer force=false, which trashes the quiz and is reversible. To remove a quiz from one course without deleting it, use detach-step instead.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'quiz_id', 'confirm_title' ),
					'properties' => array(
						'quiz_id'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The quiz post id to delete.',
						),
						'confirm_title' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the quiz's current title on this site. Aborts otherwise.",
						),
						'force'         => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'false moves the quiz to the trash (reversible). true deletes it permanently.',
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
						'sub_group' => 'quizzes-destructive',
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
			return LearnDash_Guard::delete_post_flow( 'quiz', 'quiz', $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
