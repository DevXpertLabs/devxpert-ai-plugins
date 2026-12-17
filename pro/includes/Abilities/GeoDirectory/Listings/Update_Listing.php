<?php
/**
 * Ability: geodirectory/update-listing
 *
 * Dispatches to `POST /wp-json/geodir/v2/{rest_base}/{id}`.
 *
 * Partial update: only keys the caller actually supplies are forwarded, so an
 * omitted field is left alone rather than blanked.
 *
 * **The image footgun.** `GeoDir_Post_Data::save_files()` treats an empty
 * `post_images` value as "delete every image on this listing" rather than as
 * "no change". An agent doing a routine field update that happens to include an
 * empty `post_images` would silently destroy the listing's photos, with no
 * error and nothing in the response to indicate it happened. This ability
 * therefore refuses an empty `post_images` unless the caller opts in through
 * `clear_images`, which makes the destruction explicit and intentional.
 *
 * Note also that the read and write shapes for images differ: get-listing
 * returns image OBJECTS (id, title, src, thumbnail…), but the write side wants
 * a delimited STRING, `{url}|{id}|{title}|{caption}`, with multiple images
 * joined by `::`. Round-tripping a read response straight back into an update
 * does not work.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Listings
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Listings;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Update_Listing extends Ability_Definition {

	/**
	 * DB-side names callers reach for, mapped to the REST schema's names.
	 *
	 * @var array<string, string>
	 */
	private const FIELD_ALIASES = array(
		'post_title'   => 'title',
		'post_content' => 'content',
	);

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'update-listing',
			'slug_label'     => __( 'GeoDirectory Update Listing', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/update-listing',
			'args'           => array(
				'label'               => __( 'Update a GeoDirectory listing', 'devxpert-pro' ),
				'description'         => __( 'Update an existing listing. Only the keys you supply are changed; omitted fields are left as-is. Pass site-defined custom fields in the `fields` object keyed by each field\'s `name` (htmlvar_name) — call geodirectory/list-listing-fields to see them. Note that images are write-as-string, read-as-object, so you cannot feed a get-listing response straight back in.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'            => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Listing (post) id to update.',
						),
						'post_type'     => array(
							'type'        => 'string',
							'description' => 'Listing type. Derived from the listing itself when omitted, which is what you want on a multi-directory site.',
						),
						'title'         => array(
							'type'        => 'string',
							'description' => 'New title. (`post_title` accepted as an alias.)',
						),
						'content'       => array(
							'type'        => 'string',
							'description' => 'New description/body. (`post_content` accepted as an alias.)',
						),
						'status'        => array(
							'type'        => 'string',
							'description' => 'New post status. Publishing requires publish_posts.',
						),
						'author'        => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'New owner user id. Requires edit_others_posts.',
						),
						'post_category' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Replacement category term ids. This REPLACES the existing categories rather than adding to them.',
						),
						'post_tags'     => array(
							'type'        => 'string',
							'description' => 'Replacement comma-separated tag names.',
						),
						'street'        => array(
							'type'        => 'string',
							'description' => 'Street address. There is no `address` parameter — the address field is exploded into parts.',
						),
						'city'          => array(
							'type'        => 'string',
							'description' => 'City.',
						),
						'region'        => array(
							'type'        => 'string',
							'description' => 'Region/state.',
						),
						'country'       => array(
							'type'        => 'string',
							'description' => 'Country.',
						),
						'zip'           => array(
							'type'        => 'string',
							'description' => 'Postal code.',
						),
						'latitude'      => array(
							'type'        => 'number',
							'minimum'     => -90,
							'maximum'     => 90,
							'description' => 'Latitude.',
						),
						'longitude'     => array(
							'type'        => 'number',
							'minimum'     => -180,
							'maximum'     => 180,
							'description' => 'Longitude.',
						),
						'clear_images'  => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Set true ONLY to intentionally delete every image on this listing. Required to send an empty post_images value, because GeoDirectory treats an empty value as "delete all images" rather than "no change".',
						),
						'fields'        => array(
							'type'        => 'object',
							'description' => 'Site-defined custom fields to change, keyed by each field\'s `name` (htmlvar_name). Only the keys present are updated.',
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
						'sub_group' => 'listings',
						'tab_group' => GeoDirectory_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = GeoDirectory_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive listing id is required.', 'devxpert-pro' ),
					'error_code' => 'geodirectory_invalid_listing_id',
				);
			}

			// Derive the type from the post itself rather than defaulting — on a
			// multi-directory site the default would target the wrong route.
			if ( '' === trim( (string) ( $input['post_type'] ?? '' ) ) ) {
				$actual = (string) get_post_type( $id );
				if ( GeoDirectory_Guard::is_post_type( $actual ) ) {
					$input['post_type'] = $actual;
				}
			}

			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			foreach ( self::FIELD_ALIASES as $alias => $canonical ) {
				if ( isset( $input[ $alias ] ) && ! isset( $input[ $canonical ] ) ) {
					$input[ $canonical ] = $input[ $alias ];
				}
			}

			$params = array();

			// Partial update: presence, not truthiness, decides what is sent —
			// an intentional empty string must still be able to clear a text
			// field. `post_images` is the one exception, handled below.
			foreach ( array( 'title', 'content', 'status', 'street', 'city', 'region', 'country', 'zip', 'post_tags' ) as $key ) {
				if ( array_key_exists( $key, $input ) ) {
					$params[ $key ] = (string) $input[ $key ];
				}
			}

			if ( ! empty( $input['author'] ) ) {
				$params['author'] = (int) $input['author'];
			}

			if ( array_key_exists( 'post_category', $input ) && is_array( $input['post_category'] ) ) {
				$params['post_category'] = array_values( array_map( 'intval', $input['post_category'] ) );
			}

			foreach ( array( 'latitude', 'longitude' ) as $coord ) {
				if ( ! array_key_exists( $coord, $input ) || '' === $input[ $coord ] ) {
					continue;
				}
				if ( ! is_numeric( $input[ $coord ] ) ) {
					return array(
						'success'    => false,
						'message'    => sprintf(
							/* translators: %s: parameter name */
							__( '%s must be numeric.', 'devxpert-pro' ),
							$coord
						),
						'error_code' => 'geodirectory_invalid_coordinate',
					);
				}
				// GeoDirectory declares these as `type: string` in its REST
				// schema even though they hold numbers, so a float is rejected
				// as an invalid parameter. Validate numerically (the value
				// reaches an unescaped SQL expression), then send as a string.
				$params[ $coord ] = (string) $input[ $coord ];
			}

			list( $params, $error ) = GeoDirectory_Guard::merge_custom_fields( $params, $input['fields'] ?? array() );
			if ( null !== $error ) {
				return $error;
			}

			$error = $this->guard_images( $params, ! empty( $input['clear_images'] ) );
			if ( null !== $error ) {
				return $error;
			}

			if ( empty( $params ) ) {
				return array(
					'success'    => false,
					'message'    => __( 'Nothing to update — supply at least one field to change.', 'devxpert-pro' ),
					'error_code' => 'geodirectory_empty_payload',
				);
			}

			$envelope = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest(
					'POST',
					GeoDirectory_Guard::post_type_rest_base( $post_type ) . '/' . $id,
					$params
				)
			);

			if ( ! empty( $envelope['success'] ) ) {
				$envelope['data'] = array(
					'post_type' => $post_type,
					'listing'   => $envelope['data'],
				);
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Refuse an empty `post_images` unless the caller explicitly opted in.
	 *
	 * GeoDirectory reads an empty value as "delete every image", so without
	 * this an incidental empty string wipes a listing's photos silently. The
	 * key is dropped from the payload when it is empty and not confirmed, which
	 * keeps the rest of the update working.
	 *
	 * @param array<string, mixed> $params       Payload, modified in place.
	 * @param bool                 $clear_images Whether the caller opted in.
	 * @return array<string, mixed>|null Error envelope, or null to proceed.
	 */
	private function guard_images( array &$params, bool $clear_images ): ?array {
		if ( ! array_key_exists( 'post_images', $params ) ) {
			return null;
		}

		$value      = $params['post_images'];
		$is_emptied = is_array( $value ) ? array() === $value : '' === trim( (string) $value );

		if ( ! $is_emptied || $clear_images ) {
			return null;
		}

		unset( $params['post_images'] );

		return array(
			'success'    => false,
			'message'    => __( 'An empty `post_images` value deletes every image on this listing rather than leaving them unchanged. Omit post_images to keep the existing images, or pass clear_images: true to confirm you intend to delete them all.', 'devxpert-pro' ),
			'error_code' => 'geodirectory_image_wipe_unconfirmed',
		);
	}
}
