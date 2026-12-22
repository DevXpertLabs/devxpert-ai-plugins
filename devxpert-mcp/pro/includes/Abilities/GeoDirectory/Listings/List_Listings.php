<?php
/**
 * Ability: geodirectory/list-listings
 *
 * Dispatches to `GET /wp-json/geodir/v2/{rest_base}`.
 *
 * The primary read. Supports the standard collection filters plus, when the
 * Location Manager add-on is active, GeoDirectory's location and proximity
 * parameters — `near` (an address, or the literal `me`), explicit
 * latitude/longitude with a `distance` radius, and the
 * country/region/city/neighbourhood hierarchy.
 *
 * Those location params are NOT part of core GeoDirectory. Core registers the
 * mapping but never registers the parameters, leaving the code inert; Location
 * Manager registers them, which is what activates the mapping. So this ability
 * validates their availability at runtime and tells the caller plainly when
 * they were ignored, rather than silently returning unfiltered results — a
 * silent wrong answer is far worse here than an explicit refusal.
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

final class List_Listings extends Ability_Definition {

	/**
	 * Params that only exist when Location Manager is active.
	 */
	private const LOCATION_PARAMS = array( 'near', 'latitude', 'longitude', 'distance', 'country', 'region', 'city', 'neighbourhood' );

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'list-listings',
			'slug_label'     => __( 'GeoDirectory List Listings', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/list-listings',
			'args'           => array(
				'label'               => __( 'List GeoDirectory listings', 'devxpert-mcp' ),
				'description'         => __( 'Search and filter directory listings. Supports keyword search, status/author filters, category and tag filters, and sorting. When the Location Manager add-on is active it also supports proximity search: pass `near` (an address or the literal "me"), or `latitude`+`longitude`, together with a `distance` radius, and sort by `distance`. Returns each listing with all of its custom fields.', 'devxpert-mcp' ),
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
						'search'        => array(
							'type'        => 'string',
							'description' => 'Free-text keyword search.',
						),
						'status'        => array(
							'type'        => 'string',
							'description' => 'Post status filter, e.g. `publish`, `pending`, `draft`. Defaults to `publish`.',
						),
						'author'        => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only listings owned by this user id.',
						),
						'categories'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Category term ids to filter by.',
						),
						'tags'          => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Tag term ids to filter by.',
						),
						'near'          => array(
							'type'        => 'string',
							'description' => 'LOCATION MANAGER ONLY. An address to search near, or the literal "me" to use the caller\'s IP. Ignored (with a warning) when Location Manager is inactive.',
						),
						'latitude'      => array(
							'type'        => 'number',
							'minimum'     => -90,
							'maximum'     => 90,
							'description' => 'LOCATION MANAGER ONLY. Latitude for proximity search. Pair with `longitude`.',
						),
						'longitude'     => array(
							'type'        => 'number',
							'minimum'     => -180,
							'maximum'     => 180,
							'description' => 'LOCATION MANAGER ONLY. Longitude for proximity search. Pair with `latitude`.',
						),
						'distance'      => array(
							'type'        => 'number',
							'minimum'     => 0,
							'description' => 'LOCATION MANAGER ONLY. Search radius, in the site\'s configured distance unit. Defaults to the site search radius.',
						),
						'country'       => array(
							'type'        => 'string',
							'description' => 'LOCATION MANAGER ONLY. Country slug or name.',
						),
						'region'        => array(
							'type'        => 'string',
							'description' => 'LOCATION MANAGER ONLY. Region slug or name.',
						),
						'city'          => array(
							'type'        => 'string',
							'description' => 'LOCATION MANAGER ONLY. City slug or name.',
						),
						'neighbourhood' => array(
							'type'        => 'string',
							'description' => 'LOCATION MANAGER ONLY, and only when neighbourhoods are enabled.',
						),
						'orderby'       => array(
							'type'        => 'string',
							'description' => 'Sort key. GeoDirectory sort options apply, e.g. `post_date_desc`, `post_title_asc`, `overall_rating_desc`. `distance` requires Location Manager plus coordinates.',
						),
						'order'         => array(
							'type'        => 'string',
							'enum'        => array( 'asc', 'desc' ),
							'description' => 'Sort direction.',
						),
						'per_page'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'          => array(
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

			$params = array(
				'per_page' => (int) ( $input['per_page'] ?? 20 ),
				'page'     => (int) ( $input['page'] ?? 1 ),
			);

			foreach ( array( 'search', 'status', 'orderby', 'order' ) as $key ) {
				$value = trim( (string) ( $input[ $key ] ?? '' ) );
				if ( '' !== $value ) {
					$params[ $key ] = $value;
				}
			}

			if ( ! empty( $input['author'] ) ) {
				$params['author'] = (int) $input['author'];
			}

			// Taxonomy params are keyed by taxonomy NAME, not rest_base:
			// `gd_placecategory` / `gd_place_tags`.
			if ( ! empty( $input['categories'] ) && is_array( $input['categories'] ) ) {
				$params[ $post_type . 'category' ] = array_values( array_map( 'intval', $input['categories'] ) );
			}
			if ( ! empty( $input['tags'] ) && is_array( $input['tags'] ) ) {
				$params[ $post_type . '_tags' ] = array_values( array_map( 'intval', $input['tags'] ) );
			}

			$warnings           = array();
			$requested_location = array();
			foreach ( self::LOCATION_PARAMS as $key ) {
				if ( isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] ) ) {
					$requested_location[ $key ] = $input[ $key ];
				}
			}

			if ( ! empty( $requested_location ) ) {
				if ( ! GeoDirectory_Guard::has_location_manager() ) {
					// Refuse rather than silently return unfiltered results —
					// "every listing" looks like a valid answer to "listings
					// near me" and would be badly wrong.
					return array(
						'success'    => false,
						'message'    => sprintf(
							/* translators: %s: comma-separated parameter names */
							__( 'Location and proximity filtering (%s) requires the GeoDirectory Location Manager add-on, which is not active on this site. Re-run without those parameters to list listings unfiltered.', 'devxpert-mcp' ),
							implode( ', ', array_keys( $requested_location ) )
						),
						'error_code' => 'geodirectory_location_manager_required',
					);
				}

				// Coordinates reach an unescaped haversine expression inside
				// GeoDirectory and are declared as untyped strings there, so
				// validate numerically here rather than trusting the plugin.
				foreach ( array( 'latitude', 'longitude', 'distance' ) as $numeric ) {
					if ( isset( $requested_location[ $numeric ] ) && ! is_numeric( $requested_location[ $numeric ] ) ) {
						return array(
							'success'    => false,
							'message'    => sprintf(
								/* translators: %s: parameter name */
								__( '%s must be numeric.', 'devxpert-mcp' ),
								$numeric
							),
							'error_code' => 'geodirectory_invalid_coordinate',
						);
					}
				}

				$has_lat = isset( $requested_location['latitude'] );
				$has_lon = isset( $requested_location['longitude'] );
				if ( $has_lat !== $has_lon ) {
					return array(
						'success'    => false,
						'message'    => __( 'latitude and longitude must be supplied together.', 'devxpert-mcp' ),
						'error_code' => 'geodirectory_incomplete_coordinates',
					);
				}

				if ( isset( $requested_location['distance'] ) && ! $has_lat && ! isset( $requested_location['near'] ) ) {
					$warnings[] = __( 'distance was supplied without `near` or latitude/longitude, so no origin point exists and the radius will not apply.', 'devxpert-mcp' );
				}

				foreach ( $requested_location as $key => $value ) {
					$params[ $key ] = is_string( $value ) ? trim( $value ) : $value;
				}
			}

			$envelope = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest(
					'GET',
					GeoDirectory_Guard::post_type_rest_base( $post_type ),
					$params
				)
			);

			if ( ! empty( $envelope['success'] ) ) {
				$envelope['data'] = array(
					'post_type' => $post_type,
					'listings'  => $envelope['data'],
				);
				if ( ! empty( $warnings ) ) {
					$envelope['warnings'] = $warnings;
				}
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
