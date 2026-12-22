<?php
/**
 * Ability: buddyboss/delete-activity. Destructive tier.
 *
 * Deleting an activity item deletes every comment beneath it. That subtree is
 * routinely larger than the post that started it, and it is invisible from the
 * item's own text — which is exactly the condition D20 exists for.
 *
 * So the gate is conditional rather than constant: an item with no comments is
 * only its own content and needs one confirmation, while an item with a thread
 * under it additionally requires `confirm_comment_count` to match the live
 * count. Making every deletion demand a count would train callers to pass 0
 * without reading it, which is how a guardrail stops being one.
 *
 * The count is taken from the flattened thread rather than from the item's
 * stored `comment_count`, for the same reason `get-activity` does it: a
 * confirmation has to agree with the rows that exist, not with a cached number.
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

final class Delete_Activity extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-activity',
			'slug_label'     => __( 'BuddyBoss Delete Activity', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/delete-activity',
			'args'           => array(
				'label'               => __( 'Permanently delete an activity item and its comments', 'devxpert-mcp' ),
				'description'         => __( 'DESTRUCTIVE AND PERMANENT. Deletes an activity item together with every comment beneath it — usually far more content than the item itself contains. Items that have comments additionally require confirm_comment_count to match the live number of comments, which get-activity reports; items with none do not, so the confirmation stays meaningful instead of becoming a reflex. To hide spam rather than destroy it, use act-on-activity with spam=true, which is reversible.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'activity_id' ),
					'properties' => array(
						'activity_id'           => array(
							'type'        => 'integer',
							'description' => 'The activity item to delete.',
						),
						'confirm_comment_count' => array(
							'type'        => 'integer',
							'description' => 'Required only when the item has comments. Must match the live count exactly.',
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
						'sub_group' => 'activity-destructive',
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
			$activity_id = (int) ( $input['activity_id'] ?? 0 );

			if ( $activity_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'activity_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_activity_id'
				);
			}

			// `all` so a spam item can still be found by id — refusing to delete
			// spam because the default scope hides it would be absurd for the one
			// operation most often aimed at spam.
			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch(
					'GET',
					'activity/' . $activity_id,
					array(
						'status'           => 'all',
						'display_comments' => 'threaded',
					)
				)
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$comment_count = $this->count_comments( (array) ( $raw['comments'] ?? array() ) );
			$excerpt       = $this->excerpt( $raw );

			if ( $comment_count > 0 ) {
				$submitted = array_key_exists( 'confirm_comment_count', $input )
					? (int) $input['confirm_comment_count']
					: -1;

				if ( $submitted !== $comment_count ) {
					// -1 is the internal sentinel for "absent", not something the
					// caller typed. Saying "was -1" would send them looking for a
					// value they never supplied.
					$submitted_text = -1 === $submitted
						? __( 'not provided', 'devxpert-mcp' )
						: (string) $submitted;

					return BuddyBoss_Guard::failure(
						sprintf(
							/* translators: 1: what was submitted, 2: real count, 3: excerpt of the item */
							__( 'confirm_comment_count was %1$s, but this item has %2$d comment(s) which would all be deleted with it. Nothing was changed. The item begins: "%3$s".', 'devxpert-mcp' ),
							$submitted_text,
							$comment_count,
							$excerpt
						),
						'delete_guardrail_mismatch'
					);
				}
			}

			$result = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'DELETE', 'activity/' . $activity_id )
			);

			if ( empty( $result['success'] ) ) {
				return $result;
			}

			return BuddyBoss_Guard::success(
				array(
					'deleted'          => true,
					'activity_id'      => $activity_id,
					'comments_deleted' => $comment_count,
					'excerpt'          => $excerpt,
					'note'             => __( 'The item and every comment beneath it are gone. This cannot be undone.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Count a nested comment tree.
	 *
	 * @param array<int, mixed> $comments Nested comments.
	 * @return int
	 */
	private function count_comments( array $comments ): int {
		$total = 0;

		foreach ( $comments as $comment ) {
			$comment = (array) $comment;
			++$total;

			if ( ! empty( $comment['comments'] ) ) {
				$total += $this->count_comments( (array) $comment['comments'] );
			}
		}

		return $total;
	}

	/**
	 * A short, plain-text opening of the item, for refusal messages.
	 *
	 * Quoting the content back is what lets a caller notice they are about to
	 * delete the wrong item — an id alone carries no such signal.
	 *
	 * @param array<string, mixed> $raw Raw activity record.
	 * @return string
	 */
	private function excerpt( array $raw ): string {
		$text = (string) ( $raw['content_stripped'] ?? '' );

		if ( '' === $text ) {
			$text = isset( $raw['title'] ) ? wp_strip_all_tags( (string) $raw['title'] ) : '';
		}

		$text = trim( preg_replace( '/\s+/', ' ', $text ) ?? '' );

		if ( '' === $text ) {
			return __( '(no text content)', 'devxpert-mcp' );
		}

		return mb_strimwidth( $text, 0, 80, '…' );
	}
}
