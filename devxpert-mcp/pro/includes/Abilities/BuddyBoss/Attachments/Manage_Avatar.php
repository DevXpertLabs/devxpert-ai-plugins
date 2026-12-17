<?php
/**
 * Ability: buddyboss/manage-avatar
 *
 * Read and remove member and group avatars and cover images.
 *
 * Four combinations behind one ability — member or group, avatar or cover —
 * because they are the same operation on four parallel routes with identical
 * parameters. That is the merge D17 is for.
 *
 * **Setting an image is not offered**, and the reason is the same as for media
 * uploads: BuddyBoss's avatar routes take a multipart file body, and there is no
 * way to supply one from a JSON ability call. The `get` and `delete` halves work
 * perfectly well, so the ability ships with those rather than with a `set` that
 * could only ever fail.
 *
 * Deleting an avatar is genuinely reversible in the way that matters — the
 * member or group falls back to the default image and a new one can be uploaded
 * — so it carries no confirmation gate. What it does carry is a note saying the
 * original file is gone, since "reset to default" and "restore the old picture"
 * are different things.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Attachments
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Attachments;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Avatar extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-avatar',
			'slug_label'     => __( 'BuddyBoss Manage Avatar', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-avatar',
			'args'           => array(
				'label'               => __( 'Read or remove a member or group avatar or cover image', 'devxpert-pro' ),
				'description'         => __( 'Reads or removes profile pictures and cover images, for either a member or a group. Uploading a NEW image is not possible here — BuddyBoss requires a multipart file upload that a JSON call cannot make, so images must be set through the site. action=get reports the current image and whether it is the default; action=delete removes it and falls back to the default. Deleting discards the original file: the member or group can upload a new picture, but the old one is not recoverable.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action', 'owner_type', 'object_id' ),
					'properties' => array(
						'action'     => array(
							'type'        => 'string',
							'enum'        => array( 'get', 'delete' ),
							'description' => 'get reads the current image; delete resets it to the default.',
						),
						'owner_type' => array(
							'type'        => 'string',
							'enum'        => array( 'member', 'group' ),
							'description' => 'Whether this image belongs to a member or a group.',
						),
						'object_id'  => array(
							'type'        => 'integer',
							'description' => 'The member id or group id.',
						),
						'image'      => array(
							'type'        => 'string',
							'enum'        => array( 'avatar', 'cover' ),
							'default'     => 'avatar',
							'description' => 'The profile picture, or the wide cover image behind it.',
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
						'sub_group' => 'attachments',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$action     = (string) ( $input['action'] ?? '' );
		$owner_type = (string) ( $input['owner_type'] ?? '' );
		$object_id  = (int) ( $input['object_id'] ?? 0 );
		$image      = (string) ( $input['image'] ?? 'avatar' );

		// A group avatar needs the groups component; a member avatar does not.
		$preflight = BuddyBoss_Guard::preflight( 'group' === $owner_type ? 'groups' : 'members' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			if ( ! in_array( $action, array( 'get', 'delete' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be get or delete. Uploading an image is not possible through this ability.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			if ( ! in_array( $owner_type, array( 'member', 'group' ), true ) || $object_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'owner_type must be member or group, and object_id is required.', 'devxpert-pro' ),
					'devxpert_missing_parameters'
				);
			}

			if ( ! in_array( $image, array( 'avatar', 'cover' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'image must be avatar or cover.', 'devxpert-pro' ),
					'devxpert_invalid_image'
				);
			}

			$route = $this->route( $owner_type, $object_id, $image );

			$envelope = BuddyBoss_Guard::to_envelope(
				'get' === $action
					? BuddyBoss_Guard::dispatch( 'GET', $route )
					: BuddyBoss_Guard::dispatch( 'DELETE', $route )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$data = array(
				'action'     => $action,
				'owner_type' => $owner_type,
				'object_id'  => $object_id,
				'image'      => $image,
				'urls'       => array(
					'full'  => $raw['full'] ?? null,
					'thumb' => $raw['thumb'] ?? null,
				),
			);

			if ( 'get' === $action ) {
				// Asked of BuddyPress, not read off the response. These routes
				// return ONLY `full` and `thumb` — there is no `is_default` field
				// on them at all, so reading one gave false for every member
				// including those with no picture, which is precisely the
				// confidently-wrong answer this suite tries not to produce.
				$data['is_default'] = ! $this->has_custom_image( $owner_type, $object_id, $image );
			} else {
				$data['note'] = __( 'Reset to the default image. The original file has been discarded and cannot be restored — a new one must be uploaded through the site.', 'devxpert-pro' );
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Whether a real image has been uploaded, as opposed to the default.
	 *
	 * Four helpers, one per combination, because BuddyPress keeps avatars and
	 * cover images in different places and members and groups in different
	 * tables. Returns false when the relevant helper is unavailable, which makes
	 * `is_default` true — the safer direction, since claiming a picture exists
	 * when none does is worse than the reverse.
	 *
	 * @param string $owner_type member|group.
	 * @param int    $object_id Target id.
	 * @param string $image     avatar|cover.
	 * @return bool
	 */
	private function has_custom_image( string $owner_type, int $object_id, string $image ): bool {
		if ( 'cover' === $image ) {
			if ( 'group' === $owner_type ) {
				return function_exists( 'bp_attachments_get_group_has_cover_image' )
					&& (bool) \bp_attachments_get_group_has_cover_image( $object_id );
			}

			return function_exists( 'bp_attachments_get_user_has_cover_image' )
				&& (bool) \bp_attachments_get_user_has_cover_image( $object_id );
		}

		if ( 'group' === $owner_type ) {
			return function_exists( 'bp_get_group_has_avatar' )
				&& (bool) \bp_get_group_has_avatar( $object_id );
		}

		return function_exists( 'bp_get_user_has_avatar' )
			&& (bool) \bp_get_user_has_avatar( $object_id );
	}

	/**
	 * Build the route for one of the four combinations.
	 *
	 * @param string $owner_type member|group.
	 * @param int    $object_id Target id.
	 * @param string $image     avatar|cover.
	 * @return string
	 */
	private function route( string $owner_type, int $object_id, string $image ): string {
		$base    = 'group' === $owner_type ? 'groups' : 'members';
		$segment = 'cover' === $image ? 'cover' : 'avatar';

		return $base . '/' . $object_id . '/' . $segment;
	}
}
