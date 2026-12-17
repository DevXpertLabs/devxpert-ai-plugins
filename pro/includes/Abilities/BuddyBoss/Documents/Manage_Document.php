<?php
/**
 * Ability: buddyboss/manage-document
 *
 * Organise documents: move them between folders, rename them, change privacy.
 *
 * Separate from `manage-media` because documents nest. A document lives in a
 * folder, folders have parents, and BuddyBoss propagates a folder's privacy and
 * group down to what it contains — so moving a document is not the same
 * operation as moving a photo between flat albums, even though both are "change
 * the container". Merging them would have produced one ability whose `album_id`
 * and `folder_id` meant different things depending on a `type` flag.
 *
 * The propagation is the part worth stating: moving a document into a folder can
 * change who can see it, without the caller touching privacy at all.
 *
 * As with photos, uploading is not possible here — it needs a multipart binary
 * upload to obtain attachment ids.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Documents
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Documents;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Document extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-document',
			'slug_label'     => __( 'BuddyBoss Manage Document', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-document',
			'args'           => array(
				'label'               => __( 'Move, rename or re-privacy a document', 'devxpert-pro' ),
				'description'         => __( 'Organises documents that already exist: moves them between folders, renames them, changes their privacy. IMPORTANT: folders propagate their privacy and group to what is inside them, so moving a document into a folder can change who can see it even if you do not touch the privacy field — check the destination folder with manage-folder first. Uploading new files is not possible here; it needs a binary upload the site performs itself. Photos and videos are handled by manage-media, which uses flat albums instead of nesting folders.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'document_id' ),
					'properties' => array(
						'document_id' => array(
							'type'        => 'integer',
							'description' => 'The document. See list-media with type=document.',
						),
						'title'       => array(
							'type'        => 'string',
							'description' => 'Rename the document.',
						),
						'folder_id'   => array(
							'type'        => 'integer',
							'description' => 'Move into this folder. 0 moves it to the top level. The folder\'s privacy and group then apply.',
						),
						'privacy'     => array(
							'type'        => 'string',
							'enum'        => array( 'public', 'loggedin', 'onlyme', 'friends', 'grouponly' ),
							'description' => 'Who can see it. A containing folder can override this.',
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
						'sub_group' => 'documents',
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
			$document_id = (int) ( $input['document_id'] ?? 0 );

			if ( $document_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'document_id is required.', 'devxpert-pro' ),
					'devxpert_missing_document_id'
				);
			}

			$params = array( 'id' => $document_id );

			$title = (string) ( $input['title'] ?? '' );
			if ( '' !== $title ) {
				$params['title'] = $title;
			}

			$privacy = (string) ( $input['privacy'] ?? '' );
			if ( '' !== $privacy ) {
				$params['privacy'] = $privacy;
			}

			$moving = array_key_exists( 'folder_id', $input );
			if ( $moving ) {
				$params['folder_id'] = (int) $input['folder_id'];
			}

			if ( count( $params ) <= 1 ) {
				return BuddyBoss_Guard::failure(
					__( 'Nothing to change — pass title, folder_id or privacy.', 'devxpert-pro' ),
					'devxpert_nothing_to_update'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'PUT', 'document/' . $document_id, $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$data = array(
				'document' => array(
					'id'        => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'title'     => isset( $raw['title'] ) ? wp_strip_all_tags( (string) $raw['title'] ) : null,
					'folder_id' => isset( $raw['folder_id'] ) ? (int) $raw['folder_id'] : 0,
					'group_id'  => isset( $raw['group_id'] ) ? (int) $raw['group_id'] : 0,
					'privacy'   => $raw['privacy'] ?? null,
					'url'       => $raw['download_url'] ?? null,
				),
			);

			// The privacy that is now in force may not be the one requested, and
			// a caller who set `onlyme` and landed in a public folder needs to be
			// told rather than reassured.
			if ( $moving && ! empty( $raw['folder_id'] ) ) {
				$data['warnings'] = array(
					sprintf(
						/* translators: 1: folder id, 2: the resulting privacy */
						__( 'This document now sits in folder %1$d and takes its privacy and group from it. Its effective privacy is "%2$s" — check that against what you intended.', 'devxpert-pro' ),
						(int) $raw['folder_id'],
						(string) ( $raw['privacy'] ?? 'unknown' )
					),
				);
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
