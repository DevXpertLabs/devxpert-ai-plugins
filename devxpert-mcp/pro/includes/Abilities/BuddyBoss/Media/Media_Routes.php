<?php
/**
 * Route and shape mapping for the three media kinds.
 *
 * Photos, documents and videos are three separate BuddyBoss components sharing
 * one switch — `document` and `video` are force-synced to `media` on every
 * `bp_init` — but three separate REST bases. The READ abilities merge them
 * behind a `type` enum, because a read really is just an id and some filters;
 * the WRITES stay apart, because documents carry a parent folder that inherits
 * privacy and group, and `/media/move` exists only for photos.
 *
 * This holds the mapping so the merge happens in one place rather than in a
 * switch statement repeated across four abilities.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Media
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Media;

defined( 'ABSPATH' ) || exit;

final class Media_Routes {

	/**
	 * The three kinds and their REST bases.
	 *
	 * @var array<string, string>
	 */
	public const BASES = array(
		'photo'    => 'media',
		'document' => 'document',
		'video'    => 'video',
	);

	/**
	 * Container route per kind. Albums hold photos and videos; documents use
	 * folders, which are a different shape — they nest and inherit.
	 *
	 * @var array<string, string>
	 */
	public const CONTAINERS = array(
		'photo'    => 'media/albums',
		'video'    => 'media/albums',
		'document' => 'document/folder',
	);

	/**
	 * REST base for one kind, or null when the kind is unknown.
	 *
	 * @param string $type photo|document|video.
	 * @return string|null
	 */
	public static function base( string $type ): ?string {
		return self::BASES[ $type ] ?? null;
	}

	/**
	 * Reduce one media record to a common shape across all three kinds.
	 *
	 * The three controllers name their fields differently — a photo has
	 * `title`, a document has `title` and `type`, a video has `title` and
	 * `duration` — so a caller merging them would otherwise have to branch on
	 * kind to read the same conceptual field.
	 *
	 * @param array<string, mixed> $item Raw record.
	 * @param string               $type Which kind this is.
	 * @return array<string, mixed>
	 */
	public static function summarize( array $item, string $type ): array {
		return array(
			'id'        => isset( $item['id'] ) ? (int) $item['id'] : null,
			'type'      => $type,
			'title'     => isset( $item['title'] ) ? wp_strip_all_tags( (string) $item['title'] ) : null,
			'user_id'   => isset( $item['user_id'] ) ? (int) $item['user_id'] : null,
			'album_id'  => isset( $item['album_id'] ) ? (int) $item['album_id'] : null,
			'folder_id' => isset( $item['folder_id'] ) ? (int) $item['folder_id'] : null,
			'group_id'  => isset( $item['group_id'] ) ? (int) $item['group_id'] : null,
			'privacy'   => $item['privacy'] ?? null,
			'date'      => $item['date_created'] ?? null,
			'url'       => $item['download_url'] ?? ( $item['attachment_data']['full'] ?? null ),
		);
	}
}
