<?php
/**
 * Ability: learndash/list-questions
 *
 * Lists the questions belonging to one quiz.
 *
 * Reads through `learndash_get_quiz_questions()`, which returns the quiz's
 * question map as `question_post_id => question_pro_id`. That pairing is the
 * thing worth surfacing: a LearnDash question is stored twice, once as an
 * `sfwd-question` post and once as a row in the ProQuiz tables, and almost
 * every confusing question bug comes from the two halves disagreeing. A
 * question whose `question_pro_id` is 0 is a half-created record that will show
 * in the admin list but cannot be answered, so it is flagged here rather than
 * reported as healthy.
 *
 * Scoped to one quiz by design — questions are meaningless outside a quiz, and
 * the V2 collection endpoint requires the same parameter.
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

final class List_Questions extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-questions',
			'slug_label'     => __( 'LearnDash List Questions', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-questions',
			'args'           => array(
				'label'               => __( 'List the questions in a LearnDash quiz', 'devxpert-mcp' ),
				'description'         => __( 'List every question belonging to one quiz, in quiz order. Returns each question\'s post id, title, type and points, plus its question_pro_id — the linked ProQuiz record where the answers actually live. A question reported with linked=false is a half-created record: the post exists but its ProQuiz row does not, so it will appear in wp-admin yet cannot be answered. Questions only exist inside a quiz, so quiz_id is required.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'quiz_id' ),
					'properties' => array(
						'quiz_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The quiz post id. See list-quizzes.',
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
			$quiz_id = (int) ( $input['quiz_id'] ?? 0 );
			$quiz    = LearnDash_Guard::resolve_post( $quiz_id, 'quiz' );

			if ( null === $quiz ) {
				return LearnDash_Guard::not_found_envelope( 'quiz', $quiz_id );
			}

			if ( ! function_exists( 'learndash_get_quiz_questions' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_get_quiz_questions()' );
			}

			$map    = (array) \learndash_get_quiz_questions( $quiz_id );
			$rows   = array();
			$broken = 0;

			foreach ( $map as $question_post_id => $question_pro_id ) {
				$question = get_post( (int) $question_post_id );
				if ( ! $question instanceof \WP_Post ) {
					continue;
				}

				$pro_id = (int) $question_pro_id;
				if ( $pro_id <= 0 ) {
					++$broken;
				}

				$rows[] = array(
					'id'              => (int) $question->ID,
					'title'           => (string) $question->post_title,
					'status'          => (string) $question->post_status,
					'question_pro_id' => $pro_id,
					'linked'          => $pro_id > 0,
					'type'            => (string) get_post_meta( (int) $question->ID, 'question_type', true ),
					'points'          => (int) get_post_meta( (int) $question->ID, 'question_points', true ),
				);
			}

			return LearnDash_Guard::success(
				array(
					'quiz'               => LearnDash_Guard::summarize_post( $quiz ),
					'questions'          => $rows,
					'total'              => count( $rows ),
					'unlinked_questions' => $broken,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
