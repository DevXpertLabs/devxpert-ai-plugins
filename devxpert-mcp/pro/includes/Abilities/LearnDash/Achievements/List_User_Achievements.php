<?php
/**
 * Ability: learndash/list-user-achievements
 *
 * Lists the badges one learner has earned.
 *
 * Awards are rows in the add-on's own `{prefix}ld_achievements` table, one
 * per award event, which is how a repeatable achievement records multiple
 * earns. Read through the add-on's paginated accessor rather than the table.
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

final class List_User_Achievements extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-user-achievements',
			'slug_label'     => __( 'LearnDash List User Achievements', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-user-achievements',
			'args'           => array(
				'label'               => __( 'List the achievements a learner has earned', 'devxpert-pro' ),
				'description'         => __( 'List the badges a learner has earned, newest first, with the points each carried and when it was awarded. A repeatable achievement appears once per time it was earned. Pass the learner as a user id, login or email. Use get-user-points for their running total.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user' ),
					'properties' => array(
						'user'     => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'Max rows per page.',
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

			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) );
			$page     = max( 1, (int) ( $input['page'] ?? 1 ) );

			$raw = \LearnDash\Achievements\Achievement::get_raw_by_user_id(
				(int) $user->ID,
				array(
					'limit' => $per_page,
					'page'  => $page,
				)
			);

			$rows = array();
			foreach ( (array) $raw as $row ) {
				$row  = (array) $row;
				$post = isset( $row['post_id'] ) ? get_post( (int) $row['post_id'] ) : null;

				$rows[] = array(
					'award_id'       => isset( $row['id'] ) ? (int) $row['id'] : null,
					'achievement_id' => isset( $row['post_id'] ) ? (int) $row['post_id'] : null,
					'title'          => $post instanceof \WP_Post ? (string) $post->post_title : null,
					'trigger'        => isset( $row['trigger'] ) ? (string) $row['trigger'] : null,
					'points'         => isset( $row['points'] ) ? (int) $row['points'] : null,
					'awarded_at'     => isset( $row['created_at'] ) ? (string) $row['created_at'] : null,
				);
			}

			return LearnDash_Guard::success(
				array(
					'user'         => LearnDash_Guard::summarize_user( $user ),
					'achievements' => $rows,
					'returned'     => count( $rows ),
					'page'         => $page,
					'per_page'     => $per_page,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
