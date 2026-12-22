<?php
/**
 * Ability: learndash/reorder-steps
 *
 * Reorders the steps directly under one parent — the lessons in a course, the
 * topics in a lesson, or the quizzes under any of them.
 *
 * Order in LearnDash's steps tree is array key order, so reordering means
 * rebuilding one level of the tree in the requested sequence and writing it
 * back through `set_steps_keeping_sections()`.
 *
 * The supplied list must be a complete permutation of that level's current
 * children. A partial list is rejected rather than being treated as "these
 * first, the rest after" — silently inventing an order for the omitted steps is
 * exactly the kind of plausible-looking wrong answer that is worse than a
 * refusal.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Structure
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Structure;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Reorder_Steps extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'reorder-steps',
			'slug_label'     => __( 'LearnDash Reorder Steps', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/reorder-steps',
			'args'           => array(
				'label'               => __( 'Reorder steps under a LearnDash parent', 'devxpert-mcp' ),
				'description'         => __( 'Set the order of the steps directly under one parent — the lessons in a course, the topics in a lesson, or the quizzes under a course, lesson or topic. Pass step_ids as the complete list of that level\'s children in the order you want them. The list must contain exactly the ids already at that level: a partial list is rejected rather than guessing where the omitted steps should go. Use get-course-structure to read the current order first.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'course_id', 'step_ids' ),
					'properties' => array(
						'course_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course whose outline is being reordered.',
						),
						'parent_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The parent whose children are being reordered — a lesson or topic id. Omit to reorder the course\'s top-level steps.',
						),
						'step_type' => array(
							'type'        => 'string',
							'enum'        => array( 'lesson', 'topic', 'quiz' ),
							'description' => 'Which kind of child to reorder. Required when the parent holds more than one kind, e.g. a lesson holding both topics and quizzes. Defaults to lesson at course level.',
						),
						'step_ids'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'minItems'    => 1,
							'description' => 'The complete list of child step ids in the desired order.',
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
						'sub_group' => 'structure',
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
			$course_id = (int) ( $input['course_id'] ?? 0 );
			$parent_id = (int) ( $input['parent_id'] ?? 0 );
			$step_ids  = array_values( array_map( 'intval', (array) ( $input['step_ids'] ?? array() ) ) );

			$course = LearnDash_Guard::resolve_post( $course_id, 'course' );
			if ( null === $course ) {
				return LearnDash_Guard::not_found_envelope( 'course', $course_id );
			}

			if ( empty( $step_ids ) ) {
				return LearnDash_Guard::failure(
					__( 'step_ids must contain at least one step id.', 'devxpert-mcp' ),
					'learndash_empty_order'
				);
			}

			if ( count( $step_ids ) !== count( array_unique( $step_ids ) ) ) {
				return LearnDash_Guard::failure(
					__( 'step_ids contains duplicate ids. Nothing was changed.', 'devxpert-mcp' ),
					'learndash_duplicate_step_ids'
				);
			}

			$step_type = trim( (string) ( $input['step_type'] ?? '' ) );
			if ( '' === $step_type ) {
				$step_type = $parent_id > 0 ? 'topic' : 'lesson';
			}

			$type_slug = LearnDash_Guard::post_type( $step_type );
			if ( '' === $type_slug ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_get_post_type_slug()' );
			}

			$steps_object = LearnDash_Guard::course_steps( $course_id );
			if ( null === $steps_object ) {
				return LearnDash_Guard::missing_api_envelope( 'LDLMS_Factory_Post::course_steps()' );
			}

			$tree = (array) $steps_object->get_steps( 'h' );

			$level = $this->locate_level( $tree, $course_id, $parent_id, $type_slug );
			if ( null === $level ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: 1: step type, 2: parent post id */
						__( 'No %1$s steps found under parent %2$d in this course. Use get-course-structure to see the current outline.', 'devxpert-mcp' ),
						$step_type,
						$parent_id > 0 ? $parent_id : $course_id
					),
					'learndash_level_not_found'
				);
			}

			$current = array_map( 'intval', array_keys( $level ) );

			sort( $current );
			$requested = $step_ids;
			sort( $requested );

			if ( $current !== $requested ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: 1: comma-separated submitted ids, 2: comma-separated current ids */
						__( 'step_ids must be a complete permutation of the children at this level. Submitted: %1$s. Current: %2$s. Nothing was changed.', 'devxpert-mcp' ),
						implode( ', ', $requested ),
						implode( ', ', $current )
					),
					'learndash_incomplete_order'
				);
			}

			$reordered = array();
			foreach ( $step_ids as $id ) {
				$reordered[ $id ] = $level[ $id ] ?? array();
			}

			$tree = $this->replace_level( $tree, $course_id, $parent_id, $type_slug, $reordered );

			$steps_object->set_steps_keeping_sections( $tree );

			if ( function_exists( 'learndash_course_set_steps_dirty' ) ) {
				\learndash_course_set_steps_dirty( $course_id );
			}

			return LearnDash_Guard::success(
				array(
					'course_id' => $course_id,
					'parent_id' => $parent_id > 0 ? $parent_id : $course_id,
					'step_type' => $step_type,
					'order'     => $step_ids,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * Find the child map for one parent + step type within the tree.
	 *
	 * @param array<string, mixed> $tree      Steps tree.
	 * @param int                  $course_id Course post id.
	 * @param int                  $parent_id Parent post id, 0 for course level.
	 * @param string               $type_slug Child post-type slug.
	 * @return array<int, mixed>|null
	 */
	private function locate_level( array $tree, int $course_id, int $parent_id, string $type_slug ): ?array {
		if ( $parent_id <= 0 || $parent_id === $course_id ) {
			$level = $tree[ $type_slug ] ?? null;
			return is_array( $level ) && ! empty( $level ) ? $level : null;
		}

		$found = $this->find_parent( $tree, $parent_id );
		if ( null === $found ) {
			return null;
		}

		$level = $found[ $type_slug ] ?? null;

		return is_array( $level ) && ! empty( $level ) ? $level : null;
	}

	/**
	 * Locate a parent's child container anywhere in the tree.
	 *
	 * @param array<string, mixed> $tree      Steps tree or subtree.
	 * @param int                  $parent_id Parent post id.
	 * @return array<string, mixed>|null
	 */
	private function find_parent( array $tree, int $parent_id ): ?array {
		foreach ( $tree as $children ) {
			if ( ! is_array( $children ) ) {
				continue;
			}

			if ( isset( $children[ $parent_id ] ) && is_array( $children[ $parent_id ] ) ) {
				return $children[ $parent_id ];
			}

			foreach ( $children as $grandchildren ) {
				if ( is_array( $grandchildren ) && ! empty( $grandchildren ) ) {
					$deeper = $this->find_parent( $grandchildren, $parent_id );
					if ( null !== $deeper ) {
						return $deeper;
					}
				}
			}
		}

		return null;
	}

	/**
	 * Write a reordered child map back into the tree.
	 *
	 * @param array<string, mixed> $tree      Steps tree.
	 * @param int                  $course_id Course post id.
	 * @param int                  $parent_id Parent post id, 0 for course level.
	 * @param string               $type_slug Child post-type slug.
	 * @param array<int, mixed>    $reordered The new child map.
	 * @return array<string, mixed>
	 */
	private function replace_level( array $tree, int $course_id, int $parent_id, string $type_slug, array $reordered ): array {
		if ( $parent_id <= 0 || $parent_id === $course_id ) {
			$tree[ $type_slug ] = $reordered;
			return $tree;
		}

		foreach ( $tree as $post_type => $children ) {
			if ( ! is_array( $children ) ) {
				continue;
			}

			if ( isset( $children[ $parent_id ] ) && is_array( $children[ $parent_id ] ) ) {
				$children[ $parent_id ][ $type_slug ] = $reordered;
				$tree[ $post_type ]                   = $children;
				return $tree;
			}

			foreach ( $children as $child_id => $grandchildren ) {
				if ( is_array( $grandchildren ) && ! empty( $grandchildren ) ) {
					$children[ $child_id ] = $this->replace_level( $grandchildren, $course_id, $parent_id, $type_slug, $reordered );
				}
			}

			$tree[ $post_type ] = $children;
		}

		return $tree;
	}
}
