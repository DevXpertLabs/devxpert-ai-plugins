<?php
/**
 * Ability: learndash/list-topics
 *
 * Reads the topic library through `WP_Query` against the registered topic post
 * type, resolved at runtime because LearnDash filters its slug map.
 *
 * Topics sit under a lesson, never directly under a course. A topic can exist without belonging to any course, so
 * the course filter is optional rather than required — searching the whole
 * library is how you find a detached topic to re-attach.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Topics
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Topics;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Topics extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-topics',
			'slug_label'     => __( 'LearnDash List Topics', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-topics',
			'args'           => array(
				'label'               => __( 'List LearnDash topics', 'devxpert-pro' ),
				'description'         => __( 'Search and filter LearnDash topics. Pass course_id to list only the topics belonging to one course, or omit it to search the whole topic library including topics not yet attached anywhere. Returns a compact summary per topic. Creating a topic does not place it under a lesson — use attach-step with the lesson as parent_id.', 'devxpert-pro' ),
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
							'description' => 'Only topics whose primary course is this course. Omit to search the whole library.',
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
						'sub_group' => 'topics',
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
			return LearnDash_Guard::list_posts( 'topic', $input, LearnDash_Guard::course_filter( $input ) );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
