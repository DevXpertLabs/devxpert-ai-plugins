<?php
/**
 * Ability: buddyboss/get-community-overview
 *
 * The first call an agent should make against a BuddyBoss site.
 *
 * BuddyBoss is sixteen independently switchable components sharing one plugin,
 * and roughly two thirds of this suite's abilities are unreachable on any given
 * site because their component is off. Discovering that one failed call at a
 * time is slow and reads like the tooling is broken, so this answers it once,
 * up front, in the shape an agent needs: what is on, what is off, and what the
 * caller is allowed to do.
 *
 * Folded into a single round trip rather than three abilities, because these
 * are always wanted together on first contact:
 *
 *   - `components` — the component map, from the LEGACY `bp-active-components`
 *     registry via `bp_is_active()`. That is the registry BuddyBoss itself
 *     consults when deciding whether to register a REST route, so it is the
 *     one that predicts whether an ability will work. The newer
 *     `bb-active-features` option is dual-written but can drift, and reporting
 *     it here would produce an overview that disagrees with reality.
 *   - `settings` — read-only. Writing site settings is permanently denied in
 *     this suite: `POST /settings` can rewrite BuddyBoss's own REST kill
 *     switches, so an agent holding it could disable its own guardrails.
 *   - `permissions` — `/members/me/permissions`, BuddyBoss's own answer to
 *     "what may the current user do". Cheap, and it saves an agent inferring
 *     capability from failed writes.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Orientation
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Orientation;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Community_Overview extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-community-overview',
			'slug_label'     => __( 'BuddyBoss Get Community Overview', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-community-overview',
			'args'           => array(
				'label'               => __( 'Get an overview of this BuddyBoss community', 'devxpert-pro' ),
				'description'         => __( 'START HERE on any BuddyBoss site. Reports which of the sixteen components are switched on, the community\'s size, the site-wide settings, and what the current user is permitted to do. BuddyBoss only registers a component\'s REST routes while that component is active, so roughly two thirds of the abilities in this group are unreachable on a typical site — this tells you which, in one call, instead of one failed request at a time. Narrow with sections to skip parts you do not need. Settings are read-only here by design: writing them could disable the very REST switches these abilities depend on.', 'devxpert-pro' ),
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
								'enum' => array( 'components', 'counts', 'settings', 'permissions' ),
							),
							'description' => 'Which parts to return. Defaults to components, counts and permissions — settings is omitted unless asked for, because it is long.',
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
						'sub_group' => 'orientation',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		// No component argument: this ability's whole job is to report on
		// components, so it must run even when most of them are off.
		$preflight = BuddyBoss_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$sections = (array) ( $input['sections'] ?? array( 'components', 'counts', 'permissions' ) );
			$sections = array_map( 'strval', $sections );

			$data = array(
				'platform_version' => defined( 'BP_PLATFORM_VERSION' ) ? (string) BP_PLATFORM_VERSION : null,
				'rest_base'        => BuddyBoss_Guard::rest_base(),
			);

			if ( in_array( 'components', $sections, true ) ) {
				$data['components'] = $this->components();
			}

			if ( in_array( 'counts', $sections, true ) ) {
				$data['counts'] = $this->counts();
			}

			if ( in_array( 'settings', $sections, true ) ) {
				$data['settings'] = $this->rest_section( 'GET', 'settings' );
			}

			if ( in_array( 'permissions', $sections, true ) ) {
				$data['permissions'] = $this->rest_section( 'GET', 'members/me/permissions' );
			}

			$data['limits'] = array(
				__( 'Admin moderation is not exposed by BuddyBoss over REST: members can be blocked and content reported, but there is no route to suspend a member or hide content site-wide.', 'devxpert-pro' ),
				__( 'Forums can be created and edited but not deleted — deleting one cascades to every topic and reply inside it.', 'devxpert-pro' ),
				__( 'Site settings and component activation are read-only here. They can rewrite the REST switches these abilities depend on.', 'devxpert-pro' ),
			);

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * The component map, split into what works and what does not.
	 *
	 * Split rather than returned as a flat list of booleans because the
	 * question an agent actually has is "what can I do here", and a list it can
	 * read straight off answers that faster than sixteen true/false pairs.
	 *
	 * @return array<string, mixed>
	 */
	private function components(): array {
		$active   = array();
		$inactive = array();

		foreach ( BuddyBoss_Guard::COMPONENT_LABELS as $slug => $label ) {
			$row = array(
				'component' => $slug,
				'label'     => $label,
			);

			if ( BuddyBoss_Guard::component_active( $slug ) ) {
				$active[] = $row;
			} else {
				$inactive[] = $row;
			}
		}

		return array(
			'active'         => $active,
			'inactive'       => $inactive,
			'active_count'   => count( $active ),
			'inactive_count' => count( $inactive ),
			'note'           => __( 'Abilities whose component appears under inactive will decline with buddyboss_component_inactive until it is switched on. Documents and videos have no component of their own — BuddyBoss keeps them switched together with media.', 'devxpert-pro' ),
		);
	}

	/**
	 * Headline community counts, each guarded on its own component.
	 *
	 * @return array<string, mixed>
	 */
	private function counts(): array {
		$counts = array();

		if ( function_exists( 'bp_core_get_active_member_count' ) ) {
			$counts['active_members'] = (int) \bp_core_get_active_member_count();
		}

		if ( BuddyBoss_Guard::component_active( 'groups' ) && function_exists( 'groups_get_total_group_count' ) ) {
			$counts['groups'] = (int) \groups_get_total_group_count();
		}

		if ( BuddyBoss_Guard::component_active( 'activity' ) && function_exists( 'bp_activity_get' ) ) {
			$activity = \bp_activity_get(
				array(
					'per_page'    => 1,
					'count_total' => true,
				)
			);

			if ( is_array( $activity ) && isset( $activity['total'] ) ) {
				$counts['activity_items'] = (int) $activity['total'];
			}
		}

		return $counts;
	}

	/**
	 * Fetch one REST-backed section, degrading to a note rather than failing.
	 *
	 * A refused sub-section must not take the whole overview down with it —
	 * the component map is the valuable part and is computed locally.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route relative to the namespace.
	 * @return array<string, mixed>
	 */
	private function rest_section( string $method, string $route ): array {
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( $method, $route )
		);

		if ( empty( $envelope['success'] ) ) {
			return array(
				'available' => false,
				'reason'    => $envelope['message'] ?? null,
			);
		}

		return array(
			'available' => true,
			'data'      => $envelope['data'] ?? null,
		);
	}
}
