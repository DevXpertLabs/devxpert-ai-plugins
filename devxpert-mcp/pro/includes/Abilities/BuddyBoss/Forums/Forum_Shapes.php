<?php
/**
 * Shared response shapes for the forum abilities.
 *
 * Topics and replies are returned by six different abilities here — two reads,
 * three writes and an action — and a caller that gets a different shape back
 * from `list-topics` than from `manage-topic` has to learn the group twice. The
 * mapping lives in one place so every one of them agrees, and so the field-name
 * corrections that took several rounds to get right are made once.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Forums
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Forums;

defined( 'ABSPATH' ) || exit;

final class Forum_Shapes {

	/**
	 * Reduce one topic record.
	 *
	 * @param array<string, mixed> $topic Raw topic record.
	 * @return array<string, mixed>
	 */
	public static function topic( array $topic ): array {
		$id = isset( $topic['id'] ) ? (int) $topic['id'] : null;

		return array(
			'id'              => $id,
			'title'           => self::text( $topic['title'] ?? null ),
			'slug'            => $topic['slug'] ?? null,
			// `forum_id` is its own field on a topic. `parent` carries the same
			// value, but only forum_id is guaranteed to survive bbPress's own
			// group-forum remapping.
			'forum_id'        => isset( $topic['forum_id'] ) ? (int) $topic['forum_id'] : ( isset( $topic['parent'] ) ? (int) $topic['parent'] : null ),
			'author_id'       => isset( $topic['author'] ) ? (int) $topic['author'] : null,
			'status'          => $topic['status'] ?? null,
			'date'            => $topic['date'] ?? null,
			// `total_reply_count`, not `reply_count` — the shorter spelling does
			// not exist on this route and reads as null on every row.
			'reply_count'     => isset( $topic['total_reply_count'] ) ? (int) $topic['total_reply_count'] : null,
			'voice_count'     => isset( $topic['voice_count'] ) ? (int) $topic['voice_count'] : null,
			// The response field is `sticky`, a plain boolean. There is no
			// `is_sticky`, and no super-sticky field at all — that one has to be
			// asked of bbPress directly.
			'is_sticky'       => ! empty( $topic['sticky'] ),
			'is_super_sticky' => self::is_super_sticky( $id ),
			'is_closed'       => ! empty( $topic['is_closed'] ),
			'is_spam'         => 'spam' === ( $topic['status'] ?? '' ),
			'last_active'     => $topic['last_active_time'] ?? null,
			'group_ids'       => self::group_ids( $topic ),
			'link'            => $topic['link'] ?? null,
		);
	}

	/**
	 * Whether a topic is pinned across every forum.
	 *
	 * Asked of bbPress rather than read off the response because the REST layer
	 * exposes only `sticky` — a topic pinned site-wide and one pinned within its
	 * own forum are indistinguishable in the payload, and `act-on-topic` needs to
	 * tell them apart to avoid toggling the wrong one back off.
	 *
	 * @param int|null $topic_id Topic id.
	 * @return bool
	 */
	private static function is_super_sticky( ?int $topic_id ): bool {
		if ( null === $topic_id || $topic_id <= 0 || ! function_exists( 'bbp_is_topic_super_sticky' ) ) {
			return false;
		}

		return (bool) \bbp_is_topic_super_sticky( $topic_id );
	}

	/**
	 * Reduce one reply record.
	 *
	 * @param array<string, mixed> $reply Raw reply record.
	 * @return array<string, mixed>
	 */
	public static function reply( array $reply ): array {
		return array(
			'id'        => isset( $reply['id'] ) ? (int) $reply['id'] : null,
			'topic_id'  => isset( $reply['parent'] ) ? (int) $reply['parent'] : null,
			'author_id' => isset( $reply['author'] ) ? (int) $reply['author'] : null,
			'status'    => $reply['status'] ?? null,
			'date'      => $reply['date'] ?? null,
			'content'   => self::text( $reply['content'] ?? null ),
			'link'      => $reply['link'] ?? null,
		);
	}

	/**
	 * Flatten bbPress's title/content objects to plain text.
	 *
	 * `raw` is `edit`-context only and is absent from a normal `view` response,
	 * so a shape that reads only `raw` returns null for every row — the bug that
	 * made the first activity abilities return empty bodies. `rendered` is
	 * always present; it is stripped and decoded rather than passed through,
	 * because markup multiplies the size of a listing without adding anything a
	 * caller acts on.
	 *
	 * @param mixed $field Either a string or a raw/rendered object.
	 * @return string|null
	 */
	public static function text( $field ): ?string {
		if ( is_string( $field ) ) {
			return '' !== $field ? $field : null;
		}

		if ( ! is_array( $field ) ) {
			return null;
		}

		if ( isset( $field['raw'] ) && '' !== $field['raw'] ) {
			return (string) $field['raw'];
		}

		if ( isset( $field['rendered'] ) && '' !== $field['rendered'] ) {
			return html_entity_decode(
				wp_strip_all_tags( (string) $field['rendered'] ),
				ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401
			);
		}

		return null;
	}

	/**
	 * Group ids a forum object belongs to, with BuddyBoss's empty marker removed.
	 *
	 * A standalone item carries `''` here, which casts to `array( 0 )` and passes
	 * a naive `! empty()` — reporting every forum on the site as a group forum.
	 *
	 * @param array<string, mixed> $item Raw record.
	 * @return array<int, int>
	 */
	public static function group_ids( array $item ): array {
		$group = $item['group'] ?? null;

		// `group` is NOT a list of ids. `bp_rest_get_group()` returns `''` for a
		// standalone forum and a whole BP_Groups_Group OBJECT for a group forum.
		// Casting that object and mapping intval over it yields its properties —
		// id, creator_id, fragments of the created date — as though they were
		// group ids, which is what an earlier version produced: [7,1,1,2026,1].
		if ( empty( $group ) ) {
			return array();
		}

		if ( is_object( $group ) ) {
			return isset( $group->id ) ? array( (int) $group->id ) : array();
		}

		if ( is_array( $group ) ) {
			// An associative array is one group; a list is several.
			if ( isset( $group['id'] ) ) {
				return array( (int) $group['id'] );
			}

			$ids = array();
			foreach ( $group as $entry ) {
				if ( is_object( $entry ) && isset( $entry->id ) ) {
					$ids[] = (int) $entry->id;
				} elseif ( is_array( $entry ) && isset( $entry['id'] ) ) {
					$ids[] = (int) $entry['id'];
				} elseif ( is_scalar( $entry ) && (int) $entry > 0 ) {
					$ids[] = (int) $entry;
				}
			}

			return array_values( array_unique( $ids ) );
		}

		return is_scalar( $group ) && (int) $group > 0 ? array( (int) $group ) : array();
	}
}
