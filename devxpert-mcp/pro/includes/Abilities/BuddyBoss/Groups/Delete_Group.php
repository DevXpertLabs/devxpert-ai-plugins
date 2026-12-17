<?php
/**
 * Ability: buddyboss/delete-group. Destructive tier.
 *
 * Deleting a group destroys far more than the group row, and the D20 second gate
 * exists because the blast radius is not visible from the group's name. Going
 * with it: every membership, the group's entire activity stream, its albums,
 * media and documents, its forum, and its group message threads.
 *
 * Two gates, deliberately named differently so that satisfying one does not read
 * as satisfying both:
 *
 *   - `confirm_name` must match the group's current name, resolved server-side
 *     from the live record rather than from anything the caller supplied.
 *   - `confirm_member_removal` must match the live member count. A caller that
 *     believes it is deleting an empty test group and finds it holds forty
 *     people learns that here, before the deletion rather than after.
 *
 * **Child groups are the trap.** BuddyBoss neither deletes children with the
 * parent nor re-parents them — verified against `BP_Groups_Group::delete()`,
 * which touches child groups nowhere, and against every `groups_delete_group`
 * listener, none of which re-parent either. Children are left with a `parent_id`
 * pointing at a row that no longer exists. Deleting a group that has any is
 * refused outright rather than gated, because no confirmation string conveys
 * "and it will quietly corrupt the hierarchy".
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

final class Delete_Group extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-group',
			'slug_label'     => __( 'BuddyBoss Delete Group', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/delete-group',
			'args'           => array(
				'label'               => __( 'Permanently delete a group and everything in it', 'devxpert-pro' ),
				'description'         => __( 'DESTRUCTIVE AND PERMANENT. Deletes a group along with every membership, its whole activity stream, its albums, media and documents, its forum and its group message threads. Requires TWO confirmations that are checked against the live record: confirm_name must equal the group name exactly, and confirm_member_removal must equal the current member count. Call get-group first for both. Groups that have child groups are refused outright — BuddyBoss does not delete or re-parent children, it leaves them pointing at a group that no longer exists, so move or delete them first. To hide a group without destroying it, use manage-group with status=hidden.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'group_id', 'confirm_name', 'confirm_member_removal' ),
					'properties' => array(
						'group_id'               => array(
							'type'        => 'integer',
							'description' => 'The group to delete.',
						),
						'confirm_name'           => array(
							'type'        => 'string',
							'description' => 'Must exactly match the group\'s current name.',
						),
						'confirm_member_removal' => array(
							'type'        => 'integer',
							'description' => 'Must exactly match the group\'s current member count, which get-group reports. Note this count excludes banned members.',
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
						'sub_group' => 'groups-destructive',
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
					__( 'group_id is required.', 'devxpert-pro' ),
					'devxpert_missing_group_id'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'groups/' . $group_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$name         = (string) ( $raw['name'] ?? '' );
			$member_count = isset( $raw['members_count'] ) ? (int) $raw['members_count'] : 0;

			// Refuse before either gate is evaluated: a caller should not be
			// invited to confirm something that will be rejected anyway, and the
			// orphaning is not a risk a confirmation string can express.
			$children = $this->child_ids( $group_id );

			if ( ! empty( $children ) ) {
				return BuddyBoss_Guard::failure(
					sprintf(
						/* translators: 1: group name, 2: comma-separated child group ids */
						__( '"%1$s" has child groups (%2$s). Deleting it would leave them pointing at a group that no longer exists — BuddyBoss neither deletes nor re-parents children. Move them with manage-group (parent_id) or delete them first.', 'devxpert-pro' ),
						$name,
						implode( ', ', $children )
					),
					'devxpert_group_has_children'
				);
			}

			$mismatch = BuddyBoss_Guard::confirm_match(
				(string) ( $input['confirm_name'] ?? '' ),
				$name,
				'confirm_name'
			);

			if ( null !== $mismatch ) {
				$mismatch['data'] = $this->blast_radius( $group_id, $name, $member_count );
				return $mismatch;
			}

			// Strict comparison on the integer gate, so that a caller sending
			// nothing — which would cast to 0 — cannot satisfy it on an empty
			// group by accident.
			$submitted_count = array_key_exists( 'confirm_member_removal', $input )
				? (int) $input['confirm_member_removal']
				: -1;

			if ( $submitted_count !== $member_count ) {
				return BuddyBoss_Guard::failure(
					sprintf(
						/* translators: 1: submitted count, 2: actual count, 3: group name */
						__( 'confirm_member_removal was %1$d but "%3$s" currently has %2$d member(s). Nothing was changed. Re-read the count with get-group — if it moved, someone joined or left since you looked.', 'devxpert-pro' ),
						$submitted_count,
						$member_count,
						$name
					),
					'delete_guardrail_mismatch'
				);
			}

			$result = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'DELETE', 'groups/' . $group_id )
			);

			if ( empty( $result['success'] ) ) {
				return $result;
			}

			return BuddyBoss_Guard::success(
				array(
					'deleted'         => true,
					'group_id'        => $group_id,
					'name'            => $name,
					'members_removed' => $member_count,
					'note'            => __( 'The group, its memberships, activity, media and forum are gone. This cannot be undone.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Direct child group ids, hidden ones included.
	 *
	 * @param int $group_id Parent group.
	 * @return array<int, int>
	 */
	private function child_ids( int $group_id ): array {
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
			return array();
		}

		$ids = array();
		foreach ( (array) $envelope['data'] as $child ) {
			$child = (array) $child;
			if ( ! empty( $child['id'] ) ) {
				$ids[] = (int) $child['id'];
			}
		}

		return $ids;
	}

	/**
	 * What a mismatched confirmation should tell the caller.
	 *
	 * @param int    $group_id     Group id.
	 * @param string $name         Live name.
	 * @param int    $member_count Live member count.
	 * @return array<string, mixed>
	 */
	private function blast_radius( int $group_id, string $name, int $member_count ): array {
		return array(
			'group_id'     => $group_id,
			'actual_name'  => $name,
			'member_count' => $member_count,
			'note'         => __( 'Deleting this group also destroys its activity stream, media, documents, forum and group messages.', 'devxpert-pro' ),
		);
	}
}
