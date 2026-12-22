<?php
/**
 * Ability: learndash/delete-achievement
 *
 * The widest-reaching destructive ability in the suite.
 *
 * Permanently deleting an `ld-achievement` post does not just remove the badge
 * definition. The add-on hooks `delete_post` with
 * `Achievement::clear_badge_when_achievement_deleted()`
 * (`includes/class-achievement.php:189`), which calls
 * `Database::delete_badges_by_achievement_id()` and raw-`DELETE`s **every award
 * row for that achievement, for every learner on the site**. Points totals drop
 * for all of them, and none of it is recoverable.
 *
 * Trashing is safe — the cascade is on `delete_post`, not on trash — so
 * `force=false` is the default and the permanent path needs a second,
 * separately-named acknowledgement (D20) whose message states the award count
 * it is about to destroy.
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

final class Delete_Achievement extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-achievement',
			'slug_label'     => __( 'LearnDash Delete Achievement (destructive)', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/delete-achievement',
			'args'           => array(
				'label'               => __( 'Delete a LearnDash achievement (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Delete an achievement badge. DESTRUCTIVE. Requires confirm_title to exactly match the achievement\'s current title. Permanently deleting it (force=true) also erases every award of that badge for EVERY learner on the site and reduces all their points totals — that cascade is irreversible, so it additionally requires confirm_data_loss=true. Trashing it (force=false, the default) does not trigger the cascade and is reversible, so prefer that. To remove a badge from one learner instead, use revoke-achievement.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'achievement_id', 'confirm_title' ),
					'properties' => array(
						'achievement_id'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The achievement post id to delete.',
						),
						'confirm_title'     => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the achievement's current title on this site. Aborts otherwise.",
						),
						'force'             => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'false trashes the achievement and keeps every award (reversible). true deletes it and erases all awards site-wide.',
						),
						'confirm_data_loss' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required when force=true. Acknowledges that every learner\'s award of this badge will be destroyed and their points reduced.',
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
						'sub_group' => 'achievements-destructive',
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
			$id   = (int) ( $input['achievement_id'] ?? 0 );
			$post = get_post( $id );

			if ( ! $post instanceof \WP_Post || LearnDash_Guard::ACHIEVEMENT_POST_TYPE !== $post->post_type ) {
				return LearnDash_Guard::not_found_envelope( 'achievement', $id );
			}

			$mismatch = LearnDash_Guard::confirm_title(
				(string) ( $input['confirm_title'] ?? '' ),
				(string) $post->post_title
			);
			if ( null !== $mismatch ) {
				return $mismatch;
			}

			$awarded = (int) \LearnDash\Achievements\Achievement::get_occurrences( $id );
			$force   = ! empty( $input['force'] );
			$trigger = (string) get_post_meta( $id, 'trigger', true );
			$title   = (string) $post->post_title;

			if ( $force && empty( $input['confirm_data_loss'] ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: %d: number of award records that would be destroyed */
						__( 'Permanently deleting this achievement will also erase %d award record(s) across every learner who earned it, reducing their points. Pass confirm_data_loss=true to proceed, or force=false to trash it and keep the awards. Nothing was deleted.', 'devxpert-mcp' ),
						$awarded
					),
					'learndash_data_loss_unconfirmed'
				);
			}

			$deleted = $force ? wp_delete_post( $id, true ) : wp_trash_post( $id );

			if ( ! $deleted ) {
				return LearnDash_Guard::failure(
					__( 'WordPress refused to delete the achievement. It may already be gone, or a plugin blocked the deletion.', 'devxpert-mcp' ),
					'learndash_delete_failed'
				);
			}

			LearnDash_Guard::flush_achievement_cache( $trigger );

			return LearnDash_Guard::success(
				array(
					'achievement_id'   => $id,
					'title'            => $title,
					'permanent'        => $force,
					'awards_destroyed' => $force ? $awarded : 0,
					'awards_kept'      => $force ? 0 : $awarded,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
