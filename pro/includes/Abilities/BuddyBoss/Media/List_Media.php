<?php
/**
 * Ability: buddyboss/list-media
 *
 * Photos, documents and videos, merged behind one `type`.
 *
 * Merged because a read across the three really is just an id and some filters,
 * and because "what has this member uploaded" is a question that does not
 * naturally split by kind. The writes are not merged — see `manage-media` and
 * `manage-document` — since documents carry a nesting parent that photos do not.
 *
 * All three depend on the `media` component. BuddyBoss force-syncs `document`
 * and `video` to it on every `bp_init`, so a site cannot have documents without
 * media, and an agent asking for documents on a media-disabled site would
 * otherwise get an opaque 404 rather than "that component is off".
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

final class List_Media extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-media',
			'slug_label'     => __( 'BuddyBoss List Media', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-media',
			'args'           => array(
				'label'               => __( 'List photos, documents or videos', 'devxpert-pro' ),
				'description'         => __( 'Lists uploaded media of one kind — photo, document or video — with ids, owners, privacy, and the album or folder they sit in. Filter by user_id, group_id, album_id or folder_id. All three kinds depend on the Media component: BuddyBoss keeps documents and videos switched together with photos, so none of them exist on a site with media turned off. Use get-media for one item, manage-media or manage-document to move things, and delete-media to remove them.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'type'      => array(
							'type'        => 'string',
							'enum'        => array( 'photo', 'document', 'video' ),
							'default'     => 'photo',
							'description' => 'Which kind of media to list.',
						),
						'search'    => array(
							'type'        => 'string',
							'description' => 'Match against titles.',
						),
						'user_id'   => array(
							'type'        => 'integer',
							'description' => 'Only items uploaded by this member.',
						),
						'group_id'  => array(
							'type'        => 'integer',
							'description' => 'Only items in this group.',
						),
						'album_id'  => array(
							'type'        => 'integer',
							'description' => 'Only items in this album (photos and videos).',
						),
						'folder_id' => array(
							'type'        => 'integer',
							'description' => 'Only items in this folder (documents).',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => 'Page number (1-indexed).',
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
		// Gated on `media`, not on the requested kind: documents and videos have
		// no component of their own to probe.
		$preflight = BuddyBoss_Guard::preflight( 'media' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$type = (string) ( $input['type'] ?? 'photo' );
			$base = Media_Routes::base( $type );

			if ( null === $base ) {
				return BuddyBoss_Guard::failure(
					__( 'type must be photo, document or video.', 'devxpert-pro' ),
					'devxpert_invalid_type'
				);
			}

			$params = array(
				'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
				'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
			);

			$search = trim( (string) ( $input['search'] ?? '' ) );
			if ( '' !== $search ) {
				$params['search'] = $search;
			}

			foreach ( array( 'user_id', 'group_id', 'album_id', 'folder_id' ) as $key ) {
				if ( ! empty( $input[ $key ] ) ) {
					$params[ $key ] = (int) $input[ $key ];
				}
			}

			$response = BuddyBoss_Guard::dispatch( 'GET', $base, $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows = array();
			foreach ( (array) $envelope['data'] as $item ) {
				$rows[] = Media_Routes::summarize( (array) $item, $type );
			}

			return BuddyBoss_Guard::success(
				array(
					'type'     => $type,
					'items'    => $rows,
					'returned' => count( $rows ),
					'total'    => BuddyBoss_Guard::total_from( $response ),
					'page'     => $params['page'],
					'per_page' => $params['per_page'],
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
