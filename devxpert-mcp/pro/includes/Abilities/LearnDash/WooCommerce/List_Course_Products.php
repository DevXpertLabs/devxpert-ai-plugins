<?php
/**
 * Ability: learndash/list-course-products
 *
 * Lists the WooCommerce products that grant LearnDash courses or groups.
 *
 * The linkage lives as `_related_course` / `_related_group` post meta on the
 * PRODUCT, not on the course, which is why this is the only reliable way to
 * answer "what does buying this sell". A product with an empty list is sold
 * but grants nothing — the usual cause of a paid learner with no access — so
 * those are flagged rather than listed as ordinary rows.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/WooCommerce
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\WooCommerce;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Course_Products extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-course-products',
			'slug_label'     => __( 'LearnDash List Course Products', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-course-products',
			'args'           => array(
				'label'               => __( 'List the WooCommerce products that grant LearnDash access', 'devxpert-mcp' ),
				'description'         => __( 'List WooCommerce products that grant access to LearnDash courses or groups, with what each one grants. Pass course_id to find which products sell one specific course. Products reported with grants_nothing=true are purchasable but linked to no course or group, which is the usual cause of a learner who has paid and has no access. Requires both WooCommerce and the LearnDash WooCommerce Integration add-on.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'course_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only products granting this course.',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'      => array(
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
						'sub_group' => 'woocommerce',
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

		if ( ! LearnDash_Guard::has_woocommerce_integration() ) {
			return LearnDash_Guard::addon_required_envelope( 'WooCommerce Integration' );
		}

		try {
			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
			$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
			$course   = (int) ( $input['course_id'] ?? 0 );

			$args = array(
				'post_type'      => 'product',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'post_status'    => 'any',
			);

			if ( $course > 0 ) {
				if ( null === LearnDash_Guard::resolve_post( $course, 'course' ) ) {
					return LearnDash_Guard::not_found_envelope( 'course', $course );
				}

				// `_related_course` is a serialized array, so LIKE is the only
				// way to filter it in SQL; the exact match is redone in PHP
				// below so a substring collision cannot produce a false hit.
				$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Scoping products to one course is the point of the filter.
					array(
						'key'     => LearnDash_Guard::WC_RELATED_COURSE_META,
						'value'   => (string) $course,
						'compare' => 'LIKE',
					),
				);
			}

			$query = new \WP_Query( $args );

			$rows = array();
			foreach ( $query->posts as $post ) {
				if ( ! $post instanceof \WP_Post ) {
					continue;
				}

				$courses = LearnDash_Guard::product_grants( (int) $post->ID, LearnDash_Guard::WC_RELATED_COURSE_META );
				$groups  = LearnDash_Guard::product_grants( (int) $post->ID, LearnDash_Guard::WC_RELATED_GROUP_META );

				if ( $course > 0 && ! in_array( $course, $courses, true ) ) {
					continue;
				}

				$rows[] = array(
					'id'             => (int) $post->ID,
					'title'          => (string) $post->post_title,
					'status'         => (string) $post->post_status,
					'course_ids'     => $courses,
					'group_ids'      => $groups,
					'grants_nothing' => empty( $courses ) && empty( $groups ),
				);
			}

			return LearnDash_Guard::success(
				array(
					'products'    => $rows,
					'returned'    => count( $rows ),
					'total'       => (int) $query->found_posts,
					'total_pages' => (int) $query->max_num_pages,
					'page'        => $page,
					'per_page'    => $per_page,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
