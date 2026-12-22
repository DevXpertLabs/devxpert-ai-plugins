<?php
/**
 * Ability: buddyboss/get-group
 *
 * One group in full, with the parts a decision about it actually turns on.
 *
 * The group record alone answers less than it appears to. Whether a group can be
 * deleted safely, who can act on it, and what a change would disturb all depend
 * on things stored elsewhere: its role composition, its child groups, and
 * whether it carries a forum. Each is folded in here — optionally, since not
 * every caller wants them — so a destructive decision can be made from one read
 * rather than four.
 *
 * This is also what the delete guardrail calls to build its refusal message: the
 * member count quoted back to a caller that got `confirm_member_removal` wrong
 * comes from here.
 *
 * **`member_count` excludes banned members.** That is BuddyBoss's own
 * `members_count`, and it disagrees on purpose with the `total` reported by
 * `list-group-members`, which counts everyone. A group holding four active
 * members and one banned one reports 4 here and 5 there. Anything comparing the
 * two — a confirmation gate above all — has to pick one deliberately, because
 * "the number of people this affects" and "the number of people in the group"
 * are genuinely different questions here.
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

final class Get_Group extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-group',
			'slug_label'     => __( 'BuddyBoss Get Group', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-group',
			'args'           => array(
				'label'               => __( 'Get one group with its organizers and children', 'devxpert-mcp' ),
				'description'         => __( 'Returns a single group: its name, description, privacy status, type, forum, creation date and member count. Note that member_count follows BuddyBoss and excludes banned members, so it can read lower than the total from list-group-members, which counts them. By default it also folds in the group\'s organizers and moderators, and any child groups, because those are what a decision about the group usually depends on and fetching them separately is three more calls. Child groups matter before deleting: BuddyBoss does not delete children with the parent, it re-parents them, so a group that looks small can be holding a hierarchy together.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'group_id' ),
					'properties' => array(
						'group_id'         => array(
							'type'        => 'integer',
							'description' => 'The group. See list-groups.',
						),
						'include_leaders'  => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Fold in the organizers and moderators.',
						),
						'include_children' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Fold in the direct child groups.',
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

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'groups/' . $group_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			// A single-item route still answers with a one-element collection.
			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$data = array(
				'group' => array(
					'id'           => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'name'         => $raw['name'] ?? null,
					'slug'         => $raw['slug'] ?? null,
					'description'  => $raw['description']['raw'] ?? null,
					'status'       => $raw['status'] ?? null,
					'parent_id'    => isset( $raw['parent_id'] ) ? (int) $raw['parent_id'] : 0,
					'creator_id'   => isset( $raw['creator_id'] ) ? (int) $raw['creator_id'] : null,
					'date_created' => $raw['date_created'] ?? null,
					'member_count' => isset( $raw['members_count'] ) ? (int) $raw['members_count'] : null,
					'types'        => array_values( (array) ( $raw['types'] ?? array() ) ),
					'enable_forum' => ! empty( $raw['enable_forum'] ),
					'link'         => $raw['link'] ?? null,
				),
			);

			if ( ! array_key_exists( 'include_leaders', $input ) || ! empty( $input['include_leaders'] ) ) {
				$data['leaders'] = $this->leaders( $group_id );
			}

			if ( ! array_key_exists( 'include_children', $input ) || ! empty( $input['include_children'] ) ) {
				$data['children'] = $this->children( $group_id );
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * The group's organizers and moderators.
	 *
	 * `exclude_admins` is explicitly false — the underlying route defaults it
	 * true, which would make a request for the leaders return everyone except
	 * them.
	 *
	 * @param int $group_id Group id.
	 * @return array<string, mixed>
	 */
	private function leaders( int $group_id ): array {
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'GET',
				'groups/' . $group_id . '/members',
				array(
					'roles'          => array( 'admin', 'mod' ),
					'exclude_admins' => false,
					'exclude_banned' => true,
					'per_page'       => 50,
				)
			)
		);

		if ( empty( $envelope['success'] ) ) {
			return array(
				'available' => false,
				'reason'    => $envelope['message'] ?? null,
			);
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $member ) {
			$member = (array) $member;
			$rows[] = array(
				'user_id'    => isset( $member['id'] ) ? (int) $member['id'] : null,
				'name'       => $member['name'] ?? null,
				'user_login' => $member['user_login'] ?? null,
				'role'       => ! empty( $member['is_admin'] ) ? 'admin' : 'mod',
			);
		}

		return array(
			'available' => true,
			'members'   => $rows,
			'count'     => count( $rows ),
		);
	}

	/**
	 * Direct child groups.
	 *
	 * `show_hidden` is true for the same reason it is on `list-groups`: a hidden
	 * child is still a child, and omitting it would understate what a change to
	 * the parent affects.
	 *
	 * Verified against `BP_Groups_Group::delete()`: it clears groupmeta,
	 * members, avatars and the group row, and touches child groups nowhere. No
	 * `groups_delete_group` or `bp_groups_delete_group` listener re-parents them
	 * either. Children are therefore ORPHANED by a parent deletion — left with a
	 * `parent_id` pointing at a row that no longer exists — which is why this
	 * count is worth surfacing before anyone deletes anything.
	 *
	 * @param int $group_id Group id.
	 * @return array<string, mixed>
	 */
	private function children( int $group_id ): array {
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'GET',
				'groups',
				array(
					'parent_id'   => array( $group_id ),
					'show_hidden' => true,
					'per_page'    => 100,
					'type'        => 'alphabetical',
				)
			)
		);

		if ( empty( $envelope['success'] ) ) {
			return array(
				'available' => false,
				'reason'    => $envelope['message'] ?? null,
			);
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $child ) {
			$child  = (array) $child;
			$rows[] = array(
				'id'     => isset( $child['id'] ) ? (int) $child['id'] : null,
				'name'   => $child['name'] ?? null,
				'status' => $child['status'] ?? null,
			);
		}

		return array(
			'available' => true,
			'groups'    => $rows,
			'count'     => count( $rows ),
			'note'      => empty( $rows )
				? null
				: __( 'Deleting this group will ORPHAN these child groups. BuddyBoss neither deletes them with the parent nor re-parents them — they are left with a parent_id pointing at a group that no longer exists. Move or delete them first.', 'devxpert-mcp' ),
		);
	}
}
