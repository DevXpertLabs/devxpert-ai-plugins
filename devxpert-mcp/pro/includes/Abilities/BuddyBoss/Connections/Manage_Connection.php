<?php
/**
 * Ability: buddyboss/manage-connection
 *
 * Friend connections and following, in one ability.
 *
 * Merged because they are the same question — "who is linked to whom" — answered
 * by two BuddyBoss components that a site may enable independently. Friendship
 * is mutual and requires acceptance; following is one-way and immediate. Keeping
 * them apart would force a caller to know which model a given site uses before
 * choosing a tool, when what they actually want is to connect two people.
 *
 * **`is_confirmed` defaults to 0 upstream, which means PENDING.** So the bare
 * route, asked for somebody's connections, returns the requests they have not
 * answered rather than the friends they have — a list that looks like an answer
 * and is very nearly the opposite of one. Here `state` defaults to `confirmed`,
 * and every listing says which state it read.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Connections
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Connections;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Connection extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-connection',
			'slug_label'     => __( 'BuddyBoss Manage Connection', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-connection',
			'args'           => array(
				'label'               => __( 'List, request, accept or remove member connections', 'devxpert-mcp' ),
				'description'         => __( 'Handles both kinds of link between members: friendships, which are mutual and need accepting, and following, which is one-way and immediate. action=list shows CONFIRMED friendships by default — note that BuddyBoss\'s own default is the opposite, returning only pending requests, which reads as an answer while being very nearly its inverse; pass state=pending for those. action=request sends a friend request, accept and reject answer one, remove ends an existing friendship, and follow/unfollow work on the separate Follow feature. A site may have either component enabled without the other, and each action reports which it used.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'        => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'request', 'accept', 'reject', 'remove', 'follow', 'unfollow' ),
							'description' => 'What to do.',
						),
						'user_id'       => array(
							'type'        => 'integer',
							'description' => 'The member whose connections these are, or who initiates the action.',
						),
						'target_id'     => array(
							'type'        => 'integer',
							'description' => 'The other member. Required for request, remove, follow and unfollow.',
						),
						'friendship_id' => array(
							'type'        => 'integer',
							'description' => 'Required for accept and reject. See action=list with state=pending.',
						),
						'state'         => array(
							'type'        => 'string',
							'enum'        => array( 'confirmed', 'pending' ),
							'default'     => 'confirmed',
							'description' => 'list only. Defaults to confirmed friendships; BuddyBoss itself defaults to pending.',
						),
						'per_page'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'list only.',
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
						'sub_group' => 'connections',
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
			$action = (string) ( $input['action'] ?? '' );

			if ( in_array( $action, array( 'follow', 'unfollow' ), true ) ) {
				return $this->follow( $action, $input );
			}

			// Everything else is friendship, which needs that component.
			if ( ! BuddyBoss_Guard::component_active( 'friends' ) ) {
				return BuddyBoss_Guard::component_inactive_envelope( 'friends' );
			}

			switch ( $action ) {
				case 'list':
					return $this->list_connections( $input );
				case 'request':
					return $this->request( $input );
				case 'accept':
				case 'reject':
					return $this->respond( $action, $input );
				case 'remove':
					return $this->remove( $input );
			}

			return BuddyBoss_Guard::failure(
				__( 'action must be list, request, accept, reject, remove, follow or unfollow.', 'devxpert-mcp' ),
				'devxpert_invalid_action'
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * List friendships in a chosen state.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function list_connections( array $input ): array {
		$user_id = (int) ( $input['user_id'] ?? 0 );

		if ( $user_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'list needs user_id — whose connections to read. Without it BuddyBoss would answer for the account running this request.', 'devxpert-mcp' ),
				'devxpert_missing_user_id'
			);
		}

		$state = (string) ( $input['state'] ?? 'confirmed' );

		$response = BuddyBoss_Guard::dispatch(
			'GET',
			'friends',
			array(
				'user_id'      => $user_id,
				'is_confirmed' => 'confirmed' === $state ? 1 : 0,
				'per_page'     => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
			)
		);

		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $friendship ) {
			$friendship = (array) $friendship;

			$initiator = isset( $friendship['initiator_id'] ) ? (int) $friendship['initiator_id'] : 0;
			$friend    = isset( $friendship['friend_id'] ) ? (int) $friendship['friend_id'] : 0;

			$rows[] = array(
				'friendship_id' => isset( $friendship['id'] ) ? (int) $friendship['id'] : null,
				'initiator_id'  => $initiator,
				'friend_id'     => $friend,
				// Stated explicitly: for a pending request, which side must act
				// is the whole point, and it is not obvious from two bare ids.
				'other_user_id' => $initiator === $user_id ? $friend : $initiator,
				'direction'     => $initiator === $user_id ? 'outgoing' : 'incoming',
				'is_confirmed'  => ! empty( $friendship['is_confirmed'] ),
			);
		}

		return BuddyBoss_Guard::success(
			array(
				'action'      => 'list',
				'user_id'     => $user_id,
				'state'       => $state,
				'connections' => $rows,
				'returned'    => count( $rows ),
				'total'       => BuddyBoss_Guard::total_from( $response ),
				'note'        => 'pending' === $state
					? __( 'These are unanswered requests. `direction` says whether this member sent it (outgoing) or received it (incoming) — only incoming ones can be accepted by them.', 'devxpert-mcp' )
					: null,
			)
		);
	}

	/**
	 * Send a friend request.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function request( array $input ): array {
		$initiator = (int) ( $input['user_id'] ?? 0 );
		$target    = (int) ( $input['target_id'] ?? 0 );

		if ( $initiator <= 0 || $target <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'request needs user_id (who is asking) and target_id (who is being asked).', 'devxpert-mcp' ),
				'devxpert_missing_parameters'
			);
		}

		if ( $initiator === $target ) {
			return BuddyBoss_Guard::failure(
				__( 'A member cannot befriend themselves.', 'devxpert-mcp' ),
				'devxpert_invalid_target'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'POST',
				'friends',
				array(
					'initiator_id' => $initiator,
					'friend_id'    => $target,
				)
			)
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'       => 'request',
				'initiator_id' => $initiator,
				'friend_id'    => $target,
				'note'         => __( 'A request was sent. It is pending until the other member accepts — it is not a connection yet.', 'devxpert-mcp' ),
			)
		);
	}

	/**
	 * Accept or reject a pending request.
	 *
	 * @param string               $action accept|reject.
	 * @param array<string, mixed> $input  Ability input.
	 * @return array<string, mixed>
	 */
	private function respond( string $action, array $input ): array {
		$friendship_id = (int) ( $input['friendship_id'] ?? 0 );

		if ( $friendship_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'friendship_id is required. Use action=list with state=pending to find it.', 'devxpert-mcp' ),
				'devxpert_missing_friendship_id'
			);
		}

		// PUT accepts; DELETE rejects. BuddyBoss models rejection as removing the
		// pending row rather than as a distinct verb, which is also why rejecting
		// and un-friending hit the same route.
		$envelope = BuddyBoss_Guard::to_envelope(
			'accept' === $action
				? BuddyBoss_Guard::dispatch( 'PUT', 'friends/' . $friendship_id )
				: BuddyBoss_Guard::dispatch( 'DELETE', 'friends/' . $friendship_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'        => $action,
				'friendship_id' => $friendship_id,
				'note'          => 'accept' === $action
					? __( 'The request was accepted and the two members are now connected.', 'devxpert-mcp' )
					: __( 'The request was rejected and removed. Either member can request again.', 'devxpert-mcp' ),
			)
		);
	}

	/**
	 * End an existing friendship.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function remove( array $input ): array {
		$friendship_id = (int) ( $input['friendship_id'] ?? 0 );

		if ( $friendship_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'remove needs friendship_id. Use action=list to find it.', 'devxpert-mcp' ),
				'devxpert_missing_friendship_id'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'DELETE', 'friends/' . $friendship_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'        => 'remove',
				'friendship_id' => $friendship_id,
				'note'          => __( 'The connection was ended. Both members can request again — this is not a block; use manage-block for that.', 'devxpert-mcp' ),
			)
		);
	}

	/**
	 * Follow or unfollow, which is a different component from friendship.
	 *
	 * @param string               $action follow|unfollow.
	 * @param array<string, mixed> $input  Ability input.
	 * @return array<string, mixed>
	 */
	private function follow( string $action, array $input ): array {
		$target = (int) ( $input['target_id'] ?? 0 );

		if ( $target <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'follow and unfollow need target_id.', 'devxpert-mcp' ),
				'devxpert_missing_target_id'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'POST',
				'members/action/' . $target,
				array( 'action' => $action )
			)
		);

		if ( empty( $envelope['success'] ) ) {
			// The Follow feature is separate from Connections and can be off on
			// its own, which produces a confusing route-level error otherwise.
			$envelope['message'] = sprintf(
				/* translators: %s: the underlying message */
				__( '%s Following is a separate BuddyBoss feature from member connections and may be switched off on this site even when connections are enabled.', 'devxpert-mcp' ),
				(string) ( $envelope['message'] ?? '' )
			);

			return $envelope;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'    => $action,
				'target_id' => $target,
				'note'      => __( 'Following is one-way and needs no acceptance, unlike a friend request.', 'devxpert-mcp' ),
			)
		);
	}
}
