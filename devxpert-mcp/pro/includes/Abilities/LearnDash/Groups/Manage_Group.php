<?php
/**
 * Ability: learndash/manage-group
 *
 * Omnibus create/update for groups (D17).
 *
 * Shares the guard's `manage_post()` flow with the other CPTs, so settings go
 * through `learndash_update_setting()` and its mirrored meta stays in step.
 *
 * A created group is inert until courses and members are attached, which is
 * why the description says so rather than leaving it to be discovered.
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

final class Manage_Group extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-group',
			'slug_label'     => __( 'LearnDash Manage Group', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-group',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash group', 'devxpert-mcp' ),
				'description'         => __( 'Create a new group or update an existing one. Set action=create with a title, or action=update with a group_id. A new group starts empty: it grants nothing until you assign courses with manage-group-courses, and has nobody in it until you add members with manage-group-membership. Common setting keys: group_price_type (open, free, paynow, subscribe, closed), group_price, group_courses_auto_enroll, certificate.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'     => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create requires title. update requires group_id.',
						),
						'group_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update.',
						),
						'title'      => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'Group title. Required for action=create.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'Group description.',
						),
						'excerpt'    => array(
							'type'        => 'string',
							'description' => 'Short summary.',
						),
						'status'     => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private' ),
							'description' => 'Post status. Defaults to draft on create.',
						),
						'slug'       => array(
							'type'        => 'string',
							'description' => 'URL slug.',
						),
						'author'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Owning user id.',
						),
						'menu_order' => array(
							'type'        => 'integer',
							'description' => 'Ordering weight.',
						),
						'settings'   => array(
							'type'                 => 'object',
							'additionalProperties' => true,
							'description'          => 'LearnDash group settings as key => value, without the post-type prefix.',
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
			return LearnDash_Guard::manage_post( 'group', 'group', $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
