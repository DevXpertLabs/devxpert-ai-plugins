<?php
/**
 * Ability: buddyboss/manage-activity-comment
 *
 * Post, edit and delete comments on activity items.
 *
 * Comments are a separate ability from the items they hang on because their
 * deletion has a different shape. Deleting an activity item is gated — it takes
 * the whole thread with it — while deleting a single comment takes that comment
 * and any replies nested beneath it, which is a much smaller and more
 * predictable radius. Folding the two together would have meant either gating
 * comment deletion needlessly or leaving item deletion under-gated.
 *
 * Nested replies still count, though, so a comment with replies under it reports
 * how many went with it rather than implying one row was removed.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Activity
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Activity;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Activity_Comment extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-activity-comment',
			'slug_label'     => __( 'BuddyBoss Manage Activity Comment', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-activity-comment',
			'args'           => array(
				'label'               => __( 'Post, edit or delete an activity comment', 'devxpert-pro' ),
				'description'         => __( 'Comments on an activity item, edits an existing comment, or deletes one. action=create needs activity_id and content, and can nest under another comment with parent_id. Deleting a comment also deletes any replies nested beneath it, and the response says how many went with it. To remove a whole discussion including the item it hangs on, use delete-activity instead.', 'devxpert-pro' ),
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
							'enum'        => array( 'create', 'update', 'delete' ),
							'description' => 'What to do.',
						),
						'activity_id' => array(
							'type'        => 'integer',
							'description' => 'Required for create — the item being commented on.',
						),
						'comment_id'  => array(
							'type'        => 'integer',
							'description' => 'Required for update and delete. See get-activity.',
						),
						'content'     => array(
							'type'        => 'string',
							'description' => 'The comment text. Required for create and update.',
						),
						'parent_id'   => array(
							'type'        => 'integer',
							'description' => 'create only. Nest under this comment id instead of the item itself.',
						),
						'user_id'     => array(
							'type'        => 'integer',
							'description' => 'create only. Comment as this member.',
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
						'sub_group' => 'activity',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'activity' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$action = (string) ( $input['action'] ?? '' );

			switch ( $action ) {
				case 'create':
					return $this->create( $input );
				case 'update':
					return $this->update( $input );
				case 'delete':
					return $this->delete( $input );
			}

			return BuddyBoss_Guard::failure(
				__( 'action must be create, update or delete.', 'devxpert-pro' ),
				'devxpert_invalid_action'
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Post a comment.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function create( array $input ): array {
		$activity_id = (int) ( $input['activity_id'] ?? 0 );
		$content     = (string) ( $input['content'] ?? '' );

		if ( $activity_id <= 0 || '' === $content ) {
			return BuddyBoss_Guard::failure(
				__( 'create needs activity_id and content.', 'devxpert-pro' ),
				'devxpert_missing_parameters'
			);
		}

		$params = array( 'content' => $content );

		if ( ! empty( $input['parent_id'] ) ) {
			$params['parent_id'] = (int) $input['parent_id'];
		}

		if ( ! empty( $input['user_id'] ) ) {
			$params['user_id'] = (int) $input['user_id'];
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'POST', 'activity/' . $activity_id . '/comment', $params )
		);

		return $this->respond( 'create', $envelope );
	}

	/**
	 * Edit a comment.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function update( array $input ): array {
		$comment_id = (int) ( $input['comment_id'] ?? 0 );
		$content    = (string) ( $input['content'] ?? '' );

		if ( $comment_id <= 0 || '' === $content ) {
			return BuddyBoss_Guard::failure(
				__( 'update needs comment_id and content.', 'devxpert-pro' ),
				'devxpert_missing_parameters'
			);
		}

		// A comment is itself an activity row of type activity_comment, so it is
		// edited through the activity route rather than a comment-specific one.
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'PUT', 'activity/' . $comment_id, array( 'content' => $content ) )
		);

		return $this->respond( 'update', $envelope );
	}

	/**
	 * Delete a comment and report what went with it.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function delete( array $input ): array {
		$comment_id = (int) ( $input['comment_id'] ?? 0 );

		if ( $comment_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'delete needs comment_id.', 'devxpert-pro' ),
				'devxpert_missing_comment_id'
			);
		}

		// Counted before the delete, because afterwards there is nothing left to
		// count and the caller would never learn the replies had gone too.
		$nested = $this->nested_reply_count( $comment_id );

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'DELETE', 'activity/' . $comment_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'         => 'delete',
				'comment_id'     => $comment_id,
				'nested_deleted' => $nested,
				'note'           => $nested > 0
					? sprintf(
						/* translators: %d: number of nested replies */
						__( '%d nested repl(ies) were deleted along with this comment.', 'devxpert-pro' ),
						$nested
					)
					: null,
			)
		);
	}

	/**
	 * How many replies hang beneath one comment.
	 *
	 * @param int $comment_id Comment id.
	 * @return int
	 */
	private function nested_reply_count( int $comment_id ): int {
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'GET',
				'activity/' . $comment_id,
				array(
					'status'           => 'all',
					'display_comments' => 'threaded',
				)
			)
		);

		if ( empty( $envelope['success'] ) ) {
			return 0;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return $this->count( (array) ( $raw['comments'] ?? array() ) );
	}

	/**
	 * Recursive count of a comment tree.
	 *
	 * @param array<int, mixed> $comments Nested comments.
	 * @return int
	 */
	private function count( array $comments ): int {
		$total = 0;

		foreach ( $comments as $comment ) {
			$comment = (array) $comment;
			++$total;

			if ( ! empty( $comment['comments'] ) ) {
				$total += $this->count( (array) $comment['comments'] );
			}
		}

		return $total;
	}

	/**
	 * Shape a create/update response.
	 *
	 * @param string               $action   Which action ran.
	 * @param array<string, mixed> $envelope Dispatch envelope.
	 * @return array<string, mixed>
	 */
	private function respond( string $action, array $envelope ): array {
		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return BuddyBoss_Guard::success(
			array(
				'action'  => $action,
				'comment' => array(
					'id'        => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'user_id'   => isset( $raw['user_id'] ) ? (int) $raw['user_id'] : null,
					'parent_id' => isset( $raw['parent'] ) ? (int) $raw['parent'] : null,
					'date'      => $raw['date'] ?? null,
					'content'   => $raw['content_stripped'] ?? null,
				),
			)
		);
	}
}
