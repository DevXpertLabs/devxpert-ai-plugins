<?php
/**
 * Ability: buddyboss/manage-group-invites
 *
 * List, send, accept, reject and withdraw group invitations.
 *
 * `invite_sent` is the parameter that makes listing honest. BuddyBoss defaults
 * it to `sent`, which hides DRAFT invitations — records that exist, name a
 * recipient, and have never been delivered. Asked "who has been invited to this
 * group", the bare route answers with the delivered ones only, and a draft
 * invitation is indistinguishable from no invitation at all. The default here is
 * `all`, and each row says which it is.
 *
 * Accepting an invitation on a member's behalf is possible and is not the same
 * as adding them to the group: it consumes their invitation and joins them,
 * which is a decision they were supposed to make. `manage-group-membership` with
 * `add` is the honest way to put somebody in a group; accept is for completing a
 * flow they already agreed to.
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

final class Manage_Group_Invites extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-group-invites',
			'slug_label'     => __( 'BuddyBoss Manage Group Invites', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-group-invites',
			'args'           => array(
				'label'               => __( 'List, send, accept or withdraw group invitations', 'devxpert-mcp' ),
				'description'         => __( 'Manages invitations to a group. action=list shows who has been invited — including DRAFT invitations that were created but never delivered, which BuddyBoss hides by default and which otherwise look identical to nobody having been invited. action=send invites a member; action=accept and action=reject answer an invitation on the invitee\'s behalf; action=withdraw cancels one that was sent. Note that accepting joins the member to the group by consuming a decision that was theirs to make — use manage-group-membership with add if you simply want somebody in the group.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'      => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'send', 'accept', 'reject', 'withdraw' ),
							'description' => 'What to do.',
						),
						'group_id'    => array(
							'type'        => 'integer',
							'description' => 'The group. Required for list and send.',
						),
						'user_id'     => array(
							'type'        => 'integer',
							'description' => 'The invitee. Required for send; narrows list.',
						),
						'invite_id'   => array(
							'type'        => 'integer',
							'description' => 'Required for accept, reject and withdraw. See action=list.',
						),
						'message'     => array(
							'type'        => 'string',
							'description' => 'send only. A note included with the invitation.',
						),
						'invite_sent' => array(
							'type'        => 'string',
							'enum'        => array( 'all', 'sent', 'draft' ),
							'default'     => 'all',
							'description' => 'list only. Defaults to all; BuddyBoss itself hides drafts.',
						),
						'per_page'    => array(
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
			$action = (string) ( $input['action'] ?? '' );

			switch ( $action ) {
				case 'list':
					return $this->list_invites( $input );
				case 'send':
					return $this->send( $input );
				case 'accept':
				case 'reject':
					return $this->respond( $action, $input );
				case 'withdraw':
					return $this->withdraw( $input );
			}

			return BuddyBoss_Guard::failure(
				__( 'action must be list, send, accept, reject or withdraw.', 'devxpert-mcp' ),
				'devxpert_invalid_action'
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * List invitations, drafts included by default.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function list_invites( array $input ): array {
		$params = array(
			'per_page'    => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
			'invite_sent' => (string) ( $input['invite_sent'] ?? 'all' ),
		);

		foreach ( array( 'group_id', 'user_id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$params[ $key ] = (int) $input[ $key ];
			}
		}

		$response = BuddyBoss_Guard::dispatch( 'GET', 'groups/invites', $params );
		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$rows   = array();
		$drafts = 0;

		foreach ( (array) $envelope['data'] as $invite ) {
			$invite = (array) $invite;
			$sent   = ! empty( $invite['invite_sent'] );

			if ( ! $sent ) {
				++$drafts;
			}

			$rows[] = array(
				'invite_id'  => isset( $invite['id'] ) ? (int) $invite['id'] : null,
				'group_id'   => isset( $invite['item_id'] ) ? (int) $invite['item_id'] : null,
				'user_id'    => isset( $invite['user_id'] ) ? (int) $invite['user_id'] : null,
				'inviter_id' => isset( $invite['inviter_id'] ) ? (int) $invite['inviter_id'] : null,
				'state'      => $sent ? 'sent' : 'draft',
				'accepted'   => ! empty( $invite['accepted'] ),
				'date'       => $invite['date_modified'] ?? null,
				'message'    => isset( $invite['content']['rendered'] )
					? wp_strip_all_tags( (string) $invite['content']['rendered'] )
					: null,
			);
		}

		return BuddyBoss_Guard::success(
			array(
				'action'      => 'list',
				'invites'     => $rows,
				'returned'    => count( $rows ),
				'total'       => BuddyBoss_Guard::total_from( $response ),
				'draft_count' => $drafts,
				'invite_sent' => $params['invite_sent'],
				'note'        => $drafts > 0
					? __( 'Some of these are drafts: the invitation record exists but was never delivered, so the member has not seen it.', 'devxpert-mcp' )
					: null,
			)
		);
	}

	/**
	 * Send an invitation.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function send( array $input ): array {
		$group_id = (int) ( $input['group_id'] ?? 0 );
		$user_id  = (int) ( $input['user_id'] ?? 0 );

		if ( $group_id <= 0 || $user_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'send needs group_id and user_id.', 'devxpert-mcp' ),
				'devxpert_missing_parameters'
			);
		}

		$params = array(
			'group_id' => $group_id,
			'user_id'  => $user_id,
		);

		$message = (string) ( $input['message'] ?? '' );
		if ( '' !== $message ) {
			$params['message'] = $message;
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'POST', 'groups/invites', $params )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return BuddyBoss_Guard::success(
			array(
				'action'    => 'send',
				'invite_id' => isset( $raw['id'] ) ? (int) $raw['id'] : null,
				'group_id'  => $group_id,
				'user_id'   => $user_id,
			)
		);
	}

	/**
	 * Accept or reject an invitation on the invitee's behalf.
	 *
	 * @param string               $action accept|reject.
	 * @param array<string, mixed> $input  Ability input.
	 * @return array<string, mixed>
	 */
	private function respond( string $action, array $input ): array {
		$invite_id = (int) ( $input['invite_id'] ?? 0 );

		if ( $invite_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'invite_id is required. Use action=list to find it.', 'devxpert-mcp' ),
				'devxpert_missing_invite_id'
			);
		}

		// PUT accepts, DELETE rejects — BuddyBoss models rejection as removing
		// the invitation rather than as a separate verb.
		$envelope = BuddyBoss_Guard::to_envelope(
			'accept' === $action
				? BuddyBoss_Guard::dispatch( 'PUT', 'groups/invites/' . $invite_id )
				: BuddyBoss_Guard::dispatch( 'DELETE', 'groups/invites/' . $invite_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'    => $action,
				'invite_id' => $invite_id,
				'note'      => 'accept' === $action
					? __( 'The invitation was accepted and the member has joined the group.', 'devxpert-mcp' )
					: __( 'The invitation was rejected and removed.', 'devxpert-mcp' ),
			)
		);
	}

	/**
	 * Withdraw a sent invitation.
	 *
	 * Same route as reject — the distinction is who is deciding, which matters
	 * for how the result should be described even though the call is identical.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function withdraw( array $input ): array {
		$invite_id = (int) ( $input['invite_id'] ?? 0 );

		if ( $invite_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'invite_id is required. Use action=list to find it.', 'devxpert-mcp' ),
				'devxpert_missing_invite_id'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'DELETE', 'groups/invites/' . $invite_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'    => 'withdraw',
				'invite_id' => $invite_id,
				'note'      => __( 'The invitation was withdrawn.', 'devxpert-mcp' ),
			)
		);
	}
}
