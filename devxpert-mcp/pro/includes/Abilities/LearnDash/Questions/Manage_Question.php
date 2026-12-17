<?php
/**
 * Ability: learndash/manage-question
 *
 * Omnibus create/update for quiz questions (D17).
 *
 * This is the one ability in the suite that dispatches through LearnDash's own
 * `ldlms/v2` REST controller instead of calling PHP directly, and the reason is
 * specific rather than stylistic.
 *
 * A LearnDash question is stored twice: as an `sfwd-question` post and as a row
 * in the ProQuiz tables that actually holds the answers. Creating one correctly
 * means `wp_insert_post()`, then `learndash_update_pro_question()` to mint the
 * ProQuiz row, then writing `question_pro_id` back onto the post, then adding
 * the pairing to the quiz's `ld_quiz_questions` map, then
 * `learndash_proquiz_sync_question_fields()`, then the answer model — the exact
 * sequence LearnDash itself performs at
 * `src/Core/Modules/AI/Quiz_Creation/Repository.php:102-140`. Reimplementing
 * that here would be a second copy of a seven-step invariant, and getting any
 * step wrong produces a question that lists fine in wp-admin and silently
 * cannot be answered.
 *
 * `LD_REST_Questions_Controller_V2` already does all of it, including a
 * self-healing `maybe_create_pro_quiz_question()` for posts whose ProQuiz half
 * is missing. So this ability resolves the route base from settings (the bases
 * are admin-renameable) and hands the work over.
 *
 * The cost of that choice is a dependency on the `ldlms` namespace being
 * switched on, which is why `is_rest_enabled()` is checked up front and
 * reported as its own error rather than surfacing as a confusing 404.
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

final class Manage_Question extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-question',
			'slug_label'     => __( 'LearnDash Manage Question', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-question',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash quiz question', 'devxpert-pro' ),
				'description'         => __( 'Create a new question in a quiz, or update an existing one. Set action=create with quiz_id, title and answers, or action=update with question_id. Answers are required on create — LearnDash rejects a question without them, and rightly so, since a question with no answers cannot be scored. Give each answer as {answer, correct, points}; at least one should be correct for the single and multiple types. Unlike the other write abilities this one goes through LearnDash\'s own REST controller, because a question is stored both as a post and as a ProQuiz record holding the answers, and only that controller keeps the two halves in sync. It therefore requires LearnDash\'s REST API to be enabled and will say so plainly if it is not.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'      => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create requires quiz_id and title. update requires question_id.',
						),
						'question_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update. Ignored for create.',
						),
						'quiz_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The quiz this question belongs to. Required for action=create.',
						),
						'title'       => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'The question title. Required for action=create.',
						),
						'content'     => array(
							'type'        => 'string',
							'description' => 'The question text shown to the learner.',
						),
						'status'      => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private' ),
							'description' => 'Post status. Defaults to publish on create — a draft question does not appear in the quiz.',
						),
						'points'      => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Points awarded for a correct answer.',
						),
						'type'        => array(
							'type'        => 'string',
							'enum'        => array( 'single', 'multiple', 'free_answer', 'sort_answer', 'matrix_sort_answer', 'cloze_answer', 'assessment_answer', 'essay' ),
							'default'     => 'single',
							'description' => 'Question type. `single` is one correct answer, `multiple` allows several. Only settable on create.',
						),
						'answers'     => array(
							'type'        => 'array',
							'minItems'    => 1,
							'description' => 'The answer set. REQUIRED on create. On update, supplying this replaces the whole set — omit it to leave the existing answers untouched.',
							'items'       => array(
								'type'       => 'object',
								'required'   => array( 'answer' ),
								'properties' => array(
									'answer'  => array(
										'type'        => 'string',
										'description' => 'The answer text shown to the learner.',
									),
									'correct' => array(
										'type'        => 'boolean',
										'default'     => false,
										'description' => 'Whether this answer is correct.',
									),
									'points'  => array(
										'type'        => 'integer',
										'minimum'     => 0,
										'default'     => 1,
										'description' => 'Points for this answer. Only used when the question awards points per answer.',
									),
									'html'    => array(
										'type'        => 'boolean',
										'default'     => false,
										'description' => 'Whether the answer text may contain HTML.',
									),
								),
							),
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
			if ( ! LearnDash_Guard::is_rest_enabled() ) {
				return LearnDash_Guard::rest_disabled_envelope();
			}

			$action = trim( (string) ( $input['action'] ?? '' ) );
			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return LearnDash_Guard::failure(
					__( 'action must be either "create" or "update".', 'devxpert-pro' ),
					'learndash_invalid_action'
				);
			}

			$base   = LearnDash_Guard::questions_rest_base();
			$params = array();

			foreach ( array( 'title', 'content', 'status' ) as $field ) {
				if ( array_key_exists( $field, $input ) ) {
					$params[ $field ] = (string) $input[ $field ];
				}
			}

			// `points_total` is the authoritative field — it maps to ProQuiz's
			// `_points`, which is what actually scores the question. The
			// controller also accepts a bare `points`, but that only writes the
			// `question_points` post meta and leaves ProQuiz on zero, so a
			// question created with it scores nothing. Both are sent so the two
			// halves agree.
			if ( isset( $input['points'] ) ) {
				$params['points']       = (int) $input['points'];
				$params['points_total'] = (int) $input['points'];
			}

			// Translate the friendly answer shape into ProQuiz's underscore-
			// prefixed internals. Kept symmetric with what get-question returns,
			// so an agent can read a question and write it back unchanged.
			if ( isset( $input['answers'] ) && is_array( $input['answers'] ) ) {
				$answers = array();

				foreach ( $input['answers'] as $answer ) {
					if ( ! is_array( $answer ) ) {
						continue;
					}

					$answers[] = array(
						'_answer'             => (string) ( $answer['answer'] ?? '' ),
						'_correct'            => (bool) ( $answer['correct'] ?? false ),
						'_points'             => (int) ( $answer['points'] ?? 1 ),
						'_html'               => (bool) ( $answer['html'] ?? false ),
						'_graded'             => '1',
						'_gradedType'         => 'text',
						'_gradingProgression' => 'not-graded-none',
						'_sortString'         => '',
						'_sortStringHtml'     => false,
						'_type'               => 'answer',
					);
				}

				if ( empty( $answers ) ) {
					return LearnDash_Guard::failure(
						__( 'answers was supplied but contained no usable entries. Each entry must be an object with at least an "answer" string.', 'devxpert-pro' ),
						'learndash_invalid_answers'
					);
				}

				$params['answers'] = $answers;
			}

			if ( 'create' === $action ) {
				$quiz_id = (int) ( $input['quiz_id'] ?? 0 );
				$quiz    = LearnDash_Guard::resolve_post( $quiz_id, 'quiz' );

				if ( null === $quiz ) {
					return LearnDash_Guard::not_found_envelope( 'quiz', $quiz_id );
				}

				if ( '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
					return LearnDash_Guard::failure(
						__( 'A non-empty title is required to create a question.', 'devxpert-pro' ),
						'learndash_missing_title'
					);
				}

				// LearnDash rejects a question with no answer set, so catch it
				// here with a message that says what to supply rather than
				// letting a bare rest_missing_callback_param surface.
				if ( empty( $params['answers'] ) ) {
					return LearnDash_Guard::failure(
						__( 'answers is required when creating a question — a question with no answers cannot be scored. Supply at least one entry as {answer, correct, points}.', 'devxpert-pro' ),
						'learndash_missing_answers'
					);
				}

				$params['quiz']          = $quiz_id;
				$params['status']        = $params['status'] ?? 'publish';
				$params['question_type'] = (string) ( $input['type'] ?? 'single' );

				$route = $base;
			} else {
				$question_id = (int) ( $input['question_id'] ?? 0 );
				$question    = LearnDash_Guard::resolve_post( $question_id, 'question' );

				if ( null === $question ) {
					return LearnDash_Guard::not_found_envelope( 'question', $question_id );
				}

				if ( empty( $params ) ) {
					return LearnDash_Guard::failure(
						__( 'Nothing to update — supply at least one of title, content, status or points.', 'devxpert-pro' ),
						'learndash_empty_update'
					);
				}

				$route = $base . '/' . $question_id;
			}

			$envelope = LearnDash_Guard::to_envelope(
				LearnDash_Guard::dispatch_rest( 'POST', $route, $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$written_id = (int) ( $envelope['data']['id'] ?? 0 );
			$pro_id     = $written_id > 0 ? (int) get_post_meta( $written_id, 'question_pro_id', true ) : 0;

			$envelope['data'] = array(
				'action'          => $action,
				'question'        => $envelope['data'],
				'question_pro_id' => $pro_id,
				'linked'          => $pro_id > 0,
			);

			if ( $pro_id <= 0 ) {
				$envelope['warnings'] = array(
					__( 'The question post was written but no ProQuiz record is linked to it, so a learner cannot answer it. Open the question in wp-admin once to let LearnDash create the missing half.', 'devxpert-pro' ),
				);
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
