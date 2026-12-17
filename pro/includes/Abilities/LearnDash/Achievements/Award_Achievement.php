<?php
/**
 * Ability: learndash/award-achievement
 *
 * Awards a specific badge to a specific learner.
 *
 * Uses `Achievement::store()` rather than `Achievement::create_new()`.
 * `create_new()` is trigger-scoped and fuzzy — it evaluates every published
 * achievement matching a trigger, may award none or several, and returns
 * nothing to say which. For "give this learner this badge" that is the wrong
 * contract; `store()` is deterministic.
 *
 * `store()` fires no hooks, so the documented post-award action is dispatched
 * here — otherwise cascade achievements like earn_badges_points_count would
 * never notice.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Achievements
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Achievements;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Award_Achievement extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'award-achievement',
			'slug_label'     => __( 'LearnDash Award Achievement', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/award-achievement',
			'args'           => array(
				'label'               => __( 'Award a LearnDash achievement to a learner', 'devxpert-pro' ),
				'description'         => __( 'Give a specific badge to a specific learner, bypassing its trigger. Use this to grant an achievement manually; the learner does not have to have met the condition. The badge\'s own points are recorded with the award. Respects the achievement\'s occurrence limit by default — pass ignore_limit=true to award beyond it. Pass the learner as a user id, login or email.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'achievement_id' ),
					'properties' => array(
						'user'           => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'achievement_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The achievement post id to award. See list-achievements.',
						),
						'ignore_limit'   => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Award even when the learner has already hit this achievement\'s occurrence limit.',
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
						'sub_group' => 'achievements',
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

		if ( ! LearnDash_Guard::has_achievements() ) {
			return LearnDash_Guard::addon_required_envelope( 'Achievements' );
		}

		try {
			list( $user, $error ) = LearnDash_Guard::require_user( $input );
			if ( null !== $error ) {
				return $error;
			}

			$id   = (int) ( $input['achievement_id'] ?? 0 );
			$post = get_post( $id );

			if ( ! $post instanceof \WP_Post || LearnDash_Guard::ACHIEVEMENT_POST_TYPE !== $post->post_type ) {
				return LearnDash_Guard::not_found_envelope( 'achievement', $id );
			}

			$user_id = (int) $user->ID;

			if ( 'publish' !== $post->post_status ) {
				return LearnDash_Guard::failure(
					__( 'This achievement is not published. An unpublished badge is excluded from the learner\'s totals, so awarding it would record something that does not count.', 'devxpert-pro' ),
					'learndash_achievement_unpublished'
				);
			}

			$limit = (int) get_post_meta( $id, 'occurrences', true );
			$held  = (int) \LearnDash\Achievements\Achievement::get_occurrences( $id, $user_id );

			if ( $limit > 0 && $held >= $limit && empty( $input['ignore_limit'] ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: 1: times already earned, 2: the achievement's occurrence limit */
						__( 'This learner has already earned it %1$d time(s) and the limit is %2$d. Pass ignore_limit=true to award anyway. Nothing was changed.', 'devxpert-pro' ),
						$held,
						$limit
					),
					'learndash_occurrence_limit_reached'
				);
			}

			$award_id = \LearnDash\Achievements\Achievement::store( $post, $user_id );

			if ( empty( $award_id ) ) {
				return LearnDash_Guard::failure(
					__( 'The Achievements add-on refused to record the award. Its awards table may not exist yet — it is only created on activation and on admin_init.', 'devxpert-pro' ),
					'learndash_award_failed'
				);
			}

			// store() fires nothing, so cascade triggers would never see this.
			do_action(
				'learndash_achievements_after_create_achievement',
				(string) get_post_meta( $id, 'trigger', true ),
				$user_id,
				0,
				null,
				null,
				null,
				null,
				null,
				$post
			);

			return LearnDash_Guard::success(
				array(
					'user'         => LearnDash_Guard::summarize_user( $user ),
					'achievement'  => LearnDash_Guard::summarize_achievement( $post ),
					'award_id'     => (int) $award_id,
					'times_held'   => $held + 1,
					'points_total' => class_exists( '\\LearnDash\\Achievements\\Database' )
						? (int) \LearnDash\Achievements\Database::get_user_points( $user_id )
						: null,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
