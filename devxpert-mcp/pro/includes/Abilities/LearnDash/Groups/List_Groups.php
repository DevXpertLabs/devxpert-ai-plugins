<?php
/**
 * Ability: learndash/list-groups
 *
 * Reads the group library through `WP_Query`.
 *
 * The group post type is the one LearnDash slug that is NOT prefixed — it
 * registers as the bare `groups` — which is exactly why this resolves through
 * `LearnDash_Guard::post_type()` rather than writing a literal.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Groups
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Groups;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Groups extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-groups',
			'slug_label'     => __( 'LearnDash List Groups', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-groups',
			'args'           => array(
				'label'               => __( 'List LearnDash groups', 'devxpert-mcp' ),
				'description'         => __( 'List LearnDash groups. A group bundles learners together and assigns them a set of courses in one go, and can have leaders who manage it. Supports keyword search, status and author filters, sorting and pagination. Use get-group for one group\'s detail, list-group-members for who is in it, and manage-group-courses for what it grants.', 'devxpert-mcp' ),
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
							'description' => 'Free-text keyword search.',
						),
						'status'   => array(
							'type'        => 'string',
							'description' => 'Post status filter. Defaults to any status.',
						),
						'author'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only groups owned by this user id.',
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
						'sub_group' => 'groups',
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
			return LearnDash_Guard::list_posts( 'group', $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
