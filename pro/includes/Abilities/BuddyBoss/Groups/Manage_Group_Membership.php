<?php
/**
 * Ability: buddyboss/manage-group-membership
 *
 * Add, remove, promote, demote, ban and unban group members.
 *
 * **A successful write here really did change something.** Every one of these
 * actions ends in `BP_Groups_Member::save()`, which runs an UPDATE and returns
 * false when `$wpdb->query()` reports zero affected rows. Promoting somebody
 * already in that role therefore FAILS rather than silently no-opping, and the
 * controller turns that into a 500. Worth knowing, because it means no
 * post-write verification is required here.
 *
 * A first version did verify by re-reading the membership afterwards, and it had
 * to be removed. Within one request BuddyBoss serves the second read from caches
 * the first one populated, and neither
 * `bp_groups_clear_group_members_caches()`, nor
 * `bp_groups_reset_cache_incrementor()`, nor a full `wp_cache_flush()` dislodged
 * it — measured against the database, a promotion that had genuinely written
 * `is_admin = 1` was still reported as unchanged. A false negative contradicting
 * a write that really landed is worse than no check at all.
 *
 * The PRE-write checks stay, because they turn an opaque 500 into a sentence
 * naming what is actually wrong.
 *
 * `remove` and `ban` differ in a way worth stating: removing lets the member
 * rejoin immediately, banning does not. An agent asked to "get rid of" somebody
 * has picked one of two quite different outcomes, and the wrong one either
 * undoes a deliberate exclusion or imposes a permanent one.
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

final class Manage_Group_Membership extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-group-membership',
			'slug_label'     => __( 'BuddyBoss Manage Group Membership', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-group-membership',
			'args'           => array(
				'label'               => __( 'Add, remove, promote, ban or unban a group member', 'devxpert-pro' ),
				'description'         => __( 'Changes one member\'s standing in a group. add joins them; remove takes them out but lets them rejoin; ban takes them out and stops them returning; unban reverses that; promote makes them an organizer (role=admin) or moderator (role=mod); demote returns them to plain member. Removing and banning are NOT the same outcome — pick deliberately. This checks the member\'s current standing before writing, so an action that cannot apply is refused with a clear reason rather than an opaque 500 from BuddyBoss.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action', 'group_id', 'user_id' ),
					'properties' => array(
						'action'   => array(
							'type'        => 'string',
							'enum'        => array( 'add', 'remove', 'promote', 'demote', 'ban', 'unban' ),
							'description' => 'What to do to this member.',
						),
						'group_id' => array(
							'type'        => 'integer',
							'description' => 'The group. See list-groups.',
						),
						'user_id'  => array(
							'type'        => 'integer',
							'description' => 'The member. See list-members.',
						),
						'role'     => array(
							'type'        => 'string',
							'enum'        => array( 'member', 'mod', 'admin' ),
							'description' => 'For promote: admin is the Organizer role, mod is Moderator. Defaults to admin.',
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
			$action   = (string) ( $input['action'] ?? '' );
			$group_id = (int) ( $input['group_id'] ?? 0 );
			$user_id  = (int) ( $input['user_id'] ?? 0 );

			if ( ! in_array( $action, array( 'add', 'remove', 'promote', 'demote', 'ban', 'unban' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be one of add, remove, promote, demote, ban or unban.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			if ( $group_id <= 0 || $user_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'group_id and user_id are both required.', 'devxpert-pro' ),
					'devxpert_missing_parameters'
				);
			}

			$before = $this->membership_of( $group_id, $user_id );

			$precondition = $this->check_precondition( $action, $before, $group_id, $user_id, $input );
			if ( null !== $precondition ) {
				return $precondition;
			}

			if ( 'add' === $action ) {
				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch(
						'POST',
						'groups/' . $group_id . '/members',
						array( 'user_id' => $user_id )
					)
				);
			} elseif ( 'remove' === $action ) {
				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'DELETE', 'groups/' . $group_id . '/members/' . $user_id )
				);
			} else {
				$params = array( 'action' => $action );

				if ( 'promote' === $action ) {
					$params['role'] = (string) ( $input['role'] ?? 'admin' );
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch(
						'PUT',
						'groups/' . $group_id . '/members/' . $user_id,
						$params
					)
				);
			}

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			return BuddyBoss_Guard::success(
				array(
					'action'   => $action,
					'group_id' => $group_id,
					'user_id'  => $user_id,
					'before'   => $before,
					// Not re-read. BuddyBoss's write path fails on a no-op, so
					// reaching here IS the confirmation; re-reading within the
					// same request returns cached pre-write state and would
					// contradict a change that actually landed.
					'changed'  => true,
					'role'     => 'promote' === $action
						? (string) ( $input['role'] ?? 'admin' )
						: null,
					'note'     => $this->outcome_note( $action ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Refuse the combinations BuddyBoss would accept and then ignore.
	 *
	 * @param string               $action   Requested action.
	 * @param array<string, mixed> $before   Current membership.
	 * @param int                  $group_id Group id.
	 * @param int                  $user_id  Member id.
	 * @return array<string, mixed>|null
	 */
	private function check_precondition( string $action, array $before, int $group_id, int $user_id, array $input ): ?array {
		$is_member = ! empty( $before['is_member'] );

		// Promoting somebody to the role they already hold updates zero rows, so
		// BP_Groups_Member::save() returns false and the controller answers with
		// a bare "Could not promote member." Catching it here says what actually
		// happened instead.
		if ( 'promote' === $action ) {
			$wanted = (string) ( $input['role'] ?? 'admin' );

			if ( $is_member && ( $before['role'] ?? '' ) === $wanted ) {
				return BuddyBoss_Guard::failure(
					sprintf(
						/* translators: 1: user id, 2: group id, 3: role slug */
						__( 'User %1$d is already %3$s in group %2$d, so there is nothing to promote. Nothing was changed.', 'devxpert-pro' ),
						$user_id,
						$group_id,
						$wanted
					),
					'devxpert_already_in_role'
				);
			}
		}

		// Same for demoting somebody who is already a plain member.
		if ( 'demote' === $action && $is_member && 'member' === ( $before['role'] ?? '' ) ) {
			return BuddyBoss_Guard::failure(
				sprintf(
					/* translators: 1: user id, 2: group id */
					__( 'User %1$d is already a plain member of group %2$d, so there is nothing to demote.', 'devxpert-pro' ),
					$user_id,
					$group_id
				),
				'devxpert_already_in_role'
			);
		}

		if ( 'ban' === $action && 'banned' === ( $before['role'] ?? '' ) ) {
			return BuddyBoss_Guard::failure(
				sprintf(
					/* translators: 1: user id, 2: group id */
					__( 'User %1$d is already banned from group %2$d.', 'devxpert-pro' ),
					$user_id,
					$group_id
				),
				'devxpert_already_banned'
			);
		}

		if ( 'add' === $action && $is_member ) {
			return BuddyBoss_Guard::failure(
				sprintf(
					/* translators: 1: user id, 2: group id, 3: current role */
					__( 'User %1$d is already in group %2$d as %3$s. Nothing was changed.', 'devxpert-pro' ),
					$user_id,
					$group_id,
					(string) ( $before['role'] ?? 'member' )
				),
				'devxpert_already_member'
			);
		}

		if ( in_array( $action, array( 'remove', 'promote', 'demote', 'ban' ), true ) && ! $is_member ) {
			return BuddyBoss_Guard::failure(
				sprintf(
					/* translators: 1: the action, 2: user id, 3: group id */
					__( 'Cannot %1$s user %2$d in group %3$d because they are not a member of it. Use list-group-members to check the current roster first.', 'devxpert-pro' ),
					$action,
					$user_id,
					$group_id
				),
				'devxpert_not_a_member'
			);
		}

		if ( 'unban' === $action && 'banned' !== ( $before['role'] ?? '' ) ) {
			return BuddyBoss_Guard::failure(
				sprintf(
					/* translators: 1: user id, 2: group id */
					__( 'User %1$d is not banned from group %2$d, so there is nothing to unban.', 'devxpert-pro' ),
					$user_id,
					$group_id
				),
				'devxpert_not_banned'
			);
		}

		return null;
	}

	/**
	 * Plain-language statement of what the action did.
	 *
	 * Remove and ban are the pair most often confused, so each says what it
	 * means for the member's ability to come back.
	 *
	 * @param string $action The action performed.
	 * @return string|null
	 */
	private function outcome_note( string $action ): ?string {
		switch ( $action ) {
			case 'remove':
				return __( 'Removed from the group. They can rejoin — use ban instead if they should not be able to.', 'devxpert-pro' );
			case 'ban':
				return __( 'Banned. They are out of the group and cannot rejoin until unbanned.', 'devxpert-pro' );
			case 'unban':
				return __( 'Unbanned. This does not re-add them to the group; they must join again.', 'devxpert-pro' );
			default:
				return null;
		}
	}

	/**
	 * Current standing of one member in one group.
	 *
	 * Both exclusions are switched off — the defaults hide organizers and banned
	 * members, which are exactly the two states this ability most needs to see.
	 *
	 * @param int $group_id Group id.
	 * @param int $user_id  Member id.
	 * @return array<string, mixed>
	 */
	private function membership_of( int $group_id, int $user_id ): array {
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'GET',
				'groups/' . $group_id . '/members',
				array(
					'per_page'       => 100,
					'exclude_admins' => false,
					'exclude_banned' => false,
					'status'         => 'alphabetical',
				)
			)
		);

		if ( empty( $envelope['success'] ) ) {
			return array( 'is_member' => false );
		}

		foreach ( (array) $envelope['data'] as $member ) {
			$member = (array) $member;

			if ( (int) ( $member['id'] ?? 0 ) !== $user_id ) {
				continue;
			}

			$role = 'member';
			if ( ! empty( $member['is_banned'] ) ) {
				$role = 'banned';
			} elseif ( ! empty( $member['is_admin'] ) ) {
				$role = 'admin';
			} elseif ( ! empty( $member['is_mod'] ) ) {
				$role = 'mod';
			}

			return array(
				'is_member' => true,
				'role'      => $role,
			);
		}

		return array( 'is_member' => false );
	}
}
