<?php
/**
 * Ability: buddyboss/manage-invites
 *
 * Email invitations to people who are not yet members.
 *
 * Distinct from `manage-group-invites`, which invites EXISTING members into a
 * group. This invites strangers to the site by email address, and that is the
 * difference worth holding on to: one moves somebody between places they already
 * belong, the other sends mail to an address that has never consented to hearing
 * from this community.
 *
 * **Sending is irreversible in the way that matters.** Deleting an invitation
 * afterwards removes the record, not the email. There is no recall.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Invites
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Invites;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Invites extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-invites',
			'slug_label'     => __( 'BuddyBoss Manage Email Invites', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-invites',
			'args'           => array(
				'label'               => __( 'List, send or cancel email invitations to join the site', 'devxpert-pro' ),
				'description'         => __( 'Invites people who are NOT yet members, by email address. This is different from manage-group-invites, which moves existing members into a group — this one sends mail to strangers. Sending cannot be undone: cancelling an invitation afterwards removes the record but not the email that already arrived, and there is no recall. action=list shows outstanding invitations, send issues them, cancel removes a pending one.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'    => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'send', 'cancel' ),
							'description' => 'What to do.',
						),
						'invites'   => array(
							'type'        => 'array',
							'description' => 'send: a list of {email, name} objects.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'email' => array( 'type' => 'string' ),
									'name'  => array( 'type' => 'string' ),
								),
							),
						),
						'message'   => array(
							'type'        => 'string',
							'description' => 'send: a personal note included in the email.',
						),
						'subject'   => array(
							'type'        => 'string',
							'description' => 'send: the email subject.',
						),
						'invite_id' => array(
							'type'        => 'integer',
							'description' => 'cancel: which invitation to withdraw.',
						),
						'per_page'  => array(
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
						'sub_group' => 'invites',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'invites' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$action = (string) ( $input['action'] ?? '' );

			if ( 'list' === $action ) {
				$response = BuddyBoss_Guard::dispatch(
					'GET',
					'invites',
					array( 'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ) )
				);

				$envelope = BuddyBoss_Guard::to_envelope( $response );

				if ( empty( $envelope['success'] ) ) {
					return $envelope;
				}

				$rows = array();
				foreach ( (array) $envelope['data'] as $invite ) {
					$invite = (array) $invite;
					$rows[] = array(
						'invite_id'  => isset( $invite['id'] ) ? (int) $invite['id'] : null,
						'email'      => $invite['invitee_email'] ?? null,
						'name'       => isset( $invite['title']['rendered'] )
							? wp_strip_all_tags( (string) $invite['title']['rendered'] )
							: null,
						'inviter_id' => isset( $invite['inviter_id'] ) ? (int) $invite['inviter_id'] : null,
						'date'       => $invite['date'] ?? null,
						'accepted'   => ! empty( $invite['date_modified'] ),
					);
				}

				return BuddyBoss_Guard::success(
					array(
						'action'   => 'list',
						'invites'  => $rows,
						'returned' => count( $rows ),
						'total'    => BuddyBoss_Guard::total_from( $response ),
					)
				);
			}

			if ( 'cancel' === $action ) {
				$invite_id = (int) ( $input['invite_id'] ?? 0 );

				if ( $invite_id <= 0 ) {
					return BuddyBoss_Guard::failure(
						__( 'cancel needs invite_id. Use action=list to find it.', 'devxpert-pro' ),
						'devxpert_missing_invite_id'
					);
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'DELETE', 'invites/' . $invite_id )
				);

				if ( empty( $envelope['success'] ) ) {
					return $envelope;
				}

				return BuddyBoss_Guard::success(
					array(
						'action'    => 'cancel',
						'invite_id' => $invite_id,
						'note'      => __( 'The invitation record was removed. Any email already sent has still been delivered and cannot be recalled.', 'devxpert-pro' ),
					)
				);
			}

			if ( 'send' !== $action ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be list, send or cancel.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			$invites = (array) ( $input['invites'] ?? array() );

			if ( empty( $invites ) ) {
				return BuddyBoss_Guard::failure(
					__( 'send needs an invites array of {email, name} objects.', 'devxpert-pro' ),
					'devxpert_missing_invites'
				);
			}

			$emails = array();
			$names  = array();

			foreach ( $invites as $invite ) {
				$invite = (array) $invite;
				$email  = trim( (string) ( $invite['email'] ?? '' ) );

				// Validated before sending rather than after: a malformed address
				// in a batch would otherwise fail somewhere in the middle, having
				// already mailed the valid ones.
				if ( '' === $email || ! is_email( $email ) ) {
					return BuddyBoss_Guard::failure(
						sprintf(
							/* translators: %s: the invalid address */
							__( '"%s" is not a valid email address. Nothing was sent — fix it and re-send the whole batch.', 'devxpert-pro' ),
							$email
						),
						'devxpert_invalid_email'
					);
				}

				$emails[] = $email;
				$names[]  = trim( (string) ( $invite['name'] ?? '' ) );
			}

			$params = array(
				'email_array' => $emails,
				'name_array'  => $names,
			);

			foreach ( array( 'message', 'subject' ) as $key ) {
				$value = (string) ( $input[ $key ] ?? '' );
				if ( '' !== $value ) {
					$params[ $key . '_array' ] = $value;
				}
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'POST', 'invites', $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			return BuddyBoss_Guard::success(
				array(
					'action'     => 'send',
					'sent_to'    => $emails,
					'sent_count' => count( $emails ),
					'note'       => __( 'Invitation emails have been sent and cannot be recalled.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
