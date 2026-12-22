<?php
/**
 * Ability: learndash/manage-achievement
 *
 * Omnibus create/update for achievement definitions (D17).
 *
 * The Achievements add-on has no public write API at all — its save path is a
 * `save_post` callback that reads `$_POST` and checks a nonce, so it cannot be
 * called programmatically. Everything here is `wp_insert_post()` plus meta, and
 * three things have to be right or the achievement silently never fires:
 *
 *   1. **All five scope keys are written every time.** The add-on reads each of
 *      `group_id`, `course_id`, `lesson_id`, `topic_id` and `quiz_id` when
 *      matching a trigger; a stale non-empty value left from a previous trigger
 *      makes it `continue` past the achievement. `''` means not applicable,
 *      `'all'` is the wildcard, and `0` is not valid.
 *   2. **The template cache is flushed.** `Achievement::get_templates_by_trigger()`
 *      memoises its lookup and the add-on never invalidates it on save, so a
 *      new achievement does not fire until something else clears the cache.
 *   3. **`post_status` must be `publish`.** Both the trigger lookup and the
 *      points total filter on it, so a draft achievement is inert.
 *
 * Because none of those are enforced upstream, getting any of them wrong
 * produces an achievement that looks correct in wp-admin and never awards.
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

final class Manage_Achievement extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-achievement',
			'slug_label'     => __( 'LearnDash Manage Achievement', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-achievement',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash achievement', 'devxpert-mcp' ),
				'description'         => __( 'Create a new achievement badge or update an existing one. Set action=create with a title and trigger, or action=update with an achievement_id. The trigger decides what earns it — see list-achievement-triggers for the valid keys. Scope it with course_id, lesson_id, topic_id, quiz_id or group_id: pass a post id to restrict it, the string "all" as a wildcard, or omit for triggers where it does not apply. Set occurrences to 0 for unlimited repeats. Note that an achievement only fires when published, so status defaults to publish here rather than draft.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'         => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create requires title and trigger. update requires achievement_id.',
						),
						'achievement_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update.',
						),
						'title'          => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'Badge name. Required for action=create.',
						),
						'trigger'        => array(
							'type'        => 'string',
							'description' => 'What earns this badge. Required for action=create. See list-achievement-triggers.',
						),
						'points'         => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Points awarded each time it is earned.',
						),
						'occurrences'    => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Maximum times one learner can earn it. 0 means unlimited.',
						),
						'message'        => array(
							'type'        => 'string',
							'description' => 'HTML shown in the popup when it is earned.',
						),
						'image'          => array(
							'type'        => 'string',
							'description' => 'Badge image URL.',
						),
						'status'         => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private' ),
							'description' => 'Post status. Defaults to publish — anything else and the achievement never fires.',
						),
						'course_id'      => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Restrict to one course, or "all". Omit when the trigger has no course.',
						),
						'lesson_id'      => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Restrict to one lesson, or "all".',
						),
						'topic_id'       => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Restrict to one topic, or "all".',
						),
						'quiz_id'        => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Restrict to one quiz, or "all".',
						),
						'group_id'       => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Restrict to one group, or "all".',
						),
						'percentage'     => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'maximum'     => 100,
							'description' => 'Score threshold, for the quiz_score_above trigger.',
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
			$action = trim( (string) ( $input['action'] ?? '' ) );
			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return LearnDash_Guard::failure(
					__( 'action must be either "create" or "update".', 'devxpert-mcp' ),
					'learndash_invalid_action'
				);
			}

			$triggers    = LearnDash_Guard::achievement_triggers();
			$new_trigger = trim( (string) ( $input['trigger'] ?? '' ) );

			if ( '' !== $new_trigger && ! isset( $triggers[ $new_trigger ] ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: 1: submitted trigger, 2: comma-separated list of valid triggers */
						__( '%1$s is not a trigger on this site. Valid triggers: %2$s.', 'devxpert-mcp' ),
						'"' . $new_trigger . '"',
						implode( ', ', array_keys( $triggers ) )
					),
					'learndash_unknown_trigger'
				);
			}

			$old_trigger = '';

			if ( 'create' === $action ) {
				if ( '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
					return LearnDash_Guard::failure(
						__( 'A non-empty title is required to create an achievement.', 'devxpert-mcp' ),
						'learndash_missing_title'
					);
				}

				if ( '' === $new_trigger ) {
					return LearnDash_Guard::failure(
						__( 'A trigger is required to create an achievement — without one it can never be earned. See list-achievement-triggers.', 'devxpert-mcp' ),
						'learndash_missing_trigger'
					);
				}

				$id = wp_insert_post(
					array(
						'post_type'   => LearnDash_Guard::ACHIEVEMENT_POST_TYPE,
						'post_title'  => (string) $input['title'],
						'post_status' => (string) ( $input['status'] ?? 'publish' ),
					),
					true
				);
			} else {
				$id   = (int) ( $input['achievement_id'] ?? 0 );
				$post = get_post( $id );

				if ( ! $post instanceof \WP_Post || LearnDash_Guard::ACHIEVEMENT_POST_TYPE !== $post->post_type ) {
					return LearnDash_Guard::not_found_envelope( 'achievement', $id );
				}

				$old_trigger = (string) get_post_meta( $id, 'trigger', true );

				$payload = array();
				if ( isset( $input['title'] ) ) {
					$payload['post_title'] = (string) $input['title'];
				}
				if ( isset( $input['status'] ) ) {
					$payload['post_status'] = (string) $input['status'];
				}

				if ( ! empty( $payload ) ) {
					$payload['ID'] = $id;
					$id            = wp_update_post( $payload, true );
				}
			}

			if ( is_wp_error( $id ) ) {
				return LearnDash_Guard::to_envelope( $id );
			}

			$id   = (int) $id;
			$post = get_post( $id );

			if ( ! $post instanceof \WP_Post ) {
				return LearnDash_Guard::failure(
					__( 'The achievement was written but could not be read back. Check the WordPress debug log.', 'devxpert-mcp' ),
					'learndash_write_readback_failed'
				);
			}

			$trigger = '' !== $new_trigger ? $new_trigger : $old_trigger;
			update_post_meta( $id, 'trigger', $trigger );

			foreach ( array(
				'points'              => 'points',
				'occurrences'         => 'occurrences',
				'achievement_message' => 'message',
				'image'               => 'image',
				'percentage'          => 'percentage',
			) as $meta_key => $input_key ) {
				if ( array_key_exists( $input_key, $input ) ) {
					update_post_meta( $id, $meta_key, $input[ $input_key ] );
				} elseif ( 'create' === $action ) {
					update_post_meta( $id, $meta_key, in_array( $meta_key, array( 'points', 'occurrences', 'percentage' ), true ) ? 0 : '' );
				}
			}

			// Write all five scope keys unconditionally. Leaving one behind from
			// a previous trigger is the single most common way an achievement
			// ends up correct-looking and inert.
			foreach ( LearnDash_Guard::ACHIEVEMENT_SCOPE_KEYS as $scope_key ) {
				$value = $input[ $scope_key ] ?? ( 'create' === $action ? '' : get_post_meta( $id, $scope_key, true ) );

				if ( array_key_exists( $scope_key, $input ) ) {
					$value = is_string( $value ) && 'all' === strtolower( trim( $value ) ) ? 'all' : $value;
					$value = is_numeric( $value ) ? (int) $value : (string) $value;
				}

				update_post_meta( $id, $scope_key, $value );
			}

			// The add-on never invalidates this itself, so without it the
			// achievement will not fire until some other request clears it.
			LearnDash_Guard::flush_achievement_cache( $trigger, $old_trigger );

			$data = array(
				'action'      => $action,
				'achievement' => LearnDash_Guard::summarize_achievement( $post ),
			);

			if ( 'publish' !== $post->post_status ) {
				$data['warnings'] = array(
					__( 'This achievement is not published, so it will never be awarded and will not count toward points totals.', 'devxpert-mcp' ),
				);
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
