<?php
/**
 * Ability: learndash/list-quizzes
 *
 * Reads the quiz library through `WP_Query` against the registered quiz post
 * type, resolved at runtime because LearnDash filters its slug map.
 *
 * Quizzes can sit under a course, a lesson or a topic. A quiz can exist without belonging to any course, so
 * the course filter is optional rather than required — searching the whole
 * library is how you find a detached quiz to re-attach.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Quizzes
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Quizzes;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Quizzes extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-quizzes',
			'slug_label'     => __( 'LearnDash List Quizzes', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-quizzes',
			'args'           => array(
				'label'               => __( 'List LearnDash quizzes', 'devxpert-mcp' ),
				'description'         => __( 'Search and filter LearnDash quizzes. Pass course_id to list only the quizzes belonging to one course, or omit it to search the whole quiz library. Returns a compact summary per quiz. A quiz can be attached at course, lesson or topic level — use get-course-structure to see where each one sits, and list-questions for its questions.', 'devxpert-mcp' ),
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
							'description' => 'Only quizzes whose primary course is this course. Omit to search the whole library.',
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
						'sub_group' => 'quizzes',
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
			return LearnDash_Guard::list_posts( 'quiz', $input, LearnDash_Guard::course_filter( $input ) );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
