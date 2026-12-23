<?php
/**
 * Ability: buddyboss/manage-folder
 *
 * Create, rename, move and delete document folders.
 *
 * Folders nest, and BuddyBoss pushes a folder's privacy and group down to
 * everything inside it — documents and sub-folders alike. That makes moving or
 * re-privacying a folder a bulk operation on content the request never names:
 * changing one folder to `public` can expose every document beneath it.
 *
 * Deletion takes the whole subtree. The gate therefore counts the subtree rather
 * than the folder's direct children, because "this folder has 2 items" is a
 * reassuring and wrong thing to tell somebody whose two items are sub-folders
 * holding ninety documents.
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

final class Manage_Folder extends Ability_Definition {

	/**
	 * Depth ceiling for the subtree census, so a circular or pathological tree
	 * cannot turn one delete into unbounded traversal.
	 */
	private const MAX_DEPTH = 5;

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-folder',
			'slug_label'     => __( 'BuddyBoss Manage Document Folder', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-folder',
			'args'           => array(
				'label'               => __( 'Create, rename, move or delete a document folder', 'devxpert-mcp' ),
				'description'         => __( 'Manages the folders that hold documents. Folders NEST and push their privacy and group down to everything inside them, so setting a folder to public can expose every document beneath it in one call — including documents in sub-folders that this request never mentions. action=delete removes the folder and its ENTIRE subtree, and confirm_item_count must match the total number of documents and sub-folders underneath, not just the direct children. Albums for photos and videos are flat and handled by manage-album.', 'devxpert-mcp' ),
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
						'folder_id'          => array(
							'type'        => 'integer',
							'description' => 'Required for update and delete.',
						),
						'title'              => array(
							'type'        => 'string',
							'description' => 'Folder name. Required for create.',
						),
						'parent_id'          => array(
							'type'        => 'integer',
							'description' => 'Nest under this folder. 0 for top level. The parent\'s privacy and group then apply.',
						),
						'privacy'            => array(
							'type'        => 'string',
							'enum'        => array( 'public', 'loggedin', 'onlyme', 'friends', 'grouponly' ),
							'description' => 'Applies to everything inside the folder, not just the folder.',
						),
						'group_id'           => array(
							'type'        => 'integer',
							'description' => 'Work within this group.',
						),
						'user_id'            => array(
							'type'        => 'integer',
							'description' => 'list: whose folders to show. create: who owns the new folder.',
						),
						'confirm_item_count' => array(
							'type'        => 'integer',
							'description' => 'delete only. Must match the TOTAL number of documents and sub-folders in the whole subtree.',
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
			$action = (string) ( $input['action'] ?? '' );

			switch ( $action ) {
				case 'list':
					return $this->list_folders( $input );
				case 'create':
				case 'update':
					return $this->write( $action, $input );
				case 'delete':
					return $this->delete( $input );
			}

			return BuddyBoss_Guard::failure(
				__( 'action must be list, create, update or delete.', 'devxpert-mcp' ),
				'devxpert_invalid_action'
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * List folders.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function list_folders( array $input ): array {
		$params = array(
			'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
		);

		foreach ( array( 'user_id', 'group_id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$params[ $key ] = (int) $input[ $key ];
			}
		}

		if ( array_key_exists( 'parent_id', $input ) ) {
			$params['parent'] = (int) $input['parent_id'];
		}

		$response = BuddyBoss_Guard::dispatch( 'GET', 'document/folder', $params );
		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $folder ) {
			$rows[] = $this->shape( (array) $folder );
		}

		return BuddyBoss_Guard::success(
			array(
				'action'   => 'list',
				'folders'  => $rows,
				'returned' => count( $rows ),
				'total'    => BuddyBoss_Guard::total_from( $response ),
			)
		);
	}

	/**
	 * Create or update a folder.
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

		if ( array_key_exists( 'parent_id', $input ) ) {
			$params['parent'] = (int) $input['parent_id'];
		}

		foreach ( array( 'group_id', 'user_id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$params[ $key ] = (int) $input[ $key ];
			}
		}

		if ( 'create' === $action ) {
			if ( '' === $title ) {
				return BuddyBoss_Guard::failure(
					__( 'create needs a title.', 'devxpert-mcp' ),
					'devxpert_missing_title'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'POST', 'document/folder', $params )
			);
		} else {
			$folder_id = (int) ( $input['folder_id'] ?? 0 );

			if ( $folder_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'update needs folder_id.', 'devxpert-mcp' ),
					'devxpert_missing_folder_id'
				);
			}

			if ( empty( $params ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Nothing to update — pass title, parent_id or privacy.', 'devxpert-mcp' ),
					'devxpert_nothing_to_update'
				);
			}

			$params['id'] = $folder_id;

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'PUT', 'document/folder/' . $folder_id, $params )
			);
		}

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		$data = array(
			'action' => $action,
			'folder' => $this->shape( $raw ),
		);

		// A privacy change on a folder is a bulk operation on its contents, and
		// the request named none of them.
		if ( '' !== $privacy ) {
			$data['warnings'] = array(
				sprintf(
					/* translators: %s: the privacy value applied */
					__( 'Privacy "%s" now applies to every document and sub-folder inside this folder, including ones this request did not name.', 'devxpert-mcp' ),
					$privacy
				),
			);
		}

		return BuddyBoss_Guard::success( $data );
	}

	/**
	 * Delete a folder and everything beneath it.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function delete( array $input ): array {
		$folder_id = (int) ( $input['folder_id'] ?? 0 );

		if ( $folder_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'delete needs folder_id.', 'devxpert-mcp' ),
				'devxpert_missing_folder_id'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'GET', 'document/folder/' . $folder_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw   = (array) $envelope['data'];
		$raw   = isset( $raw[0] ) ? (array) $raw[0] : $raw;
		$title = isset( $raw['title'] ) ? wp_strip_all_tags( (string) $raw['title'] ) : '';

		$census = $this->subtree_census( $folder_id, 0 );
		$total  = $census['documents'] + $census['folders'];

		$submitted = array_key_exists( 'confirm_item_count', $input )
			? (int) $input['confirm_item_count']
			: -1;

		if ( $submitted !== $total ) {
			$submitted_text = -1 === $submitted
				? __( 'not provided', 'devxpert-mcp' )
				: (string) $submitted;

			return BuddyBoss_Guard::failure(
				sprintf(
					/* translators: 1: submitted, 2: total, 3: folder title, 4: documents, 5: sub-folders */
					__( 'confirm_item_count was %1$s but "%3$s" contains %2$d item(s) in total across its whole subtree — %4$d document(s) and %5$d sub-folder(s). All of them would be deleted. Nothing was changed.', 'devxpert-mcp' ),
					$submitted_text,
					$total,
					'' !== $title ? $title : __( '(untitled)', 'devxpert-mcp' ),
					$census['documents'],
					$census['folders']
				),
				'delete_guardrail_mismatch'
			);
		}

		$result = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'DELETE', 'document/folder/' . $folder_id )
		);

		if ( empty( $result['success'] ) ) {
			return $result;
		}

		return BuddyBoss_Guard::success(
			array(
				'deleted'           => true,
				'folder_id'         => $folder_id,
				'title'             => $title,
				'documents_deleted' => $census['documents'],
				'folders_deleted'   => $census['folders'],
				'note'              => __( 'The folder and everything beneath it are gone. This cannot be undone.', 'devxpert-mcp' ),
			)
		);
	}

	/**
	 * Count documents and sub-folders in the whole subtree.
	 *
	 * Recursive, because the direct-children count is the number that misleads:
	 * a folder holding two sub-folders looks like a two-item folder right up
	 * until it turns out to hold ninety documents.
	 *
	 * @param int $folder_id Folder to census.
	 * @param int $depth     Current depth.
	 * @return array{documents: int, folders: int}
	 */
	private function subtree_census( int $folder_id, int $depth ): array {
		$documents = 0;
		$folders   = 0;

		if ( $depth >= self::MAX_DEPTH ) {
			return array(
				'documents' => 0,
				'folders'   => 0,
			);
		}

		$doc_response = BuddyBoss_Guard::dispatch(
			'GET',
			'document',
			array(
				'folder_id' => $folder_id,
				'per_page'  => 1,
			)
		);

		$doc_envelope = BuddyBoss_Guard::to_envelope( $doc_response );

		if ( ! empty( $doc_envelope['success'] ) ) {
			$total     = BuddyBoss_Guard::total_from( $doc_response );
			$documents = null === $total ? count( (array) $doc_envelope['data'] ) : $total;
		}

		$child_envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'GET',
				'document/folder',
				array(
					'parent'   => $folder_id,
					'per_page' => 100,
				)
			)
		);

		if ( ! empty( $child_envelope['success'] ) ) {
			foreach ( (array) $child_envelope['data'] as $child ) {
				$child = (array) $child;
				$id    = isset( $child['id'] ) ? (int) $child['id'] : 0;

				if ( $id <= 0 ) {
					continue;
				}

				++$folders;

				$nested     = $this->subtree_census( $id, $depth + 1 );
				$documents += $nested['documents'];
				$folders   += $nested['folders'];
			}
		}

		return array(
			'documents' => $documents,
			'folders'   => $folders,
		);
	}

	/**
	 * Reduce one folder record.
	 *
	 * @param array<string, mixed> $folder Raw folder record.
	 * @return array<string, mixed>
	 */
	private function shape( array $folder ): array {
		return array(
			'folder_id' => isset( $folder['id'] ) ? (int) $folder['id'] : null,
			'title'     => isset( $folder['title'] ) ? wp_strip_all_tags( (string) $folder['title'] ) : null,
			'parent_id' => isset( $folder['parent'] ) ? (int) $folder['parent'] : 0,
			'user_id'   => isset( $folder['user_id'] ) ? (int) $folder['user_id'] : null,
			'group_id'  => isset( $folder['group_id'] ) ? (int) $folder['group_id'] : 0,
			'privacy'   => $folder['privacy'] ?? null,
			'date'      => $folder['date_created'] ?? null,
		);
	}
}
