<?php
/**
 * Ability: buddyboss/list-threads
 *
 * Private message threads, for one member at a time.
 *
 * **There is no site-wide message list, and this ability cannot invent one.**
 * BuddyBoss's route is inherently per-recipient: `user_id` defaults to the
 * logged-in user, which here means the administrator operating the tool. An
 * agent asked "what messages are there in this community" and handed the bare
 * route would receive the operator's own inbox and have every reason to believe
 * it was looking at the community's. So `user_id` is required rather than
 * optional — being made to name whose mailbox is being opened is the point, not
 * an inconvenience.
 *
 * Reading another member's threads works because administrators hold
 * `bp_moderate`, which the route's permission check accepts in place of being
 * the recipient. That is a genuine privacy boundary being crossed on the
 * operator's authority, so the response says whose mailbox it read.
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

final class List_Threads extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-threads',
			'slug_label'     => __( 'BuddyBoss List Message Threads', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-threads',
			'args'           => array(
				'label'               => __( 'List one member\'s private message threads', 'devxpert-mcp' ),
				'description'         => __( 'Returns the message threads in one member\'s mailbox, with each thread\'s id, participants, unread count, message count and latest excerpt. user_id is REQUIRED and names whose mailbox to open: BuddyBoss has no site-wide message list, and leaving it off would quietly return the administrator\'s own inbox as though it were the community\'s. Reading another member\'s threads is permitted here because administrators hold bp_moderate, so treat it as the privacy-crossing action it is. Pass box=sentbox for what they sent, or type=unread to narrow.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user_id' ),
					'properties' => array(
						'user_id'  => array(
							'type'        => 'integer',
							'description' => 'Whose mailbox to read. Required — see list-members.',
						),
						'box'      => array(
							'type'        => 'string',
							'enum'        => array( 'inbox', 'sentbox', 'starred', 'archived' ),
							'default'     => 'inbox',
							'description' => 'Which mailbox. Not every box exists on every site; starred and archived depend on site settings.',
						),
						'type'     => array(
							'type'        => 'string',
							'enum'        => array( 'all', 'read', 'unread' ),
							'default'     => 'all',
							'description' => 'Read state filter.',
						),
						'search'   => array(
							'type'        => 'string',
							'description' => 'Free-text match against message content.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max threads per page.',
						),
						'page'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => 'Page number (1-indexed).',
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
			$user_id = (int) ( $input['user_id'] ?? 0 );
			if ( $user_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'user_id is required — it names whose mailbox to open. BuddyBoss has no site-wide message list, and omitting it would return your own inbox rather than the community\'s messages.', 'devxpert-mcp' ),
					'devxpert_missing_user_id'
				);
			}

			$params = array(
				'user_id'  => $user_id,
				'box'      => (string) ( $input['box'] ?? 'inbox' ),
				'type'     => (string) ( $input['type'] ?? 'all' ),
				'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
				'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
			);

			$search = trim( (string) ( $input['search'] ?? '' ) );
			if ( '' !== $search ) {
				$params['search'] = $search;
			}

			$response = BuddyBoss_Guard::dispatch( 'GET', 'messages', $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows = array();
			foreach ( (array) $envelope['data'] as $thread ) {
				$thread = (array) $thread;

				$recipients = array();
				foreach ( (array) ( $thread['recipients'] ?? array() ) as $recipient ) {
					$recipient = (array) $recipient;
					$id        = isset( $recipient['user_id'] ) ? (int) $recipient['user_id'] : 0;
					if ( $id > 0 ) {
						$recipients[] = $id;
					}
				}

				$rows[] = array(
					'thread_id'     => isset( $thread['id'] ) ? (int) $thread['id'] : null,
					'subject'       => isset( $thread['subject']['rendered'] )
						? wp_strip_all_tags( (string) $thread['subject']['rendered'] )
						: null,
					'excerpt'       => isset( $thread['excerpt']['rendered'] )
						? wp_strip_all_tags( (string) $thread['excerpt']['rendered'] )
						: null,
					'recipients'    => $recipients,
					// `messages_count`, not `message_count` — the singular spelling
					// reads as null on every thread.
					'message_count' => isset( $thread['messages_count'] ) ? (int) $thread['messages_count'] : null,
					'unread_count'  => isset( $thread['unread_count'] ) ? (int) $thread['unread_count'] : null,
					'date'          => $thread['date'] ?? null,
					'starred'       => ! empty( $thread['starred_message_ids'] ),
				);
			}

			return BuddyBoss_Guard::success(
				array(
					'threads'         => $rows,
					'returned'        => count( $rows ),
					'total'           => BuddyBoss_Guard::total_from( $response ),
					'page'            => $params['page'],
					'per_page'        => $params['per_page'],
					'box'             => $params['box'],
					// Echoed deliberately: these threads belong to one mailbox,
					// and a summary that omits whose would read as site-wide.
					'mailbox_user_id' => $user_id,
					'note'            => __( 'These are one member\'s threads only. BuddyBoss provides no site-wide message list; re-run per member to cover more.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
