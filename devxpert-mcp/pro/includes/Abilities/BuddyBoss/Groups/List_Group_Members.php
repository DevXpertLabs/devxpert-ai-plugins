<?php
/**
 * Ability: buddyboss/list-group-members
 *
 * Who is in a group, and in what role.
 *
 * Ships before any membership write, because BuddyBoss's membership operations
 * are quiet about targets that are not in the state they assume: banning
 * somebody who is not a member no-ops rather than erroring, and so does
 * promoting somebody who is already an organizer. Reading current state first is
 * the only way to know a write did anything.
 *
 * **Two BuddyBoss defaults are inverted here, and they are the reason this
 * ability needs writing carefully rather than passing parameters straight
 * through.** `exclude_admins` and `exclude_banned` both default to TRUE on the
 * underlying route — sensible for rendering a public member list, actively
 * misleading for administration:
 *
 *   - With admins excluded, "who runs this group?" returns everyone except the
 *     answer.
 *   - With banned members excluded, checking whether somebody is banned finds
 *     nothing and looks exactly like "they were never a member" — which would
 *     lead an agent to re-invite a person the group deliberately removed.
 *
 * Both default to included here, and the role breakdown is returned alongside
 * the rows so the composition is legible without counting.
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

final class List_Group_Members extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-group-members',
			'slug_label'     => __( 'BuddyBoss List Group Members', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-group-members',
			'args'           => array(
				'label'               => __( 'List the members of one group and their roles', 'devxpert-mcp' ),
				'description'         => __( 'Returns who belongs to a group, each with their role — admin (shown in the UI as Organizer), mod, member or banned — plus a count per role. Call this before any membership change: BuddyBoss no-ops rather than errors when a write assumes a state that is not true, so banning a non-member or promoting an existing organizer succeeds while doing nothing. Organizers and banned members are INCLUDED by default here, unlike the underlying BuddyBoss route which hides both; that matters because a hidden banned member is indistinguishable from someone who was never in the group, and re-inviting them would undo a deliberate removal.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'group_id' ),
					'properties' => array(
						'group_id'       => array(
							'type'        => 'integer',
							'description' => 'The group. See list-groups.',
						),
						'roles'          => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'admin', 'mod', 'member', 'banned' ),
							),
							'description' => 'Restrict to these roles. `admin` is the Organizer role. Omit for all.',
						),
						'exclude_admins' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Hide organizers and moderators. Defaults to false here (BuddyBoss defaults it true) so the people who run the group are visible.',
						),
						'exclude_banned' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Hide banned members. Defaults to false here (BuddyBoss defaults it true) so a ban is distinguishable from never having joined.',
						),
						'status'         => array(
							'type'        => 'string',
							'enum'        => array( 'last_joined', 'first_joined', 'alphabetical', 'group_role' ),
							'default'     => 'alphabetical',
							'description' => 'Ordering. `group_role` groups organizers first.',
						),
						'per_page'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'Max rows per page.',
						),
						'page'           => array(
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
			$group_id = (int) ( $input['group_id'] ?? 0 );
			if ( $group_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'group_id is required. Use list-groups to find it.', 'devxpert-mcp' ),
					'devxpert_missing_group_id'
				);
			}

			$params = array(
				'per_page'       => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
				'page'           => max( 1, (int) ( $input['page'] ?? 1 ) ),
				'status'         => (string) ( $input['status'] ?? 'alphabetical' ),
				// array_key_exists, not the ?? idiom: an explicit `false` from the
				// caller must survive, and these two are the whole point of the
				// ability.
				'exclude_admins' => array_key_exists( 'exclude_admins', $input ) ? (bool) $input['exclude_admins'] : false,
				'exclude_banned' => array_key_exists( 'exclude_banned', $input ) ? (bool) $input['exclude_banned'] : false,
			);

			if ( ! empty( $input['roles'] ) ) {
				$params['roles'] = array_values( array_map( 'strval', (array) $input['roles'] ) );
			}

			$response = BuddyBoss_Guard::dispatch( 'GET', 'groups/' . $group_id . '/members', $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows    = array();
			$by_role = array(
				'admin'  => 0,
				'mod'    => 0,
				'member' => 0,
				'banned' => 0,
			);

			foreach ( (array) $envelope['data'] as $member ) {
				$member = (array) $member;
				$role   = $this->role_of( $member );

				if ( isset( $by_role[ $role ] ) ) {
					++$by_role[ $role ];
				}

				$rows[] = array(
					'user_id'     => isset( $member['id'] ) ? (int) $member['id'] : null,
					'name'        => $member['name'] ?? null,
					'user_login'  => $member['user_login'] ?? null,
					'role'        => $role,
					'is_banned'   => ! empty( $member['is_banned'] ),
					'is_admin'    => ! empty( $member['is_admin'] ),
					'is_mod'      => ! empty( $member['is_mod'] ),
					'date_joined' => $member['date_modified'] ?? null,
				);
			}

			return BuddyBoss_Guard::success(
				array(
					'group_id'        => $group_id,
					'members'         => $rows,
					'returned'        => count( $rows ),
					'total'           => BuddyBoss_Guard::total_from( $response ),
					'role_counts'     => $by_role,
					'page'            => $params['page'],
					'per_page'        => $params['per_page'],
					'included_admins' => ! $params['exclude_admins'],
					'included_banned' => ! $params['exclude_banned'],
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Collapse BuddyBoss's three booleans into the single role slug the write
	 * abilities accept.
	 *
	 * Order matters: a banned organizer is banned. BuddyBoss keeps `is_admin`
	 * set on a member it has banned, so testing admin first would report
	 * somebody as running a group they have been thrown out of.
	 *
	 * @param array<string, mixed> $member Raw member record.
	 * @return string
	 */
	private function role_of( array $member ): string {
		if ( ! empty( $member['is_banned'] ) ) {
			return 'banned';
		}

		if ( ! empty( $member['is_admin'] ) ) {
			return 'admin';
		}

		if ( ! empty( $member['is_mod'] ) ) {
			return 'mod';
		}

		return 'member';
	}
}
