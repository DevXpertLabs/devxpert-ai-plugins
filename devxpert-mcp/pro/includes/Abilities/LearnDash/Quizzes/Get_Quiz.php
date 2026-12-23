<?php
/**
 * Ability: learndash/get-quiz
 *
 * Returns one quiz's post fields plus its full LearnDash settings blob.
 *
 * Settings are read through `learndash_get_setting()` rather than the raw
 * `_sfwd-*` post meta, because that helper strips the per-type key prefix and
 * is the same accessor manage-quiz writes through. Reading and writing via
 * different paths is how settings drift.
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

final class Get_Quiz extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-quiz',
			'slug_label'     => __( 'LearnDash Get Quiz', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-quiz',
			'args'           => array(
				'label'               => __( 'Get one LearnDash quiz', 'devxpert-mcp' ),
				'description'         => __( 'Fetch a single quiz by id: its post fields, its full LearnDash settings (passing percentage, retry limits, certificate, question display), and its linked ProQuiz id. The ProQuiz id matters because a quiz\'s questions and statistics are stored against it rather than against the post.', 'devxpert-mcp' ),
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
						'sub_group' => 'quizzes',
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
			$post_id = (int) ( $input['quiz_id'] ?? 0 );
			$post    = LearnDash_Guard::resolve_post( $post_id, 'quiz' );

			if ( null === $post ) {
				return LearnDash_Guard::not_found_envelope( 'quiz', $post_id );
			}

			$quiz_pro_id = null;
			if ( function_exists( 'learndash_get_setting' ) ) {
				$quiz_pro_id = (int) \learndash_get_setting( $post, 'quiz_pro' );
			}

			return LearnDash_Guard::success(
				array(
					'quiz'        => LearnDash_Guard::summarize_post( $post ),
					'content'     => (string) $post->post_content,
					'settings'    => LearnDash_Guard::settings_of( $post ),
					'quiz_pro_id' => $quiz_pro_id,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
