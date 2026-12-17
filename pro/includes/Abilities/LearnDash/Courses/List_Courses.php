<?php
/**
 * Ability: learndash/list-courses
 *
 * Reads the course catalogue through `WP_Query` against the registered course
 * post type.
 *
 * Deliberately NOT dispatched through `ldlms/v2`: that namespace's route bases
 * are admin-renameable and the whole namespace has a kill-switch, either of
 * which would make this ability fail on a perfectly healthy site. The post type
 * is resolved via `learndash_get_post_type_slug()` because the slug map passes
 * through the `learndash_custom_post_types` filter.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Courses
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Courses;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Courses extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-courses',
			'slug_label'     => __( 'LearnDash List Courses', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-courses',
			'args'           => array(
				'label'               => __( 'List LearnDash courses', 'devxpert-pro' ),
				'description'         => __( 'Search and filter the LearnDash course catalogue. Supports keyword search, post-status and author filters, sorting and pagination. Returns a compact summary per course — id, title, slug, status, author and permalink. Use get-course for a single course\'s full settings, and get-course-structure for its lessons, topics and quizzes.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'   => array(
							'type'        => 'string',
							'description' => 'Free-text keyword search across course title and content.',
						),
						'status'   => array(
							'type'        => 'string',
							'description' => 'Post status filter, e.g. `publish`, `draft`, `pending`, `private`. Defaults to any status.',
						),
						'author'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only courses owned by this user id.',
						),
						'orderby'  => array(
							'type'        => 'string',
							'enum'        => array( 'date', 'title', 'menu_order', 'modified', 'ID' ),
							'default'     => 'date',
							'description' => 'Sort key.',
						),
						'order'    => array(
							'type'        => 'string',
							'enum'        => array( 'asc', 'desc' ),
							'default'     => 'desc',
							'description' => 'Sort direction.',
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
						'sub_group' => 'courses',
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
			return LearnDash_Guard::list_posts( 'course', $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
