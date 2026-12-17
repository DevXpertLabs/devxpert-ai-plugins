<?php
/**
 * Ability: buddyboss/list-groups
 *
 * The group directory — the id resolver for everything under `groups`.
 *
 * Two of BuddyBoss's own defaults are overridden here, both because what suits
 * a public directory is wrong for an administrative tool:
 *
 *   - `type` defaults to `alphabetical`, not BuddyBoss's `active`. The `active`
 *     scope orders by recorded last activity, so on a quiet community it can
 *     return nothing at all. The same trap as the member directory, and an empty
 *     result reads as authoritative in exactly the same way.
 *
 *   - `show_hidden` defaults to TRUE, where BuddyBoss defaults it false. Hidden
 *     groups are hidden from *members*, not from administrators, and every
 *     ability in this suite runs as one. Leaving it false would mean an agent
 *     asked to list the community's groups would quietly omit some and have no
 *     way to know. The count of hidden groups is reported so the inclusion is
 *     visible rather than silent.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Groups
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Groups;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Groups extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-groups',
			'slug_label'     => __( 'BuddyBoss List Groups', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-groups',
			'args'           => array(
				'label'               => __( 'List the social groups in this community', 'devxpert-pro' ),
				'description'         => __( 'Search and page the group directory, returning each group\'s id, name, privacy status, member count and parent — the id is what every other group ability needs. Hidden groups ARE included by default, because hidden means hidden from members rather than from administrators, and the response reports how many were included. Filter by status (public, private, hidden), by group_type, or by user_id to get just the groups one member belongs to. As with members, the default ordering is alphabetical rather than by activity: activity-based scopes can return nothing on a quiet community even when groups exist.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'      => array(
							'type'        => 'string',
							'description' => 'Free-text match against group name and description.',
						),
						'type'        => array(
							'type'        => 'string',
							'enum'        => array( 'alphabetical', 'active', 'newest', 'popular', 'random' ),
							'default'     => 'alphabetical',
							'description' => 'Directory scope. `alphabetical` and `newest` always return every group; `active` and `popular` filter on recorded activity and can come back empty on a quiet site.',
						),
						'status'      => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'public', 'private', 'hidden' ),
							),
							'description' => 'Restrict to these privacy statuses. Omit for all three.',
						),
						'group_type'  => array(
							'type'        => 'string',
							'description' => 'Restrict to one group type. See list-community-taxonomies.',
						),
						'user_id'     => array(
							'type'        => 'integer',
							'description' => 'Only groups this member belongs to.',
						),
						'parent_id'   => array(
							'type'        => 'integer',
							'description' => 'Only direct children of this group. Pass 0 for top-level groups only.',
						),
						'show_hidden' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Include hidden groups. Defaults to true — you are acting as an administrator. Set false to see the directory as an ordinary member would.',
						),
						'per_page'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'        => array(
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
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'groups' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$show_hidden = array_key_exists( 'show_hidden', $input )
				? (bool) $input['show_hidden']
				: true;

			$params = array(
				'per_page'    => max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
				'page'        => max( 1, (int) ( $input['page'] ?? 1 ) ),
				'type'        => (string) ( $input['type'] ?? 'alphabetical' ),
				'show_hidden' => $show_hidden,
			);

			foreach ( array( 'search', 'group_type' ) as $key ) {
				$value = trim( (string) ( $input[ $key ] ?? '' ) );
				if ( '' !== $value ) {
					$params[ $key ] = $value;
				}
			}

			if ( ! empty( $input['status'] ) ) {
				$params['status'] = array_values( array_map( 'strval', (array) $input['status'] ) );
			}

			if ( ! empty( $input['user_id'] ) ) {
				$params['user_id'] = (int) $input['user_id'];
			}

			// Checked with array_key_exists, not empty(): `parent_id => 0` is the
			// meaningful request for top-level groups only, and empty() would
			// discard it as though it had never been passed.
			if ( array_key_exists( 'parent_id', $input ) ) {
				$params['parent_id'] = array( (int) $input['parent_id'] );
			}

			$response = BuddyBoss_Guard::dispatch( 'GET', 'groups', $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows         = array();
			$hidden_count = 0;

			foreach ( (array) $envelope['data'] as $group ) {
				$group  = (array) $group;
				$status = (string) ( $group['status'] ?? '' );

				if ( 'hidden' === $status ) {
					++$hidden_count;
				}

				$rows[] = array(
					'id'           => isset( $group['id'] ) ? (int) $group['id'] : null,
					'name'         => $group['name'] ?? null,
					'slug'         => $group['slug'] ?? null,
					'status'       => $status,
					'parent_id'    => isset( $group['parent_id'] ) ? (int) $group['parent_id'] : 0,
					'member_count' => isset( $group['members_count'] ) ? (int) $group['members_count'] : null,
					'creator_id'   => isset( $group['creator_id'] ) ? (int) $group['creator_id'] : null,
					'date_created' => $group['date_created'] ?? null,
					'types'        => array_values( (array) ( $group['types'] ?? array() ) ),
					'enable_forum' => ! empty( $group['enable_forum'] ),
					'link'         => $group['link'] ?? null,
				);
			}

			$data = array(
				'groups'       => $rows,
				'returned'     => count( $rows ),
				'total'        => BuddyBoss_Guard::total_from( $response ),
				'scope'        => $params['type'],
				'page'         => $params['page'],
				'per_page'     => $params['per_page'],
				'show_hidden'  => $show_hidden,
				'hidden_shown' => $show_hidden ? $hidden_count : null,
			);

			// Same reasoning as the member directory: an empty first page on a
			// site that has groups means the scope filtered them out, and "no
			// groups" is a much more damaging answer than an unsorted one.
			if ( empty( $rows ) && 1 === $params['page'] && function_exists( 'groups_get_total_group_count' ) ) {
				$site_total = (int) \groups_get_total_group_count();

				if ( $site_total > 0 ) {
					$data['site_group_count'] = $site_total;
					$data['warnings']         = array(
						sprintf(
							/* translators: 1: the directory scope used, 2: total groups on the site */
							__( 'The %1$s scope returned nothing, but this site has %2$d group(s). Re-run with type=alphabetical or type=newest, and check any status or group_type filter you passed.', 'devxpert-pro' ),
							$params['type'],
							$site_total
						),
					);
				}
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
