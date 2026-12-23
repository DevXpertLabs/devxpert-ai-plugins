<?php
/**
 * Ability: buddyboss/delete-thread. Destructive tier.
 *
 * **Deleting a thread is per-participant, and that is the subtlety worth
 * guarding.** BuddyBoss removes the thread from one member's mailbox; the other
 * participants keep their copies. So this is neither as destructive as it sounds
 * — the conversation survives for everyone else — nor as harmless as a delete
 * that only affects one view, because for that member the correspondence is gone
 * with no trash to recover it from.
 *
 * The gate is the message count, resolved live. A thread's subject says nothing
 * about how much is in it, and "clear out that old thread" is exactly the
 * instruction that turns out to have covered two hundred messages.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Messages
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Messages;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Thread extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-thread',
			'slug_label'     => __( 'BuddyBoss Delete Message Thread', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/delete-thread',
			'args'           => array(
				'label'               => __( 'Delete a message thread from one member\'s mailbox', 'devxpert-mcp' ),
				'description'         => __( 'DESTRUCTIVE. Removes a message thread from ONE participant\'s mailbox — the other participants keep their copies, so this does not erase the conversation from the site. For the member it does affect there is no trash and no undo. Requires confirm_message_count to match the number of messages in the thread, because a subject line says nothing about how much correspondence it covers. Use manage-thread with archived=true to get a thread out of the way reversibly.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'thread_id', 'confirm_message_count' ),
					'properties' => array(
						'thread_id'             => array(
							'type'        => 'integer',
							'description' => 'The thread to delete.',
						),
						'user_id'               => array(
							'type'        => 'integer',
							'description' => 'Whose mailbox to remove it from. Defaults to the account running this.',
						),
						'confirm_message_count' => array(
							'type'        => 'integer',
							'description' => 'Must match the number of messages in the thread. get-thread reports it.',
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
						'sub_group' => 'messages-destructive',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'messages' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$thread_id = (int) ( $input['thread_id'] ?? 0 );

			if ( $thread_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'thread_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_thread_id'
				);
			}

			$user_id = (int) ( $input['user_id'] ?? 0 );

			$read_params = array( 'per_page' => 1 );
			if ( $user_id > 0 ) {
				$read_params['user_id'] = $user_id;
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'messages/' . $thread_id, $read_params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$count   = isset( $raw['messages_count'] ) ? (int) $raw['messages_count'] : 0;
			$subject = isset( $raw['subject']['rendered'] )
				? wp_strip_all_tags( (string) $raw['subject']['rendered'] )
				: '';

			$submitted = array_key_exists( 'confirm_message_count', $input )
				? (int) $input['confirm_message_count']
				: -1;

			if ( $submitted !== $count ) {
				$submitted_text = -1 === $submitted
					? __( 'not provided', 'devxpert-mcp' )
					: (string) $submitted;

				return BuddyBoss_Guard::failure(
					sprintf(
						/* translators: 1: what was submitted, 2: real count, 3: thread subject */
						__( 'confirm_message_count was %1$s but the thread "%3$s" holds %2$d message(s). Nothing was changed.', 'devxpert-mcp' ),
						$submitted_text,
						$count,
						'' !== $subject ? $subject : __( '(no subject)', 'devxpert-mcp' )
					),
					'delete_guardrail_mismatch'
				);
			}

			$delete_params = array();
			if ( $user_id > 0 ) {
				$delete_params['user_id'] = $user_id;
			}

			$result = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'DELETE', 'messages/' . $thread_id, $delete_params )
			);

			if ( empty( $result['success'] ) ) {
				return $result;
			}

			return BuddyBoss_Guard::success(
				array(
					'deleted'          => true,
					'thread_id'        => $thread_id,
					'subject'          => $subject,
					'messages_removed' => $count,
					'affected_user_id' => $user_id > 0 ? $user_id : get_current_user_id(),
					'note'             => __( 'Removed from that member\'s mailbox only. Other participants still have the thread.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
