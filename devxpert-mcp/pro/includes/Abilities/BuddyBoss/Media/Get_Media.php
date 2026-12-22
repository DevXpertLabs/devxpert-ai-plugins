<?php
/**
 * Ability: buddyboss/get-media
 *
 * One photo, document or video.
 *
 * Returns the item's own record plus the privacy context a decision about it
 * usually turns on. `privacy` alone is not the whole story: an item inside a
 * group inherits the group's visibility regardless of what its own field says,
 * so reporting `privacy: public` for a photo in a hidden group would be
 * literally true and practically wrong.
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

final class Get_Media extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-media',
			'slug_label'     => __( 'BuddyBoss Get Media', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-media',
			'args'           => array(
				'label'               => __( 'Get one photo, document or video', 'devxpert-mcp' ),
				'description'         => __( 'Returns a single media item with its owner, privacy, container and URL. Note that an item inside a group takes the group\'s visibility whatever its own privacy field says, so this reports the group alongside the privacy value rather than letting "public" be read at face value. Pass the same type you would to list-media.', 'devxpert-mcp' ),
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
							'description' => 'The item. See list-media.',
						),
						'type'     => array(
							'type'        => 'string',
							'enum'        => array( 'photo', 'document', 'video' ),
							'default'     => 'photo',
							'description' => 'Which kind media_id refers to. The three are numbered separately, so the wrong kind finds either nothing or the wrong item.',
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
			$base     = Media_Routes::base( $type );

			if ( $media_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'media_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_media_id'
				);
			}

			if ( null === $base ) {
				return BuddyBoss_Guard::failure(
					__( 'type must be photo, document or video.', 'devxpert-mcp' ),
					'devxpert_invalid_type'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', $base . '/' . $media_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw  = (array) $envelope['data'];
			$raw  = isset( $raw[0] ) ? (array) $raw[0] : $raw;
			$item = Media_Routes::summarize( $raw, $type );

			$data = array( 'item' => $item );

			// An item in a group is as visible as the group, not as its own
			// privacy field claims. Saying so here stops "public" being read as
			// "on the open web".
			if ( ! empty( $item['group_id'] ) ) {
				$data['effective_visibility'] = array(
					'governed_by' => 'group',
					'group_id'    => $item['group_id'],
					'note'        => __( 'This item belongs to a group, so the group\'s privacy governs who can see it regardless of the privacy value above.', 'devxpert-mcp' ),
				);
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
