<?php
/**
 * Ability: buddyboss/list-community-taxonomies
 *
 * The vocabularies other abilities accept as strings.
 *
 * Several parameters across this suite take a slug that has to already exist —
 * `member_type` when filtering the directory, `group_type` and `status` when
 * creating a group, `role` when changing someone's standing in one. A wrong
 * slug does not usually fail loudly: BuddyBoss tends to treat an unrecognised
 * type as "no filter", so the caller gets a plausible-looking result set that
 * silently ignored the constraint it asked for. This ability is how an agent
 * avoids guessing.
 *
 * **Read directly through PHP rather than REST**, which is the exception in this
 * suite rather than the rule. BuddyBoss registers no route for any of these —
 * profile and group types are declared in code or in wp-admin and exposed only
 * through `bp_get_member_types()` and friends. The usual reason to insist on
 * REST does not apply here either: these are pure reads of a global registry
 * with no per-object visibility to respect, so there is no authorization being
 * skipped.
 *
 * Every section is gated on its own component, because a site with Groups off
 * has no group types to report and should say so rather than return an empty
 * array that reads like "none are configured".
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Members
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Members;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Community_Taxonomies extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-community-taxonomies',
			'slug_label'     => __( 'BuddyBoss List Community Taxonomies', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-community-taxonomies',
			'args'           => array(
				'label'               => __( 'List the profile types, group types and role vocabularies', 'devxpert-pro' ),
				'description'         => __( 'Returns the slugs other abilities accept as strings: profile (member) types, group types, the group privacy statuses, and the group roles. Call this before passing any of them — an unrecognised type slug is usually ignored rather than rejected, so a filtered list can come back looking correct while having applied no filter at all. Sections whose component is switched off are reported as unavailable rather than returned empty, so an absent vocabulary is never mistaken for an unconfigured one.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'sections' => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'member_types', 'group_types', 'group_statuses', 'group_roles' ),
							),
							'description' => 'Which vocabularies to return. Defaults to all of them.',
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
						'sub_group' => 'members',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$sections = (array) ( $input['sections'] ?? array( 'member_types', 'group_types', 'group_statuses', 'group_roles' ) );
			$sections = array_map( 'strval', $sections );

			$data = array();

			if ( in_array( 'member_types', $sections, true ) ) {
				$data['member_types'] = $this->member_types();
			}

			if ( in_array( 'group_types', $sections, true ) ) {
				$data['group_types'] = $this->group_types();
			}

			if ( in_array( 'group_statuses', $sections, true ) ) {
				$data['group_statuses'] = $this->group_statuses();
			}

			if ( in_array( 'group_roles', $sections, true ) ) {
				$data['group_roles'] = $this->group_roles();
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Profile types, gated on the xProfile component.
	 *
	 * @return array<string, mixed>
	 */
	private function member_types(): array {
		if ( ! BuddyBoss_Guard::component_active( 'xprofile' ) ) {
			return $this->unavailable( 'xprofile' );
		}

		if ( ! function_exists( 'bp_get_member_types' ) ) {
			return $this->unavailable( 'xprofile' );
		}

		$rows = array();
		foreach ( (array) \bp_get_member_types( array(), 'objects' ) as $slug => $type ) {
			$rows[] = array(
				'slug'          => (string) $slug,
				'label'         => $this->label_of( $type ),
				'has_directory' => ! empty( $type->has_directory ),
			);
		}

		return array(
			'available' => true,
			'types'     => $rows,
			'count'     => count( $rows ),
			'note'      => empty( $rows )
				? __( 'This community defines no profile types. Passing member_type anywhere will match nothing.', 'devxpert-pro' )
				: null,
		);
	}

	/**
	 * Group types, gated on the Groups component.
	 *
	 * @return array<string, mixed>
	 */
	private function group_types(): array {
		if ( ! BuddyBoss_Guard::component_active( 'groups' ) ) {
			return $this->unavailable( 'groups' );
		}

		if ( ! function_exists( 'bp_groups_get_group_types' ) ) {
			return $this->unavailable( 'groups' );
		}

		$rows = array();
		foreach ( (array) \bp_groups_get_group_types( array(), 'objects' ) as $slug => $type ) {
			$rows[] = array(
				'slug'          => (string) $slug,
				'label'         => $this->label_of( $type ),
				'has_directory' => ! empty( $type->has_directory ),
			);
		}

		return array(
			'available' => true,
			'types'     => $rows,
			'count'     => count( $rows ),
		);
	}

	/**
	 * Group privacy statuses.
	 *
	 * Read off `buddypress()->groups->valid_status` — the same array the Groups
	 * REST controller builds its own `status` enum from — rather than written out
	 * here, so a site that has registered a custom status stays in step.
	 *
	 * @return array<string, mixed>
	 */
	private function group_statuses(): array {
		if ( ! BuddyBoss_Guard::component_active( 'groups' ) ) {
			return $this->unavailable( 'groups' );
		}

		$bp       = function_exists( 'buddypress' ) ? \buddypress() : null;
		$statuses = isset( $bp->groups->valid_status ) ? (array) $bp->groups->valid_status : array();

		return array(
			'available' => true,
			'statuses'  => array_values( array_map( 'strval', $statuses ) ),
			'note'      => __( 'public groups are listed and joinable, private groups are listed but need a request or invite, hidden groups appear only to their members.', 'devxpert-pro' ),
		);
	}

	/**
	 * Group member roles.
	 *
	 * @return array<string, mixed>
	 */
	private function group_roles(): array {
		if ( ! BuddyBoss_Guard::component_active( 'groups' ) ) {
			return $this->unavailable( 'groups' );
		}

		if ( ! function_exists( 'bp_groups_get_group_roles' ) ) {
			return $this->unavailable( 'groups' );
		}

		$rows = array();
		foreach ( (array) \bp_groups_get_group_roles() as $slug => $role ) {
			$rows[] = array(
				'slug'  => (string) $slug,
				'label' => isset( $role->name ) ? (string) $role->name : null,
			);
		}

		return array(
			'available' => true,
			'roles'     => $rows,
		);
	}

	/**
	 * Say which component is off rather than returning a bare empty list.
	 *
	 * @param string $component Component slug.
	 * @return array<string, mixed>
	 */
	private function unavailable( string $component ): array {
		return array(
			'available' => false,
			'reason'    => sprintf(
				/* translators: %s: the BuddyBoss component slug */
				__( 'The %s component is not active on this site, so it defines no vocabulary. This is not the same as having none configured.', 'devxpert-pro' ),
				$component
			),
		);
	}

	/**
	 * Pull a human label off a type object.
	 *
	 * BuddyBoss puts the display name in `labels['name']` and falls back to the
	 * registered `name` (the slug) when a type was declared without labels.
	 *
	 * @param mixed $type Type object.
	 * @return string|null
	 */
	private function label_of( $type ): ?string {
		if ( isset( $type->labels['name'] ) && '' !== $type->labels['name'] ) {
			return (string) $type->labels['name'];
		}

		return isset( $type->name ) ? (string) $type->name : null;
	}
}
