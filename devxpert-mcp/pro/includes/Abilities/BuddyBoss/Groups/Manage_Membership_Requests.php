<?php
/**
 * Ability: buddyboss/manage-membership-requests
 *
 * List, approve and reject requests to join a group.
 *
 * The mirror image of `manage-group-invites`: invitations go from the group to a
 * member, requests come from a member to the group. They are separate routes and
 * separate tables in BuddyBoss, and conflating them would mean an agent asked to
 * "approve the pending people" acting on the wrong queue — approving invitations
 * that nobody asked for while the actual requests sit unanswered.
 *
 * Only private groups generate requests. Public groups are joined directly and
 * hidden groups can only be entered by invitation, so an empty queue on either
 * is the expected result rather than a sign nobody wants in — which is stated,
 * because "no pending requests" reads as a finding when it is really a category
 * error.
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

final class Manage_Membership_Requests extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-membership-requests',
			'slug_label'     => __( 'BuddyBoss Manage Membership Requests', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-membership-requests',
			'args'           => array(
				'label'               => __( 'List, approve or reject requests to join a group', 'devxpert-mcp' ),
				'description'         => __( 'Handles requests FROM members TO join a group — the opposite direction from manage-group-invites, which is the group inviting members. Only private groups produce requests: public groups are joined directly and hidden groups are invitation-only, so an empty queue on those is expected rather than meaningful. action=list shows who is waiting, action=approve admits them, action=reject declines. Approving joins the member immediately.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'     => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'approve', 'reject' ),
							'description' => 'What to do.',
						),
						'group_id'   => array(
							'type'        => 'integer',
							'description' => 'list only: restrict to one group.',
						),
						'user_id'    => array(
							'type'        => 'integer',
							'description' => 'list only: restrict to one member\'s requests.',
						),
						'request_id' => array(
							'type'        => 'integer',
							'description' => 'Required for approve and reject. See action=list.',
						),
						'per_page'   => array(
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

			if ( 'list' === $action ) {
				return $this->list_requests( $input );
			}

			if ( ! in_array( $action, array( 'approve', 'reject' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be list, approve or reject.', 'devxpert-mcp' ),
					'devxpert_invalid_action'
				);
			}

			$request_id = (int) ( $input['request_id'] ?? 0 );

			if ( $request_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'request_id is required. Use action=list to find it.', 'devxpert-mcp' ),
					'devxpert_missing_request_id'
				);
			}

			// Approve is PUT, reject is DELETE — BuddyBoss models declining as
			// removing the request rather than as a distinct verb.
			$envelope = BuddyBoss_Guard::to_envelope(
				'approve' === $action
					? BuddyBoss_Guard::dispatch( 'PUT', 'groups/membership-requests/' . $request_id )
					: BuddyBoss_Guard::dispatch( 'DELETE', 'groups/membership-requests/' . $request_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			return BuddyBoss_Guard::success(
				array(
					'action'     => $action,
					'request_id' => $request_id,
					'note'       => 'approve' === $action
						? __( 'The request was approved and the member has joined the group.', 'devxpert-mcp' )
						: __( 'The request was rejected and removed. The member can request again.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * List pending requests.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function list_requests( array $input ): array {
		$params = array(
			'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
		);

		$group_id = (int) ( $input['group_id'] ?? 0 );

		foreach ( array( 'group_id', 'user_id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$params[ $key ] = (int) $input[ $key ];
			}
		}

		$response = BuddyBoss_Guard::dispatch( 'GET', 'groups/membership-requests', $params );
		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $request ) {
			$request = (array) $request;
			$rows[]  = array(
				'request_id' => isset( $request['id'] ) ? (int) $request['id'] : null,
				'group_id'   => isset( $request['item_id'] ) ? (int) $request['item_id'] : null,
				'user_id'    => isset( $request['user_id'] ) ? (int) $request['user_id'] : null,
				'date'       => $request['date_modified'] ?? null,
				'message'    => isset( $request['content']['rendered'] )
					? wp_strip_all_tags( (string) $request['content']['rendered'] )
					: null,
			);
		}

		$data = array(
			'action'   => 'list',
			'requests' => $rows,
			'returned' => count( $rows ),
			'total'    => BuddyBoss_Guard::total_from( $response ),
		);

		// An empty queue on a group that cannot produce requests is not a
		// finding, and saying so stops it being reported as one.
		if ( empty( $rows ) && $group_id > 0 ) {
			$status = $this->group_status( $group_id );

			if ( null !== $status && 'private' !== $status ) {
				$data['note'] = sprintf(
					/* translators: 1: group id, 2: its status */
					__( 'Group %1$d is %2$s, and only private groups generate membership requests. An empty list here means the group cannot receive requests, not that nobody wants to join.', 'devxpert-mcp' ),
					$group_id,
					$status
				);
			}
		}

		return BuddyBoss_Guard::success( $data );
	}

	/**
	 * Privacy status of one group.
	 *
	 * @param int $group_id Group id.
	 * @return string|null
	 */
	private function group_status( int $group_id ): ?string {
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'GET', 'groups/' . $group_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return null;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return isset( $raw['status'] ) ? (string) $raw['status'] : null;
	}
}
