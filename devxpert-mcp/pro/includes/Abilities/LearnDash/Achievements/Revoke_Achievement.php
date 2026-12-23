<?php
/**
 * Ability: learndash/revoke-achievement
 *
 * Destructive tier. Removes badges a learner has earned.
 *
 * Revocation works on AWARD ROW ids from the add-on's own table, not on
 * achievement post ids — a learner can hold the same badge several times and
 * each is its own row. `list-user-achievements` returns those ids as
 * `award_id`, which is why this requires them rather than a post id: taking
 * a post id would have to guess which of the learner's earns to remove.
 *
 * The rows are deleted outright with no trash, and the learner's points total
 * drops accordingly.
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

final class Revoke_Achievement extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'revoke-achievement',
			'slug_label'     => __( 'LearnDash Revoke Achievement', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/revoke-achievement',
			'args'           => array(
				'label'               => __( 'Revoke earned LearnDash achievements from a learner (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Remove badges a learner has earned. DESTRUCTIVE and irreversible — the award records are deleted outright and the learner\'s points total drops. Takes award_ids, which are the per-award row ids returned by list-user-achievements, not achievement post ids; a learner can hold the same badge more than once and each earn is separate. Requires confirm_user_email to match the learner. Deleting the achievement definition itself is a different and much wider operation — see delete-achievement.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'award_ids', 'confirm_user_email' ),
					'properties' => array(
						'user'               => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'award_ids'          => array(
							'type'        => 'array',
							'minItems'    => 1,
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Award row ids from list-user-achievements (the award_id field).',
						),
						'confirm_user_email' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 254,
							'description' => "MUST equal the target learner's email address on this site. Aborts otherwise.",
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
			list( $user, $error ) = LearnDash_Guard::require_user( $input );
			if ( null !== $error ) {
				return $error;
			}

			$mismatch = LearnDash_Guard::confirm_user_email(
				(string) ( $input['confirm_user_email'] ?? '' ),
				$user
			);
			if ( null !== $mismatch ) {
				return $mismatch;
			}

			$ids = array_values( array_filter( array_map( 'intval', (array) ( $input['award_ids'] ?? array() ) ) ) );

			if ( empty( $ids ) ) {
				return LearnDash_Guard::failure(
					__( 'award_ids must contain at least one award row id. See list-user-achievements.', 'devxpert-mcp' ),
					'invalid_delete_input'
				);
			}

			$user_id = (int) $user->ID;

			// Confirm every id actually belongs to this learner before deleting
			// anything — the add-on's delete takes raw row ids and would
			// happily remove another learner's badge.
			$owned = array();
			foreach ( (array) \LearnDash\Achievements\Achievement::get_raw_by_user_id( $user_id, array( 'limit' => 0 ) ) as $row ) {
				$row = (array) $row;
				if ( isset( $row['id'] ) ) {
					$owned[] = (int) $row['id'];
				}
			}

			$foreign = array_values( array_diff( $ids, $owned ) );
			if ( ! empty( $foreign ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: %s: comma-separated list of award row ids */
						__( 'These award ids do not belong to that learner: %s. Nothing was revoked.', 'devxpert-mcp' ),
						implode( ', ', $foreign )
					),
					'learndash_award_not_owned'
				);
			}

			\LearnDash\Achievements\Achievement::delete( $ids );

			return LearnDash_Guard::success(
				array(
					'user'          => LearnDash_Guard::summarize_user( $user ),
					'revoked'       => $ids,
					'revoked_count' => count( $ids ),
					'points_total'  => class_exists( '\\LearnDash\\Achievements\\Database' )
						? (int) \LearnDash\Achievements\Database::get_user_points( $user_id )
						: null,
					'reversible'    => false,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
