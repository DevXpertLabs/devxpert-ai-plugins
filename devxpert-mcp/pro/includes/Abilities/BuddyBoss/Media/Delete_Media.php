<?php
/**
 * Ability: buddyboss/delete-media. Destructive tier.
 *
 * Deletes photos, documents or videos permanently — no trash, no undo, and the
 * underlying file goes with the record.
 *
 * Uses D18's bulk tier: `confirm_count` must equal the number of ids submitted,
 * compared with strict `!==`. The strictness matters more than it looks. A
 * missing parameter casts to 0, and a loose comparison would let an omitted
 * confirmation satisfy a zero-length list — technically harmless, but it
 * establishes that the gate can be passed without being read, which is precisely
 * how the habit forms that makes it useless on the call that matters.
 *
 * Deleting media a member uploaded also removes it from any activity item that
 * displayed it, leaving that post with a gap. Worth knowing before tidying up
 * somebody's photos.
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

final class Delete_Media extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-media',
			'slug_label'     => __( 'BuddyBoss Delete Media', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/delete-media',
			'args'           => array(
				'label'               => __( 'Permanently delete photos, documents or videos', 'devxpert-pro' ),
				'description'         => __( 'DESTRUCTIVE AND PERMANENT. Deletes media items and their underlying files — there is no trash. confirm_count must exactly equal the number of ids you pass, which is how a mistyped or over-broad list gets caught before it runs. Deleting media that appeared in an activity post also removes it from that post, leaving a gap where the image was. To hide media instead, use manage-media to set privacy to onlyme.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'media_ids', 'confirm_count' ),
					'properties' => array(
						'media_ids'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'The items to delete.',
						),
						'type'          => array(
							'type'        => 'string',
							'enum'        => array( 'photo', 'document', 'video' ),
							'default'     => 'photo',
							'description' => 'Which kind these ids are. The three are numbered separately.',
						),
						'confirm_count' => array(
							'type'        => 'integer',
							'description' => 'Must exactly equal the number of media_ids.',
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
						'sub_group' => 'media-destructive',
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
			$type = (string) ( $input['type'] ?? 'photo' );
			$base = Media_Routes::base( $type );

			if ( null === $base ) {
				return BuddyBoss_Guard::failure(
					__( 'type must be photo, document or video.', 'devxpert-pro' ),
					'devxpert_invalid_type'
				);
			}

			$ids = array_values(
				array_unique(
					array_filter(
						array_map( 'intval', (array) ( $input['media_ids'] ?? array() ) )
					)
				)
			);

			if ( empty( $ids ) ) {
				return BuddyBoss_Guard::failure(
					__( 'media_ids is required and must contain at least one id.', 'devxpert-pro' ),
					'devxpert_missing_media_ids'
				);
			}

			// Strict comparison, and against the DEDUPLICATED list: if a caller
			// passed the same id twice, the count they believed they were
			// confirming is not the number of things that will be deleted.
			$submitted = array_key_exists( 'confirm_count', $input )
				? (int) $input['confirm_count']
				: -1;

			if ( count( $ids ) !== $submitted ) {
				$submitted_text = -1 === $submitted
					? __( 'not provided', 'devxpert-pro' )
					: (string) $submitted;

				return BuddyBoss_Guard::failure(
					sprintf(
						/* translators: 1: what was submitted, 2: number of distinct ids */
						__( 'confirm_count was %1$s but %2$d distinct media id(s) were supplied. Nothing was deleted. If you passed the same id more than once, the duplicates were collapsed — %2$d is the number of items that would actually be destroyed.', 'devxpert-pro' ),
						$submitted_text,
						count( $ids )
					),
					'delete_guardrail_mismatch'
				);
			}

			$deleted = array();
			$failed  = array();

			foreach ( $ids as $id ) {
				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'DELETE', $base . '/' . $id )
				);

				if ( empty( $envelope['success'] ) ) {
					$failed[] = array(
						'media_id' => $id,
						'reason'   => $envelope['message'] ?? null,
					);
					continue;
				}

				$deleted[] = $id;
			}

			return BuddyBoss_Guard::success(
				array(
					'type'          => $type,
					'deleted'       => $deleted,
					'deleted_count' => count( $deleted ),
					'failed'        => $failed,
					// Reported per id rather than as one boolean: a partial
					// deletion the caller cannot see is worse than a clean
					// failure, because a retry would then delete twice as much.
					'note'          => empty( $failed )
						? __( 'All items were deleted, along with their files. This cannot be undone.', 'devxpert-pro' )
						: __( 'Some items were deleted and some were not. Only the ids under `failed` still exist — do not re-run with the original list.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
