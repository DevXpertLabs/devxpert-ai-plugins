<?php
/**
 * Ability: buddyboss/get-thread
 *
 * One message thread with its messages.
 *
 * Reading somebody's private correspondence is the most invasive read in this
 * suite, and it is available only because administrators hold `bp_moderate`.
 * The response therefore names the participants and states plainly what was
 * read, so the action leaves a legible trace in whatever transcript the agent
 * produces rather than looking like any other fetch.
 *
 * Messages come back oldest-first. BuddyBoss returns them newest-first, which is
 * right for a chat window and wrong for reading a conversation: an agent
 * summarising a thread top to bottom would otherwise describe it backwards.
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

final class Get_Thread extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-thread',
			'slug_label'     => __( 'BuddyBoss Get Message Thread', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-thread',
			'args'           => array(
				'label'               => __( 'Read one private message thread', 'devxpert-pro' ),
				'description'         => __( 'Returns a message thread with its messages in chronological order, oldest first — BuddyBoss returns them newest-first, which reads a conversation backwards. This is private correspondence between members, readable here only because administrators hold the moderate capability, and the response names every participant so it is clear whose messages were opened. Use list-threads to find thread ids.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'thread_id' ),
					'properties' => array(
						'thread_id' => array(
							'type'        => 'integer',
							'description' => 'The thread. See list-threads.',
						),
						'user_id'   => array(
							'type'        => 'integer',
							'description' => 'Read as this participant, which decides the unread counts. Defaults to the account running this.',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'Max messages to return.',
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
						'sub_group' => 'messages',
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
					__( 'thread_id is required. Use list-threads to find it.', 'devxpert-pro' ),
					'devxpert_missing_thread_id'
				);
			}

			$params = array(
				'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
			);

			if ( ! empty( $input['user_id'] ) ) {
				$params['user_id'] = (int) $input['user_id'];
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'messages/' . $thread_id, $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$recipients = array();
			foreach ( (array) ( $raw['recipients'] ?? array() ) as $recipient ) {
				$recipient = (array) $recipient;
				$id        = isset( $recipient['user_id'] ) ? (int) $recipient['user_id'] : 0;

				if ( $id > 0 ) {
					$recipients[] = array(
						'user_id'      => $id,
						'unread_count' => isset( $recipient['unread_count'] ) ? (int) $recipient['unread_count'] : null,
					);
				}
			}

			$messages = array();
			foreach ( (array) ( $raw['messages'] ?? array() ) as $message ) {
				$message    = (array) $message;
				$messages[] = array(
					'message_id' => isset( $message['id'] ) ? (int) $message['id'] : null,
					'sender_id'  => isset( $message['sender_id'] ) ? (int) $message['sender_id'] : null,
					'date'       => $message['date_sent'] ?? ( $message['date'] ?? null ),
					'subject'    => isset( $message['subject']['rendered'] )
						? wp_strip_all_tags( (string) $message['subject']['rendered'] )
						: null,
					'content'    => isset( $message['message']['rendered'] )
						? html_entity_decode(
							wp_strip_all_tags( (string) $message['message']['rendered'] ),
							ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401
						)
						: null,
				);
			}

			// Oldest first. BuddyBoss orders newest-first for a chat view; read
			// top to bottom that renders the conversation in reverse, which an
			// agent summarising it would faithfully reproduce.
			usort(
				$messages,
				static function ( $a, $b ) {
					return ( $a['message_id'] ?? 0 ) <=> ( $b['message_id'] ?? 0 );
				}
			);

			return BuddyBoss_Guard::success(
				array(
					'thread_id'     => $thread_id,
					'subject'       => isset( $raw['subject']['rendered'] )
						? wp_strip_all_tags( (string) $raw['subject']['rendered'] )
						: null,
					'participants'  => $recipients,
					'message_count' => isset( $raw['messages_count'] ) ? (int) $raw['messages_count'] : count( $messages ),
					'returned'      => count( $messages ),
					'messages'      => $messages,
					'order'         => 'oldest_first',
					'note'          => __( 'Private correspondence. This was readable only because the account running this holds the moderate capability.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
