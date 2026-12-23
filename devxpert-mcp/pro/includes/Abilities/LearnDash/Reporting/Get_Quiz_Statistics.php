<?php
/**
 * Ability: learndash/get-quiz-statistics
 *
 * Aggregate performance for one quiz across everyone who took it.
 *
 * Dispatches to LearnDash's `ldlms/v2` quiz-statistics controller — the second
 * and last REST-backed ability in the suite, for the same reason as the
 * question writes: the statistics live in the ProQuiz tables behind a
 * non-trivial aggregation, and reimplementing that would be a second copy of
 * arithmetic that has to agree with what admins see on LearnDash's own
 * reporting screen.
 *
 * Because it depends on the `ldlms` namespace, the kill-switch is checked up
 * front and the route base resolved from settings.
 *
 * Statistics are only recorded when the quiz has "statistics" enabled in its
 * settings. A quiz with attempts but no statistics returns an empty set, which
 * is reported as such rather than as "nobody took it" — those are different
 * answers and confusing them would be worse than failing.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Reporting
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Reporting;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Quiz_Statistics extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-quiz-statistics',
			'slug_label'     => __( 'LearnDash Get Quiz Statistics', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-quiz-statistics',
			'args'           => array(
				'label'               => __( 'Get aggregate statistics for a LearnDash quiz', 'devxpert-mcp' ),
				'description'         => __( 'Aggregate performance for one quiz across everyone who has taken it, as recorded in LearnDash\'s statistics tables. Requires the quiz to have statistics enabled in its settings — a quiz with attempts but statistics switched off returns an empty set, and that is reported distinctly from "nobody took it". Goes through LearnDash\'s own REST controller so the figures match its reporting screen, and therefore needs the LearnDash REST API enabled. For one learner\'s attempts use list-quiz-attempts.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'quiz_id' ),
					'properties' => array(
						'quiz_id'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The quiz post id. See list-quizzes.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 25,
							'description' => 'Max statistic rows per page.',
						),
						'page'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => 'Page number (1-indexed).',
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
						'sub_group' => 'reporting',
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

			$quiz_id = (int) ( $input['quiz_id'] ?? 0 );
			$quiz    = LearnDash_Guard::resolve_post( $quiz_id, 'quiz' );

			if ( null === $quiz ) {
				return LearnDash_Guard::not_found_envelope( 'quiz', $quiz_id );
			}

			// V2 setting keys, not the V1 ones that happen to be named after the
			// post type — using the post-type-shaped key would both read the
			// wrong setting and bake a slug literal into the suite.
			$base  = LearnDash_Guard::rest_base( 'quizzes_v2', LearnDash_Guard::post_type( 'quiz' ) );
			$stats = LearnDash_Guard::rest_base( 'quizzes-statistics_v2', 'statistics' );

			$envelope = LearnDash_Guard::to_envelope(
				LearnDash_Guard::dispatch_rest(
					'GET',
					$base . '/' . $quiz_id . '/' . $stats,
					array(
						'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 25 ) ) ),
						'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
					)
				)
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows = is_array( $envelope['data'] ) ? $envelope['data'] : array();

			$data = array(
				'quiz'       => LearnDash_Guard::summarize_post( $quiz ),
				'statistics' => $rows,
				'returned'   => count( $rows ),
			);

			// Distinguish "statistics are off" from "nobody took it" — the same
			// empty array means both, and they call for different actions.
			if ( empty( $rows ) ) {
				$enabled = function_exists( 'learndash_get_setting' )
					? (string) \learndash_get_setting( $quiz, 'statisticsOn' )
					: '';

				$data['statistics_enabled'] = ( 'on' === $enabled || '1' === $enabled || 'yes' === $enabled );
				$data['note']               = $data['statistics_enabled']
					? __( 'Statistics are enabled for this quiz but none are recorded yet — nobody has completed an attempt.', 'devxpert-mcp' )
					: __( 'This quiz does not have statistics enabled, so LearnDash records none regardless of how many attempts it has. Enable statistics in the quiz settings to start collecting them; past attempts will not be backfilled.', 'devxpert-mcp' );
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
