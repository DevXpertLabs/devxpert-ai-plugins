<?php
/**
 * Ability: buddyboss/get-activity
 *
 * One activity item, with its comment thread.
 *
 * The comments are the point. An activity item's own content is usually a
 * sentence; what hangs off it can be a long conversation, and deleting the item
 * takes that conversation with it. `delete-activity` gates on
 * `confirm_comment_count` for exactly that reason, and this is where the number
 * it checks against comes from — so the read and the guardrail agree by
 * construction rather than by two separate queries that might not.
 *
 * Also reports whether the item is spam, which the default feed listing hides
 * entirely.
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

final class Get_Activity extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-activity',
			'slug_label'     => __( 'BuddyBoss Get Activity', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-activity',
			'args'           => array(
				'label'               => __( 'Get one activity item and its comments', 'devxpert-pro' ),
				'description'         => __( 'Returns a single activity item — author, component, type, privacy, spam flag and content — together with its comment thread. The comments matter more than the item usually does: deleting an activity item deletes every comment beneath it, and that subtree is often far larger than the post that started it. The comment count returned here is the number delete-activity checks confirm_comment_count against, so read this first when planning a deletion.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'activity_id' ),
					'properties' => array(
						'activity_id'      => array(
							'type'        => 'integer',
							'description' => 'The activity item. See list-activity.',
						),
						'include_comments' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Fold in the comment thread. Leave on when planning a deletion.',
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
			$activity_id = (int) ( $input['activity_id'] ?? 0 );
			if ( $activity_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'activity_id is required. Use list-activity to find it.', 'devxpert-pro' ),
					'devxpert_missing_activity_id'
				);
			}

			$with_comments = ! array_key_exists( 'include_comments', $input ) || ! empty( $input['include_comments'] );

			$params = array(
				// `all` rather than the ham_only default: fetching a specific item
				// by id and getting "not found" because it happens to be marked
				// as spam would be actively misleading — especially since
				// reviewing spam is one reason to look an item up.
				'status' => 'all',
			);

			if ( $with_comments ) {
				$params['display_comments'] = 'threaded';
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'activity/' . $activity_id, $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$data = array(
				'activity' => array(
					'id'           => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'user_id'      => isset( $raw['user_id'] ) ? (int) $raw['user_id'] : null,
					'component'    => $raw['component'] ?? null,
					'type'         => $raw['type'] ?? null,
					'date'         => $raw['date'] ?? null,
					'primary_id'   => isset( $raw['primary_item_id'] ) ? (int) $raw['primary_item_id'] : null,
					'secondary_id' => isset( $raw['secondary_item_id'] ) ? (int) $raw['secondary_item_id'] : null,
					'privacy'      => $raw['privacy'] ?? null,
					'is_spam'      => $this->is_spam( $raw ),
					'favorited'    => ! empty( $raw['favorited'] ),
					'title'        => isset( $raw['title'] ) ? wp_strip_all_tags( (string) $raw['title'] ) : null,
					'content'      => $this->body_of( $raw ),
					'link'         => $raw['link'] ?? null,
				),
			);

			if ( $with_comments ) {
				$flat = array();
				$this->flatten_comments( (array) ( $raw['comments'] ?? array() ), 0, $flat );

				$data['comments'] = array(
					// Counted from the flattened thread rather than read off the
					// item's own `comment_count`: BuddyBoss's stored count has
					// been known to drift from the rows that actually exist, and
					// a deletion gate must agree with reality, not with a cache.
					'total'    => count( $flat ),
					'reported' => isset( $raw['comment_count'] ) ? (int) $raw['comment_count'] : null,
					'items'    => $flat,
					'note'     => __( 'Deleting the parent activity deletes every one of these comments.', 'devxpert-pro' ),
				);
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Flatten BuddyBoss's nested comment tree, keeping depth as a field.
	 *
	 * Returned flat rather than nested because the two things a caller does with
	 * this — count it before a deletion, or find one comment's id to act on —
	 * are both awkward against a recursive structure and trivial against a list.
	 *
	 * @param array<int, mixed>                $comments Nested comment records.
	 * @param int                              $depth    Current depth.
	 * @param array<int, array<string, mixed>> $out      Accumulator, by reference.
	 * @return void
	 */
	private function flatten_comments( array $comments, int $depth, array &$out ): void {
		foreach ( $comments as $comment ) {
			$comment = (array) $comment;

			$out[] = array(
				'id'      => isset( $comment['id'] ) ? (int) $comment['id'] : null,
				'user_id' => isset( $comment['user_id'] ) ? (int) $comment['user_id'] : null,
				'date'    => $comment['date'] ?? null,
				'depth'   => $depth,
				'is_spam' => $this->is_spam( $comment ),
				'content' => $this->body_of( $comment ),
			);

			if ( ! empty( $comment['comments'] ) ) {
				$this->flatten_comments( (array) $comment['comments'], $depth + 1, $out );
			}
		}
	}

	/**
	 * Pull the activity body out, preferring the plain-text form.
	 *
	 * Three fields carry it and only one is reliably present. `content.raw` is
	 * `edit`-context only, so it comes back null on a normal `view` request —
	 * which is what made the first version of this return a null body for every
	 * item. `content.rendered` is always there but carries avatars, permalinks
	 * and embed markup that multiply a feed's size without adding anything a
	 * caller acts on. `content_stripped` is the decoded plain text, which is
	 * both the smallest and the most useful of the three.
	 *
	 * @param array<string, mixed> $item Raw activity or comment record.
	 * @return string|null
	 */
	private function body_of( array $item ): ?string {
		if ( isset( $item['content_stripped'] ) && '' !== $item['content_stripped'] ) {
			return (string) $item['content_stripped'];
		}

		if ( isset( $item['content']['raw'] ) && '' !== $item['content']['raw'] ) {
			return (string) $item['content']['raw'];
		}

		if ( isset( $item['content']['rendered'] ) && '' !== $item['content']['rendered'] ) {
			return html_entity_decode(
				wp_strip_all_tags( (string) $item['content']['rendered'] ),
				ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401
			);
		}

		return null;
	}

	/**
	 * Whether the item is marked as spam.
	 *
	 * BuddyBoss exposes no `is_spam` field on this route — it folds the flag
	 * into `status`, which reads 'spam' when set and the activity's own status
	 * otherwise. Reading a non-existent `is_spam` key, as the first version did,
	 * reports every item as clean including the ones that are not.
	 *
	 * @param array<string, mixed> $item Raw activity or comment record.
	 * @return bool
	 */
	private function is_spam( array $item ): bool {
		return 'spam' === ( $item['status'] ?? '' );
	}
}
