<?php
/**
 * Ability: learndash/get-question
 *
 * Returns one question's post fields, its LearnDash settings, and the answer
 * data held against its linked ProQuiz record.
 *
 * The answers are the substance of a question and they do NOT live on the post
 * — they are rows on the ProQuiz model reached through `question_pro_id`. A
 * reader that only looked at the post would report a question that appears
 * complete and is in fact empty, so this fetches both halves and says plainly
 * when the ProQuiz half is missing.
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

final class Get_Question extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-question',
			'slug_label'     => __( 'LearnDash Get Question', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-question',
			'args'           => array(
				'label'               => __( 'Get one LearnDash question', 'devxpert-mcp' ),
				'description'         => __( 'Fetch a single question by id: its post fields, its LearnDash settings, the quiz it belongs to, and its answers. Answers are stored against the linked ProQuiz record rather than on the post, so they are fetched separately and returned under answers, along with the answer type and points. If linked is false the ProQuiz record is missing and the question cannot be answered by a learner regardless of how complete the post looks.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'question_id' ),
					'properties' => array(
						'question_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The question post id. See list-questions.',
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
						'sub_group' => 'questions',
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
			$question_id = (int) ( $input['question_id'] ?? 0 );
			$question    = LearnDash_Guard::resolve_post( $question_id, 'question' );

			if ( null === $question ) {
				return LearnDash_Guard::not_found_envelope( 'question', $question_id );
			}

			$pro_id  = (int) get_post_meta( $question_id, 'question_pro_id', true );
			$quiz_id = function_exists( 'learndash_get_setting' )
				? (int) \learndash_get_setting( $question, 'quiz' )
				: 0;

			$answers     = array();
			$answer_type = '';
			$points      = (int) get_post_meta( $question_id, 'question_points', true );

			if ( $pro_id > 0 && class_exists( '\\WpProQuiz_Model_QuestionMapper' ) ) {
				$mapper = new \WpProQuiz_Model_QuestionMapper();
				$model  = $mapper->fetch( $pro_id );

				if ( $model instanceof \WpProQuiz_Model_Question ) {
					$answer_type = (string) $model->getAnswerType();
					$points      = (int) $model->getPoints();

					foreach ( (array) $model->getAnswerData() as $answer ) {
						if ( ! is_object( $answer ) || ! method_exists( $answer, 'getAnswer' ) ) {
							continue;
						}
						$answers[] = array(
							'answer'  => (string) $answer->getAnswer(),
							'correct' => (bool) $answer->isCorrect(),
							'points'  => method_exists( $answer, 'getPoints' ) ? (int) $answer->getPoints() : null,
							'html'    => method_exists( $answer, 'isHtml' ) ? (bool) $answer->isHtml() : null,
						);
					}
				}
			}

			return LearnDash_Guard::success(
				array(
					'question'        => LearnDash_Guard::summarize_post( $question ),
					'content'         => (string) $question->post_content,
					'quiz_id'         => $quiz_id,
					'question_pro_id' => $pro_id,
					'linked'          => $pro_id > 0,
					'type'            => '' !== $answer_type ? $answer_type : (string) get_post_meta( $question_id, 'question_type', true ),
					'points'          => $points,
					'answers'         => $answers,
					'settings'        => LearnDash_Guard::settings_of( $question ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
