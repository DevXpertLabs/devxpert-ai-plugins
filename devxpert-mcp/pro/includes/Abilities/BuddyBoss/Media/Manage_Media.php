<?php
/**
 * Ability: buddyboss/manage-media
 *
 * Organise existing photos and videos: move them between albums, change their
 * privacy, rename them.
 *
 * **This cannot upload.** `POST /media` requires `upload_ids` — attachment ids
 * produced by a prior binary upload through BuddyBoss's own upload endpoint,
 * which takes multipart form data and cannot be driven from a JSON ability
 * call. Rather than ship a `create` that always fails on a missing parameter
 * nobody can supply, uploading is absent and said to be absent.
 *
 * Photos and videos share this ability because they share the album model.
 * Documents do not — they nest in folders that inherit privacy and group from
 * their parent — so they have `manage-document` of their own. That split was
 * made against the source rather than assumed: `/media/move` is registered only
 * on the media details controller, while the document and video detail
 * controllers register one route each.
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

final class Manage_Media extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-media',
			'slug_label'     => __( 'BuddyBoss Manage Media', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-media',
			'args'           => array(
				'label'               => __( 'Move, rename or re-privacy a photo or video', 'devxpert-pro' ),
				'description'         => __( 'Organises photos and videos that already exist: moves them between albums, changes their privacy, or renames them. This CANNOT upload — BuddyBoss requires attachment ids from a binary multipart upload that a JSON call cannot perform, so new files must be added through the site itself. Documents are handled by manage-document instead, because they nest in folders that inherit privacy rather than sitting in flat albums. Changing privacy to public makes an item visible beyond the community unless it belongs to a group, in which case the group still governs.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'media_id' ),
					'properties' => array(
						'media_id' => array(
							'type'        => 'integer',
							'description' => 'The item to change. See list-media.',
						),
						'type'     => array(
							'type'        => 'string',
							'enum'        => array( 'photo', 'video' ),
							'default'     => 'photo',
							'description' => 'Photos and videos only. Use manage-document for documents.',
						),
						'title'    => array(
							'type'        => 'string',
							'description' => 'Rename the item.',
						),
						'album_id' => array(
							'type'        => 'integer',
							'description' => 'Move into this album. 0 removes it from any album.',
						),
						'privacy'  => array(
							'type'        => 'string',
							'enum'        => array( 'public', 'loggedin', 'onlyme', 'friends', 'grouponly' ),
							'description' => 'Who can see it. Overridden by the group when the item belongs to one.',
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
			$media_id = (int) ( $input['media_id'] ?? 0 );
			$type     = (string) ( $input['type'] ?? 'photo' );

			if ( $media_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'media_id is required.', 'devxpert-pro' ),
					'devxpert_missing_media_id'
				);
			}

			if ( ! in_array( $type, array( 'photo', 'video' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'type must be photo or video. Documents are handled by manage-document, which understands folders.', 'devxpert-pro' ),
					'devxpert_invalid_type'
				);
			}

			$base   = Media_Routes::base( $type );
			$params = array( 'id' => $media_id );

			$title = (string) ( $input['title'] ?? '' );
			if ( '' !== $title ) {
				$params['title'] = $title;
			}

			$privacy = (string) ( $input['privacy'] ?? '' );
			if ( '' !== $privacy ) {
				$params['privacy'] = $privacy;
			}

			// array_key_exists: album_id 0 means "take it out of its album", which
			// is a real instruction and not an absent one.
			if ( array_key_exists( 'album_id', $input ) ) {
				$params['album_id'] = (int) $input['album_id'];
			}

			if ( count( $params ) <= 1 ) {
				return BuddyBoss_Guard::failure(
					__( 'Nothing to change — pass title, album_id or privacy. Uploading new files is not possible here.', 'devxpert-pro' ),
					'devxpert_nothing_to_update'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'PUT', $base . '/' . $media_id, $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw  = (array) $envelope['data'];
			$raw  = isset( $raw[0] ) ? (array) $raw[0] : $raw;
			$item = Media_Routes::summarize( $raw, $type );

			$data = array( 'item' => $item );

			if ( 'public' === $privacy && empty( $item['group_id'] ) ) {
				$data['warnings'] = array(
					__( 'This item is now public: it is visible to anyone who can reach its URL, including people who are not members of the community.', 'devxpert-pro' ),
				);
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
