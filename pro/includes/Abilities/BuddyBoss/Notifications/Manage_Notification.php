<?php
/**
 * Ability: buddyboss/manage-notification
 *
 * Mark notifications read or unread, and delete them.
 *
 * Marking somebody's notifications read is not a neutral tidy-up: it is how a
 * member stops being told about something. Doing it on their behalf clears the
 * badge that would have brought them back to a message, a mention or a group
 * request, and they are not told it happened. The bulk form makes that trivially
 * easy across a whole account, so it is stated plainly rather than described as
 * housekeeping.
 *
 * Deletion is offered because a notification carries no content of its own —
 * it points at something else, which survives. Removing one loses a pointer, not
 * a record, which is why it needs no confirmation gate while the bulk operations
 * still report how many rows they touched.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Notifications
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Notifications;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Notification extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-notification',
			'slug_label'     => __( 'BuddyBoss Manage Notification', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-notification',
			'args'           => array(
				'label'               => __( 'Mark notifications read or unread, or delete them', 'devxpert-pro' ),
				'description'         => __( 'Changes the state of a member\'s notifications. action=read and action=unread take a notification_id, or bulk=true with a user_id to apply to all of that member\'s notifications at once. action=delete removes a notification — it points at content rather than containing any, so the thing it refers to survives. Marking notifications read on somebody\'s behalf clears the badge that would have brought them back to a mention or a message, and they are not told; the bulk form does it to an entire account in one call.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'          => array(
							'type'        => 'string',
							'enum'        => array( 'read', 'unread', 'delete' ),
							'description' => 'What to do.',
						),
						'notification_id' => array(
							'type'        => 'integer',
							'description' => 'The notification. Required unless bulk is true.',
						),
						'user_id'         => array(
							'type'        => 'integer',
							'description' => 'Required with bulk — whose notifications to change.',
						),
						'bulk'            => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Apply to every notification for user_id. Not available for delete.',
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
						'sub_group' => 'notifications',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'notifications' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$action = (string) ( $input['action'] ?? '' );
			$bulk   = ! empty( $input['bulk'] );

			if ( ! in_array( $action, array( 'read', 'unread', 'delete' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be read, unread or delete.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			if ( $bulk && 'delete' === $action ) {
				return BuddyBoss_Guard::failure(
					__( 'Bulk delete is not offered. Deleting every notification at once removes the trail of what a member was told without changing anything it pointed at, and there is no way to put it back — mark them read in bulk instead.', 'devxpert-pro' ),
					'devxpert_bulk_delete_refused'
				);
			}

			if ( $bulk ) {
				return $this->bulk( $action, $input );
			}

			$notification_id = (int) ( $input['notification_id'] ?? 0 );

			if ( $notification_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'notification_id is required unless bulk is true. Use list-notifications to find it.', 'devxpert-pro' ),
					'devxpert_missing_notification_id'
				);
			}

			if ( 'delete' === $action ) {
				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'DELETE', 'notifications/' . $notification_id )
				);
			} else {
				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch(
						'PUT',
						'notifications/' . $notification_id,
						// `is_new` is BuddyBoss's unread flag: true means unread.
						array( 'is_new' => 'unread' === $action )
					)
				);
			}

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			return BuddyBoss_Guard::success(
				array(
					'action'          => $action,
					'notification_id' => $notification_id,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Apply a read-state change to every notification a member has.
	 *
	 * Done one row at a time because BuddyBoss offers no bulk route, and the
	 * count is reported because "marked everything read" is a materially
	 * different statement depending on whether it was three notifications or
	 * three hundred.
	 *
	 * @param string               $action read|unread.
	 * @param array<string, mixed> $input  Ability input.
	 * @return array<string, mixed>
	 */
	private function bulk( string $action, array $input ): array {
		$user_id = (int) ( $input['user_id'] ?? 0 );

		if ( $user_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'bulk needs user_id — whose notifications to change.', 'devxpert-pro' ),
				'devxpert_missing_user_id'
			);
		}

		// Read the state we are about to change AWAY from, so we only touch rows
		// that need it rather than rewriting every row on the account.
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'GET',
				'notifications',
				array(
					'user_id'  => $user_id,
					'is_new'   => 'read' === $action,
					'per_page' => 100,
				)
			)
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$changed = 0;
		$failed  = 0;

		foreach ( (array) $envelope['data'] as $notification ) {
			$notification = (array) $notification;
			$id           = isset( $notification['id'] ) ? (int) $notification['id'] : 0;

			if ( $id <= 0 ) {
				continue;
			}

			$result = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch(
					'PUT',
					'notifications/' . $id,
					array( 'is_new' => 'unread' === $action )
				)
			);

			if ( empty( $result['success'] ) ) {
				++$failed;
				continue;
			}

			++$changed;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'  => $action,
				'bulk'    => true,
				'user_id' => $user_id,
				'changed' => $changed,
				'failed'  => $failed,
				'note'    => 100 === $changed + $failed
					? __( 'One page of 100 was processed. Run again to continue if the member had more.', 'devxpert-pro' )
					: null,
			)
		);
	}
}
