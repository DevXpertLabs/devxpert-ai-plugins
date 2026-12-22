<?php
/**
 * Ability: learndash/list-lessons
 *
 * Reads the lesson library through `WP_Query` against the registered lesson post
 * type, resolved at runtime because LearnDash filters its slug map.
 *
 * Lessons sit directly under a course. A lesson can exist without belonging to any course, so
 * the course filter is optional rather than required — searching the whole
 * library is how you find a detached lesson to re-attach.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Lessons
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Lessons;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Lessons extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-lessons',
			'slug_label'     => __( 'LearnDash List Lessons', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-lessons',
			'args'           => array(
				'label'               => __( 'List LearnDash lessons', 'devxpert-mcp' ),
				'description'         => __( 'Search and filter LearnDash lessons. Pass course_id to list only the lessons belonging to one course, or omit it to search the whole lesson library including lessons not yet attached to any course. Returns a compact summary per lesson. Creating a lesson does not put it in a course — use attach-step for that.', 'devxpert-mcp' ),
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
							'description' => 'Only lessons whose primary course is this course. Omit to search the whole library.',
						),
						'search'    => array(
							'type'        => 'string',
							'description' => 'Free-text keyword search across title and content.',
						),
						'status'    => array(
							'type'        => 'string',
							'description' => 'Post status filter, e.g. `publish`, `draft`. Defaults to any status.',
						),
						'author'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only records owned by this user id.',
						),
						'orderby'   => array(
							'type'        => 'string',
							'enum'        => array( 'date', 'title', 'menu_order', 'modified', 'ID' ),
							'default'     => 'date',
							'description' => 'Sort key.',
						),
						'order'     => array(
							'type'        => 'string',
							'enum'        => array( 'asc', 'desc' ),
							'default'     => 'desc',
							'description' => 'Sort direction.',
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
						'sub_group' => 'lessons',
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
			return LearnDash_Guard::list_posts( 'lesson', $input, LearnDash_Guard::course_filter( $input ) );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
