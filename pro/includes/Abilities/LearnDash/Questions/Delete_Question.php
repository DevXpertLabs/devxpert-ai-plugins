<?php
/**
 * Ability: learndash/delete-question
 *
 * Destructive tier.
 *
 * Deleting a question is the mirror of creating one: the post is only half the
 * record, and removing it without removing the ProQuiz row and the quiz's
 * `ld_quiz_questions` pairing leaves the quiz pointing at a question that no
 * longer exists. So this dispatches to LearnDash's own `ldlms/v2` controller
 * for the same reason `manage-question` does, and requires the REST API to be
 * on.
 *
 * `confirm_title` is resolved server-side against the live record at execute
 * time and compared case-insensitively (D18).
 *
 * Note that unlike the other deletes in this suite, `force=true` is the only
 * honest option for a question: a trashed question stays in the quiz's question
 * map, so trashing it produces exactly the dangling pairing this ability exists
 * to avoid. The parameter is therefore absent rather than defaulted.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Questions
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Questions;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Question extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-question',
			'slug_label'     => __( 'LearnDash Delete Question (destructive)', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/delete-question',
			'args'           => array(
				'label'               => __( 'Delete a LearnDash quiz question (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Permanently delete a question and its linked ProQuiz record. DESTRUCTIVE and irreversible — there is no trash step, because a trashed question stays in the quiz\'s question map and leaves the quiz pointing at something that is no longer there. Requires confirm_title to exactly match the question\'s current title. Recorded learner attempts that referenced this question are not removed. Goes through LearnDash\'s REST controller so both halves of the record are cleaned up, and therefore requires the LearnDash REST API to be enabled.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'question_id', 'confirm_title' ),
					'properties' => array(
						'question_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The question post id to delete.',
						),
						'confirm_title' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the question's current title on this site. Aborts otherwise.",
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
						'sub_group' => 'questions-destructive',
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
			if ( ! LearnDash_Guard::is_rest_enabled() ) {
				return LearnDash_Guard::rest_disabled_envelope();
			}

			$question_id = (int) ( $input['question_id'] ?? 0 );
			$question    = LearnDash_Guard::resolve_post( $question_id, 'question' );

			if ( null === $question ) {
				return LearnDash_Guard::not_found_envelope( 'question', $question_id );
			}

			$mismatch = LearnDash_Guard::confirm_title(
				(string) ( $input['confirm_title'] ?? '' ),
				(string) $question->post_title
			);
			if ( null !== $mismatch ) {
				return $mismatch;
			}

			$title   = (string) $question->post_title;
			$pro_id  = (int) get_post_meta( $question_id, 'question_pro_id', true );
			$quiz_id = function_exists( 'learndash_get_setting' )
				? (int) \learndash_get_setting( $question, 'quiz' )
				: 0;

			$envelope = LearnDash_Guard::to_envelope(
				LearnDash_Guard::dispatch_rest(
					'DELETE',
					LearnDash_Guard::questions_rest_base() . '/' . $question_id,
					array( 'force' => true )
				)
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			if ( $quiz_id > 0 && function_exists( 'learndash_set_quiz_questions_dirty' ) ) {
				\learndash_set_quiz_questions_dirty( $quiz_id );
			}

			return LearnDash_Guard::success(
				array(
					'question_id'     => $question_id,
					'title'           => $title,
					'quiz_id'         => $quiz_id,
					'question_pro_id' => $pro_id,
					'permanent'       => true,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
