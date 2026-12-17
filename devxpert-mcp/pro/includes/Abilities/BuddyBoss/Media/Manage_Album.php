<?php
/**
 * Ability: buddyboss/manage-album
 *
 * Create, rename and delete photo/video albums.
 *
 * Albums are FLAT — they hold media and do not nest — which is the difference
 * that keeps this apart from `manage-folder`. A folder has a parent, and
 * BuddyBoss propagates a folder's privacy and group to what is inside it; an
 * album does neither. The two would need the same parameters with different
 * meanings, which is exactly the merge that produces a confusing tool.
 *
 * Album deletion takes the media inside it, so the delete path reports how many
 * items that is rather than treating an album as an empty container.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Media
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Media;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Album extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-album',
			'slug_label'     => __( 'BuddyBoss Manage Album', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-album',
			'args'           => array(
				'label'               => __( 'Create, rename, list or delete photo albums', 'devxpert-pro' ),
				'description'         => __( 'Manages the albums that hold photos and videos. Albums are flat — they contain media but not other albums — which is why documents use folders and manage-folder instead. action=list shows the albums, create and update manage one, and delete removes an album ALONG WITH the media inside it, so the delete path requires confirm_item_count to match how many items that is. Pass group_id to work with a group\'s albums rather than a member\'s.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'             => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'create', 'update', 'delete' ),
							'description' => 'What to do.',
						),
						'album_id'           => array(
							'type'        => 'integer',
							'description' => 'Required for update and delete.',
						),
						'title'              => array(
							'type'        => 'string',
							'description' => 'Album name. Required for create.',
						),
						'privacy'            => array(
							'type'        => 'string',
							'enum'        => array( 'public', 'loggedin', 'onlyme', 'friends', 'grouponly' ),
							'description' => 'Who can see the album.',
						),
						'group_id'           => array(
							'type'        => 'integer',
							'description' => 'Work within this group.',
						),
						'user_id'            => array(
							'type'        => 'integer',
							'description' => 'list: whose albums to show. create: who owns the new album.',
						),
						'confirm_item_count' => array(
							'type'        => 'integer',
							'description' => 'delete only. Must match the number of media items in the album, all of which are deleted with it.',
						),
						'per_page'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'list only.',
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
						'sub_group' => 'media',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'media' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$action = (string) ( $input['action'] ?? '' );

			switch ( $action ) {
				case 'list':
					return $this->list_albums( $input );
				case 'create':
				case 'update':
					return $this->write( $action, $input );
				case 'delete':
					return $this->delete( $input );
			}

			return BuddyBoss_Guard::failure(
				__( 'action must be list, create, update or delete.', 'devxpert-pro' ),
				'devxpert_invalid_action'
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * List albums.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function list_albums( array $input ): array {
		$params = array(
			'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
		);

		foreach ( array( 'user_id', 'group_id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$params[ $key ] = (int) $input[ $key ];
			}
		}

		$response = BuddyBoss_Guard::dispatch( 'GET', 'media/albums', $params );
		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $album ) {
			$album  = (array) $album;
			$rows[] = array(
				'album_id'   => isset( $album['id'] ) ? (int) $album['id'] : null,
				'title'      => isset( $album['title'] ) ? wp_strip_all_tags( (string) $album['title'] ) : null,
				'user_id'    => isset( $album['user_id'] ) ? (int) $album['user_id'] : null,
				'group_id'   => isset( $album['group_id'] ) ? (int) $album['group_id'] : null,
				'privacy'    => $album['privacy'] ?? null,
				'item_count' => isset( $album['media']['total'] ) ? (int) $album['media']['total'] : null,
				'date'       => $album['date_created'] ?? null,
			);
		}

		return BuddyBoss_Guard::success(
			array(
				'action'   => 'list',
				'albums'   => $rows,
				'returned' => count( $rows ),
				'total'    => BuddyBoss_Guard::total_from( $response ),
			)
		);
	}

	/**
	 * Create or rename an album.
	 *
	 * @param string               $action create|update.
	 * @param array<string, mixed> $input  Ability input.
	 * @return array<string, mixed>
	 */
	private function write( string $action, array $input ): array {
		$params = array();

		$title = (string) ( $input['title'] ?? '' );
		if ( '' !== $title ) {
			$params['title'] = $title;
		}

		$privacy = (string) ( $input['privacy'] ?? '' );
		if ( '' !== $privacy ) {
			$params['privacy'] = $privacy;
		}

		foreach ( array( 'group_id', 'user_id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$params[ $key ] = (int) $input[ $key ];
			}
		}

		if ( 'create' === $action ) {
			if ( '' === $title ) {
				return BuddyBoss_Guard::failure(
					__( 'create needs a title.', 'devxpert-pro' ),
					'devxpert_missing_title'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'POST', 'media/albums', $params )
			);
		} else {
			$album_id = (int) ( $input['album_id'] ?? 0 );

			if ( $album_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'update needs album_id.', 'devxpert-pro' ),
					'devxpert_missing_album_id'
				);
			}

			if ( empty( $params ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Nothing to update — pass title or privacy.', 'devxpert-pro' ),
					'devxpert_nothing_to_update'
				);
			}

			$params['id'] = $album_id;

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'PUT', 'media/albums/' . $album_id, $params )
			);
		}

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw = $this->unwrap( $envelope['data'] );

		return BuddyBoss_Guard::success(
			array(
				'action' => $action,
				'album'  => array(
					'album_id' => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'title'    => isset( $raw['title'] ) ? wp_strip_all_tags( (string) $raw['title'] ) : null,
					'privacy'  => $raw['privacy'] ?? null,
					'group_id' => isset( $raw['group_id'] ) ? (int) $raw['group_id'] : null,
				),
			)
		);
	}

	/**
	 * Delete an album and the media in it.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function delete( array $input ): array {
		$album_id = (int) ( $input['album_id'] ?? 0 );

		if ( $album_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'delete needs album_id.', 'devxpert-pro' ),
				'devxpert_missing_album_id'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'GET', 'media/albums/' . $album_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw   = $this->unwrap( $envelope['data'] );
		$title = isset( $raw['title'] ) ? wp_strip_all_tags( (string) $raw['title'] ) : '';

		// Counted from the media route rather than read off the album record:
		// the album's own count is a rendering convenience and is not always
		// populated, and a gate quoting a missing number is not a gate.
		$count = $this->item_count( $album_id );

		$submitted = array_key_exists( 'confirm_item_count', $input )
			? (int) $input['confirm_item_count']
			: -1;

		if ( $submitted !== $count ) {
			$submitted_text = -1 === $submitted
				? __( 'not provided', 'devxpert-pro' )
				: (string) $submitted;

			return BuddyBoss_Guard::failure(
				sprintf(
					/* translators: 1: what was submitted, 2: real count, 3: album title */
					__( 'confirm_item_count was %1$s but the album "%3$s" holds %2$d item(s), all of which would be deleted with it. Nothing was changed.', 'devxpert-pro' ),
					$submitted_text,
					$count,
					'' !== $title ? $title : __( '(untitled)', 'devxpert-pro' )
				),
				'delete_guardrail_mismatch'
			);
		}

		$result = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'DELETE', 'media/albums/' . $album_id )
		);

		if ( empty( $result['success'] ) ) {
			return $result;
		}

		return BuddyBoss_Guard::success(
			array(
				'deleted'       => true,
				'album_id'      => $album_id,
				'title'         => $title,
				'items_deleted' => $count,
				'note'          => __( 'The album and the media inside it are gone. This cannot be undone.', 'devxpert-pro' ),
			)
		);
	}

	/**
	 * Pull the album record out of whichever envelope BuddyBoss used.
	 *
	 * The albums controller does not answer consistently: `get_item` returns the
	 * album directly, while `create_item` and `update_item` wrap it under an
	 * `album` key. Reading only the bare shape — as the first version did —
	 * returns an all-null album after a successful create, which looks exactly
	 * like a write that silently failed.
	 *
	 * @param mixed $data Raw response data.
	 * @return array<string, mixed>
	 */
	private function unwrap( $data ): array {
		$data = (array) $data;

		if ( isset( $data['album'] ) ) {
			return (array) $data['album'];
		}

		if ( isset( $data['albums'][0] ) ) {
			return (array) $data['albums'][0];
		}

		return isset( $data[0] ) ? (array) $data[0] : $data;
	}

	/**
	 * How many media items sit in one album.
	 *
	 * @param int $album_id Album id.
	 * @return int
	 */
	private function item_count( int $album_id ): int {
		$response = BuddyBoss_Guard::dispatch(
			'GET',
			'media',
			array(
				'album_id' => $album_id,
				'per_page' => 1,
			)
		);

		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return 0;
		}

		$total = BuddyBoss_Guard::total_from( $response );

		return null === $total ? count( (array) $envelope['data'] ) : $total;
	}
}
