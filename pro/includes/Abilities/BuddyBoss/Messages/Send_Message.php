<?php
/**
 * Ability: buddyboss/send-message
 *
 * Start a thread, or reply to one.
 *
 * **This sends real messages to real people, and they cannot be unsent.** A
 * private message arrives in someone's inbox and usually triggers an email;
 * deleting the thread afterwards removes it from the sender's view, not from the
 * recipient's memory or their mail. It is the one ability in this suite whose
 * effect reaches outside the site.
 *
 * Sending as another member is possible and is called out rather than quietly
 * supported: `sender_id` makes the message appear to come from them, with no
 * indication anywhere that an administrator wrote it. That is occasionally what
 * an operator wants and is otherwise a way to impersonate somebody, so the
 * response always reports who the message was attributed to.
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

final class Send_Message extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'send-message',
			'slug_label'     => __( 'BuddyBoss Send Message', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/send-message',
			'args'           => array(
				'label'               => __( 'Send a private message or reply to a thread', 'devxpert-pro' ),
				'description'         => __( 'Sends a private message. Pass recipients to start a new thread, or thread_id to reply to an existing one. THIS CANNOT BE UNDONE: the message lands in real inboxes and usually sends email, and deleting the thread later removes it from the sender\'s view but not from the recipients\'. sender_id makes the message appear to come from that member with nothing to indicate an administrator wrote it — use it deliberately, and note the response always reports who it was attributed to. Use search-recipients to resolve names to ids before sending.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'message' ),
					'properties' => array(
						'message'    => array(
							'type'        => 'string',
							'description' => 'The message body.',
						),
						'recipients' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'User ids to start a new thread with. Omit when replying.',
						),
						'thread_id'  => array(
							'type'        => 'integer',
							'description' => 'Reply to this existing thread instead of starting one.',
						),
						'subject'    => array(
							'type'        => 'string',
							'description' => 'Thread subject, for a new thread.',
						),
						'sender_id'  => array(
							'type'        => 'integer',
							'description' => 'Attribute the message to this member. Defaults to the account running this. Nothing marks it as sent on their behalf.',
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
			$message = (string) ( $input['message'] ?? '' );

			if ( '' === trim( $message ) ) {
				return BuddyBoss_Guard::failure(
					__( 'message is required and cannot be empty.', 'devxpert-pro' ),
					'devxpert_missing_message'
				);
			}

			$thread_id  = (int) ( $input['thread_id'] ?? 0 );
			$recipients = array_values( array_filter( array_map( 'intval', (array) ( $input['recipients'] ?? array() ) ) ) );

			if ( $thread_id <= 0 && empty( $recipients ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Pass recipients to start a new thread, or thread_id to reply to one.', 'devxpert-pro' ),
					'devxpert_missing_target'
				);
			}

			$params = array( 'message' => $message );

			if ( $thread_id > 0 ) {
				$params['id'] = $thread_id;
			} else {
				$params['recipients'] = $recipients;

				$subject = (string) ( $input['subject'] ?? '' );
				if ( '' !== $subject ) {
					$params['subject'] = $subject;
				}
			}

			$sender_id = (int) ( $input['sender_id'] ?? 0 );
			if ( $sender_id > 0 ) {
				$params['sender_id'] = $sender_id;
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'POST', 'messages', $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$attributed = $sender_id > 0 ? $sender_id : get_current_user_id();

			return BuddyBoss_Guard::success(
				array(
					'sent'          => true,
					'thread_id'     => isset( $raw['id'] ) ? (int) $raw['id'] : $thread_id,
					'was_reply'     => $thread_id > 0,
					'recipients'    => $recipients,
					// Always reported, never inferred: whether the message looks
					// like it came from the operator or from someone else is the
					// single most consequential thing about this call.
					'attributed_to' => $attributed,
					'note'          => $sender_id > 0
						? __( 'This message was attributed to another member. Recipients see it as coming from them, with nothing indicating it was sent by an administrator.', 'devxpert-pro' )
						: __( 'Delivered. It cannot be unsent; deleting the thread later will not remove it from the recipients\' inboxes or their email.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
