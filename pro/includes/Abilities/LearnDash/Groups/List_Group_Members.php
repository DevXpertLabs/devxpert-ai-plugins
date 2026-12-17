<?php
/**
 * Ability: learndash/list-group-members
 *
 * Lists a group's members.
 *
 * Membership and leadership are separate lists in LearnDash and a user can be
 * in either, both or neither, so they get separate abilities rather than one
 * that returns a mixed bag.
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

final class List_Group_Members extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-group-members',
			'slug_label'     => __( 'LearnDash List Group Members', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-group-members',
			'args'           => array(
				'label'               => __( 'List the members of a LearnDash group', 'devxpert-pro' ),
				'description'         => __( 'List the learners who belong to a group. Membership is what makes a group\'s courses reachable, so these are the people who would lose access if the group were deleted or its courses changed. Use list-group-leaders for the people who manage it instead.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'group_id' ),
					'properties' => array(
						'group_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The group post id.',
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
			$group_id = (int) ( $input['group_id'] ?? 0 );
			$group    = LearnDash_Guard::resolve_post( $group_id, 'group' );

			if ( null === $group ) {
				return LearnDash_Guard::not_found_envelope( 'group', $group_id );
			}

			if ( ! function_exists( 'learndash_get_groups_user_ids' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_get_groups_user_ids()' );
			}

			$rows = array();
			foreach ( (array) \learndash_get_groups_user_ids( $group_id ) as $user_id ) {
				$user = LearnDash_Guard::resolve_user( $user_id );
				if ( null !== $user ) {
					$rows[] = LearnDash_Guard::summarize_user( $user );
				}
			}

			return LearnDash_Guard::success(
				array(
					'group'   => LearnDash_Guard::summarize_post( $group ),
					'members' => $rows,
					'total'   => count( $rows ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
