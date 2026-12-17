<?php
/**
 * Ability: learndash/list-achievements
 *
 * Lists achievement definitions, which are the `ld-achievement` CPT.
 *
 * Reports the award count per definition, because a badge nobody has earned
 * usually means its trigger or scope is misconfigured rather than that the
 * site is quiet.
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

final class List_Achievements extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-achievements',
			'slug_label'     => __( 'LearnDash List Achievements', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-achievements',
			'args'           => array(
				'label'               => __( 'List LearnDash achievements', 'devxpert-pro' ),
				'description'         => __( 'List the achievement definitions on this site — the badges learners can earn. Each returns its trigger (what earns it), points, occurrence limit, scope and how many times it has been awarded. Requires the LearnDash Achievements add-on. Use list-triggers to see the valid trigger keys.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'trigger'  => array(
							'type'        => 'string',
							'description' => 'Only achievements using this trigger key. See list-triggers.',
						),
						'status'   => array(
							'type'        => 'string',
							'description' => 'Post status filter. Defaults to any.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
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
			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
			$page     = max( 1, (int) ( $input['page'] ?? 1 ) );

			$status = trim( (string) ( $input['status'] ?? '' ) );

			$args = array(
				'post_type'      => 'ld-achievement',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'post_status'    => '' !== $status ? $status : 'any',
			);

			$trigger = trim( (string) ( $input['trigger'] ?? '' ) );
			if ( '' !== $trigger ) {
				$args['meta_key']   = 'trigger'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filtering by trigger is the point of the filter.
				$args['meta_value'] = $trigger;  // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			}

			$query = new \WP_Query( $args );

			$rows = array();
			foreach ( $query->posts as $post ) {
				if ( $post instanceof \WP_Post ) {
					$rows[] = LearnDash_Guard::summarize_achievement( $post );
				}
			}

			return LearnDash_Guard::success(
				array(
					'achievements' => $rows,
					'total'        => (int) $query->found_posts,
					'total_pages'  => (int) $query->max_num_pages,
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
