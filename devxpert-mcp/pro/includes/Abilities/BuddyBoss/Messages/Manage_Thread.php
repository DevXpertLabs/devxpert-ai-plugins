<?php
/**
 * Ability: buddyboss/manage-thread
 *
 * Mark threads read or unread, star them, and archive them.
 *
 * All of these are PER-PARTICIPANT, which is the fact worth understanding before
 * using any of them. A thread is not read or archived in itself — each recipient
 * has their own row carrying their own state. Marking a thread read therefore
 * means marking it read FOR SOMEBODY, and doing so on another member's behalf
 * silently changes what their inbox shows them. That is occasionally the point
 * and is otherwise a way to make somebody miss a message, so `user_id` is
 * explicit rather than defaulted.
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

final class Manage_Thread extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-thread',
			'slug_label'     => __( 'BuddyBoss Manage Message Thread', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-thread',
			'args'           => array(
				'label'               => __( 'Mark a thread read, unread, starred or archived', 'devxpert-mcp' ),
				'description'         => __( 'Changes a thread\'s state for ONE participant. Read state, starring and archiving are all per-person — a thread is never read in itself, only read by somebody — so user_id says whose view is being changed, and changing another member\'s state alters what their inbox shows them without notifying them. Marking a thread read on someone\'s behalf is a reliable way to make them miss it. Use delete-thread to remove a thread from a participant\'s mailbox entirely.', 'devxpert-mcp' ),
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
							'description' => 'Whose view of the thread to change. Defaults to the account running this.',
						),
						'read'      => array(
							'type'        => 'boolean',
							'description' => 'true marks the thread read for that member, false marks it unread.',
						),
						'starred'   => array(
							'type'        => 'boolean',
							'description' => 'Star or unstar the thread for that member.',
						),
						'archived'  => array(
							'type'        => 'boolean',
							'description' => 'Archive or unarchive the thread for that member.',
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
					__( 'thread_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_thread_id'
				);
			}

			$params  = array();
			$applied = array();

			if ( array_key_exists( 'read', $input ) ) {
				// BuddyBoss models this as `unread`, the inverse of how anyone
				// asks for it ("mark it read"). Inverting here keeps the awkward
				// polarity out of the caller's head.
				$params['unread'] = ! $input['read'];
				$applied[]        = $input['read'] ? 'read' : 'unread';
			}

			if ( array_key_exists( 'starred', $input ) ) {
				$params['star'] = (bool) $input['starred'];
				$applied[]      = $input['starred'] ? 'starred' : 'unstarred';
			}

			if ( array_key_exists( 'archived', $input ) ) {
				$params['archived'] = (bool) $input['archived'];
				$applied[]          = $input['archived'] ? 'archived' : 'unarchived';
			}

			if ( empty( $params ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Pass at least one of read, starred or archived.', 'devxpert-mcp' ),
					'devxpert_nothing_to_do'
				);
			}

			$user_id = (int) ( $input['user_id'] ?? 0 );
			if ( $user_id > 0 ) {
				$params['user_id'] = $user_id;
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'PUT', 'messages/' . $thread_id, $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$affected = $user_id > 0 ? $user_id : get_current_user_id();

			return BuddyBoss_Guard::success(
				array(
					'thread_id'        => $thread_id,
					'applied'          => $applied,
					// Named explicitly: the same call means very different things
					// depending on whose inbox it touched.
					'affected_user_id' => $affected,
					'note'             => $user_id > 0 && get_current_user_id() !== $user_id
						? __( 'This changed another member\'s view of the thread. They were not notified.', 'devxpert-mcp' )
						: null,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
