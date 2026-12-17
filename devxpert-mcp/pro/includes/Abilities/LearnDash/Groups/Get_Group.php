<?php
/**
 * Ability: learndash/get-group
 *
 * Returns a group with the three things that actually define it — the courses it
 * grants, and how many members and leaders it has. A group with no courses
 * grants nothing, which is easy to miss from the post alone.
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

final class Get_Group extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-group',
			'slug_label'     => __( 'LearnDash Get Group', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-group',
			'args'           => array(
				'label'               => __( 'Get one LearnDash group', 'devxpert-pro' ),
				'description'         => __( 'Fetch a single group by id: its post fields, its LearnDash settings, the courses it grants, and counts of its members and leaders. Use list-group-members and list-group-leaders for the actual people.', 'devxpert-pro' ),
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
							'description' => 'The group post id. See list-groups.',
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

			$courses = function_exists( 'learndash_group_enrolled_courses' )
				? array_values( array_map( 'intval', (array) \learndash_group_enrolled_courses( $group_id ) ) )
				: array();

			$members = function_exists( 'learndash_get_groups_user_ids' )
				? (array) \learndash_get_groups_user_ids( $group_id )
				: array();

			$leaders = function_exists( 'learndash_get_groups_administrator_ids' )
				? (array) \learndash_get_groups_administrator_ids( $group_id )
				: array();

			return LearnDash_Guard::success(
				array(
					'group'        => LearnDash_Guard::summarize_post( $group ),
					'content'      => (string) $group->post_content,
					'settings'     => LearnDash_Guard::settings_of( $group ),
					'course_ids'   => $courses,
					'course_count' => count( $courses ),
					'member_count' => count( $members ),
					'leader_count' => count( $leaders ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
