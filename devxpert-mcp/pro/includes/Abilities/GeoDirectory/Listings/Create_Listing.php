<?php
/**
 * Ability: geodirectory/create-listing
 *
 * Dispatches to `POST /wp-json/geodir/v2/{rest_base}`.
 *
 * Three GeoDirectory-specific traps this ability absorbs, all of which produce
 * confusing failures if a caller hits the REST route directly:
 *
 *  1. **Custom fields are flat, not nested.** The controller does
 *     `(object) $request->get_params()` and hands everything to
 *     `wp_insert_post()`, where `GeoDir_Post_Data::save_post()` picks each
 *     field out by `htmlvar_name`. So the ability's `fields` object is
 *     flattened up into the request rather than passed through.
 *
 *  2. **The schema renames two fields and explodes a third.** The DB stores
 *     `post_title` / `post_content`, but the REST schema exposes them as
 *     `title` / `content`. The single `address` field is exploded into
 *     `street`, `city`, `region`, `country`, `zip`, `latitude`, `longitude`,
 *     `mapview` — there is no `address` parameter at all. Callers naturally
 *     reach for the DB names, so both spellings are accepted here and
 *     normalized to what the route actually wants.
 *
 *  3. **Requiredness is site-defined.** `title`, `content`, `post_category`
 *     and `street` are required on a default install, but a site can change
 *     that, and can add its own required fields. This ability does not
 *     hardcode a required list — it lets the route enforce its own and
 *     surfaces the resulting message, pointing at list-listing-fields.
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

final class Create_Listing extends Ability_Definition {

	/**
	 * DB-side names callers reach for, mapped to the names the REST schema
	 * actually registers. Accepting both spellings costs nothing and removes
	 * the single most likely cause of a silently-ignored value.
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
			'slug'           => 'create-listing',
			'slug_label'     => __( 'GeoDirectory Create Listing', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/create-listing',
			'args'           => array(
				'label'               => __( 'Create a GeoDirectory listing', 'devxpert-mcp' ),
				'description'         => __( 'Create a new directory listing. CALL geodirectory/list-listing-fields FIRST: which fields exist, and which are required, is defined per-site and per-listing-type, so the accepted keys cannot be known in advance. Pass site-defined custom fields in the `fields` object keyed by each field\'s `name` (its htmlvar_name). On a default install title, content, post_category and street are required.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'     => array(
							'type'        => 'string',
							'description' => 'Listing type, e.g. `gd_place`. Defaults to the site default. See get-directory-overview.',
						),
						'title'         => array(
							'type'        => 'string',
							'description' => 'Listing title. Required on a default install. (`post_title` is accepted as an alias.)',
						),
						'content'       => array(
							'type'        => 'string',
							'description' => 'Listing description/body. Required on a default install. (`post_content` is accepted as an alias.)',
						),
						'status'        => array(
							'type'        => 'string',
							'description' => 'Post status, e.g. `publish`, `pending`, `draft`. Publishing requires the publish_posts capability.',
						),
						'author'        => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Owner user id. Assigning a different owner requires edit_others_posts.',
						),
						'post_category' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Category term ids. Required on a default install.',
						),
						'post_tags'     => array(
							'type'        => 'string',
							'description' => 'Comma-separated tag names.',
						),
						'street'        => array(
							'type'        => 'string',
							'description' => 'Street address. Required on a default install. Note there is NO `address` parameter — the address field is exploded into these parts.',
						),
						'city'          => array(
							'type'        => 'string',
							'description' => 'City. Auto-filled from the site default location when omitted.',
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
							'description' => 'Latitude. Writable only when the address field has show_latlng enabled.',
						),
						'longitude'     => array(
							'type'        => 'number',
							'minimum'     => -180,
							'maximum'     => 180,
							'description' => 'Longitude. Writable only when the address field has show_latlng enabled.',
						),
						'fields'        => array(
							'type'        => 'object',
							'description' => 'Site-defined custom fields, keyed by each field\'s `name` (htmlvar_name) as returned by list-listing-fields. Example: {"phone":"555-0100","website":"https://example.com"}. These are sent as flat top-level parameters, which is what GeoDirectory expects.',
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
			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			// Accept the DB-side spellings callers reach for.
			foreach ( self::FIELD_ALIASES as $alias => $canonical ) {
				if ( isset( $input[ $alias ] ) && ! isset( $input[ $canonical ] ) ) {
					$input[ $canonical ] = $input[ $alias ];
				}
			}

			$params = array();

			foreach ( array( 'title', 'content', 'status', 'street', 'city', 'region', 'country', 'zip', 'post_tags' ) as $key ) {
				if ( isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] ) ) {
					$params[ $key ] = (string) $input[ $key ];
				}
			}

			if ( ! empty( $input['author'] ) ) {
				$params['author'] = (int) $input['author'];
			}

			if ( ! empty( $input['post_category'] ) && is_array( $input['post_category'] ) ) {
				$params['post_category'] = array_values( array_map( 'intval', $input['post_category'] ) );
			}

			// Coordinates reach an unescaped SQL expression inside GeoDirectory
			// and carry no sanitize callback there, so validate here.
			foreach ( array( 'latitude', 'longitude' ) as $coord ) {
				if ( ! isset( $input[ $coord ] ) || '' === $input[ $coord ] ) {
					continue;
				}
				if ( ! is_numeric( $input[ $coord ] ) ) {
					return array(
						'success'    => false,
						'message'    => sprintf(
							/* translators: %s: parameter name */
							__( '%s must be numeric.', 'devxpert-mcp' ),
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

			if ( empty( $params ) ) {
				return array(
					'success'    => false,
					'message'    => __( 'Nothing to create — supply at least a title. Call geodirectory/list-listing-fields to see what this listing type accepts.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_empty_payload',
				);
			}

			$envelope = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest(
					'POST',
					GeoDirectory_Guard::post_type_rest_base( $post_type ),
					$params
				)
			);

			if ( ! empty( $envelope['success'] ) ) {
				$envelope['data'] = array(
					'post_type' => $post_type,
					'listing'   => $envelope['data'],
				);
			} else {
				// A rejected write is nearly always a missing required custom
				// field, and the route's message names the field but not how to
				// discover the rest. Point at the schema ability.
				$envelope['hint'] = __( 'Call geodirectory/list-listing-fields for this listing type to see every accepted key and which are required.', 'devxpert-mcp' );
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
