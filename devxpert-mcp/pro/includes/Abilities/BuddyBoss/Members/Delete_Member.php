<?php
/**
 * Ability: buddyboss/delete-member. Destructive tier, highest risk in the suite.
 *
 * This deletes a WordPress USER, not merely a community profile. The account,
 * its login, its profile data, its group memberships, its activity, its messages
 * and its uploads all go. There is no undo and no trash.
 *
 * Three protections, each answering a different way this goes wrong:
 *
 *   - `confirm_user_login` matches against `user_login`, deliberately NOT the
 *     display name. Display names collide freely in a community — two people
 *     called "Alex Smith" is unremarkable — so confirming against one would let
 *     a caller confirm the person they meant while deleting the person they
 *     addressed. Logins are unique by construction.
 *
 *   - `confirm_content_deletion` must match a live count of what the member has
 *     produced. A "test account" holding eighty activity items and a group
 *     leadership is not a test account, and that only becomes visible if
 *     somebody counts.
 *
 *   - Deleting the current user is refused outright. Every ability in this suite
 *     runs as the administrator operating it, so without this an agent could
 *     delete its own operator mid-session — destroying the account, the session,
 *     and any chance of undoing it.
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

final class Delete_Member extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-member',
			'slug_label'     => __( 'BuddyBoss Delete Member', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/delete-member',
			'args'           => array(
				'label'               => __( 'Permanently delete a member and their account', 'devxpert-mcp' ),
				'description'         => __( 'DESTRUCTIVE AND PERMANENT. Deletes a WordPress user account along with their profile, memberships, activity, messages and uploads. There is no trash and no undo. Requires TWO confirmations checked against the live record: confirm_user_login must equal their user_login exactly — NOT their display name, because display names are not unique and confirming against one could delete the wrong person — and confirm_content_deletion must equal the count of items they have produced, which this reports if you get it wrong. Deleting the account you are signed in as is refused. Consider suspending or removing them from groups instead; deletion is rarely reversible in any sense that matters.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user_id', 'confirm_user_login', 'confirm_content_deletion' ),
					'properties' => array(
						'user_id'                  => array(
							'type'        => 'integer',
							'description' => 'The member to delete.',
						),
						'confirm_user_login'       => array(
							'type'        => 'string',
							'description' => 'Must exactly match the member\'s user_login. get-member reports it.',
						),
						'confirm_content_deletion' => array(
							'type'        => 'integer',
							'description' => 'Must match the live count of their activity items and group memberships. Get it wrong once and the refusal tells you the real number.',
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
						'sub_group' => 'members-destructive',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'members' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$user_id = (int) ( $input['user_id'] ?? 0 );

			if ( $user_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'user_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_user_id'
				);
			}

			// First and unconditional. Every ability here runs as the operator,
			// so this is the one deletion that could end the session that issued
			// it — and no confirmation string should be able to authorize that.
			if ( get_current_user_id() === $user_id ) {
				return BuddyBoss_Guard::failure(
					__( 'Refusing to delete the account this request is running as. Deleting your own administrator account would destroy the session performing the deletion and cannot be undone. If this is genuinely intended, do it from wp-admin while signed in as a different administrator.', 'devxpert-mcp' ),
					'devxpert_cannot_delete_self'
				);
			}

			$user = get_userdata( $user_id );

			if ( ! $user ) {
				return BuddyBoss_Guard::not_found_envelope( 'member', $user_id );
			}

			$login   = (string) $user->user_login;
			$content = $this->content_count( $user_id );

			$mismatch = BuddyBoss_Guard::confirm_match(
				(string) ( $input['confirm_user_login'] ?? '' ),
				$login,
				'confirm_user_login'
			);

			if ( null !== $mismatch ) {
				$mismatch['data'] = array(
					'user_id'           => $user_id,
					'actual_user_login' => $login,
					'display_name'      => $user->display_name,
					'content_count'     => $content['total'],
					'content_breakdown' => $content['breakdown'],
					'note'              => __( 'Confirm against user_login, not the display name — display names are not unique.', 'devxpert-mcp' ),
				);

				return $mismatch;
			}

			$submitted = array_key_exists( 'confirm_content_deletion', $input )
				? (int) $input['confirm_content_deletion']
				: -1;

			if ( $submitted !== $content['total'] ) {
				$submitted_text = -1 === $submitted
					? __( 'not provided', 'devxpert-mcp' )
					: (string) $submitted;

				return BuddyBoss_Guard::failure(
					sprintf(
						/* translators: 1: what was submitted, 2: real count, 3: user login, 4: breakdown */
						__( 'confirm_content_deletion was %1$s, but "%3$s" has %2$d item(s) that would be destroyed (%4$s). Nothing was changed.', 'devxpert-mcp' ),
						$submitted_text,
						$content['total'],
						$login,
						$this->describe( $content['breakdown'] )
					),
					'delete_guardrail_mismatch'
				);
			}

			$result = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'DELETE', 'members/' . $user_id )
			);

			if ( empty( $result['success'] ) ) {
				return $result;
			}

			return BuddyBoss_Guard::success(
				array(
					'deleted'           => true,
					'user_id'           => $user_id,
					'user_login'        => $login,
					'content_destroyed' => $content['total'],
					'breakdown'         => $content['breakdown'],
					'note'              => __( 'The account and its content are gone. This cannot be undone.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Count what this member has produced.
	 *
	 * Deliberately a small, cheap census rather than an exhaustive one: the
	 * number exists to make the caller look before deleting, and a figure that
	 * takes several seconds to compute would push callers toward skipping the
	 * gate. Activity and group memberships are the two that best predict
	 * "this is a real person's account".
	 *
	 * @param int $user_id Member id.
	 * @return array{total: int, breakdown: array<string, int>}
	 */
	private function content_count( int $user_id ): array {
		$breakdown = array();

		if ( BuddyBoss_Guard::component_active( 'activity' ) && function_exists( 'bp_activity_get' ) ) {
			$activity = \bp_activity_get(
				array(
					'per_page'    => 1,
					'count_total' => true,
					'filter'      => array( 'user_id' => $user_id ),
					'show_hidden' => true,
				)
			);

			$breakdown['activity_items'] = isset( $activity['total'] ) ? (int) $activity['total'] : 0;
		}

		if ( BuddyBoss_Guard::component_active( 'groups' ) && function_exists( 'bp_get_user_groups' ) ) {
			// Both filters relaxed to null. `bp_get_user_groups()` defaults to
			// confirmed AND non-banned, so a member who is banned from a group —
			// or has a pending request — would be counted as belonging to nothing.
			// Undercounting here weakens the gate precisely where the member has
			// the most history.
			$breakdown['group_memberships'] = count(
				(array) \bp_get_user_groups(
					$user_id,
					array(
						'is_confirmed' => null,
						'is_banned'    => null,
					)
				)
			);
		}

		$breakdown['posts'] = (int) count_user_posts( $user_id );

		return array(
			'total'     => array_sum( $breakdown ),
			'breakdown' => $breakdown,
		);
	}

	/**
	 * Render the breakdown for a refusal message.
	 *
	 * @param array<string, int> $breakdown Counts by kind.
	 * @return string
	 */
	private function describe( array $breakdown ): string {
		$parts = array();

		foreach ( $breakdown as $kind => $count ) {
			$parts[] = sprintf( '%s: %d', str_replace( '_', ' ', $kind ), $count );
		}

		return implode( ', ', $parts );
	}
}
