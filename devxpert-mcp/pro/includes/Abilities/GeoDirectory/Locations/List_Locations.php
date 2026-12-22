<?php
/**
 * Ability: geodirectory/list-locations
 *
 * **Requires the Location Manager add-on.**
 *
 * Lists the countries, regions, cities, or neighbourhoods configured on this
 * site. Unlike the rest of the Location Manager surface, reads ARE
 * REST-exposed: Location Manager registers its own GET-only controllers at
 * `/geodir/v2/locations/{countries|regions|cities|neighbourhoods}`.
 *
 * **There is no countries table, no regions table, and no cities table.** All
 * three are columns on a single `{prefix}post_locations` row — one row per
 * city, carrying its region and country alongside. `/locations/countries` and
 * `/locations/regions` are therefore projections over the same rows, not
 * separate collections. That matters when writing: creating a "region" is not
 * a thing you can do, and deleting a city deletes the whole location row.
 *
 * Neighbourhoods are the exception — they live in their own
 * `{prefix}post_neighbourhood` table, and their route only exists when
 * neighbourhoods are switched on.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Locations
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Locations;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Locations extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'list-locations',
			'slug_label'     => __( 'GeoDirectory List Locations', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/list-locations',
			'args'           => array(
				'label'               => __( 'List GeoDirectory locations', 'devxpert-mcp' ),
				'description'         => __( 'List the countries, regions, cities, or neighbourhoods configured on this site. Requires the Location Manager add-on. Note that countries, regions and cities are not separate records — each row is a city carrying its region and country, so the country and region views are projections over the same data.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'type'     => array(
							'type'        => 'string',
							'enum'        => array( 'countries', 'regions', 'cities', 'neighbourhoods' ),
							'default'     => 'cities',
							'description' => 'Which location level to list. `neighbourhoods` requires neighbourhoods to be enabled.',
						),
						'slug'     => array(
							'type'        => 'string',
							'description' => 'Fetch one location by slug instead of listing.',
						),
						'country'  => array(
							'type'        => 'string',
							'description' => 'Filter to this country.',
						),
						'region'   => array(
							'type'        => 'string',
							'description' => 'Filter to this region.',
						),
						'city'     => array(
							'type'        => 'string',
							'description' => 'Filter to this city. Mainly useful with type=neighbourhoods.',
						),
						'search'   => array(
							'type'        => 'string',
							'description' => 'Free-text search on the location name.',
						),
						'orderby'  => array(
							'type'        => 'string',
							'enum'        => array( 'id', 'country', 'region', 'city', 'is_default', 'ip', 'lat_lon' ),
							'description' => 'Sort key. Defaults to `city`.',
						),
						'order'    => array(
							'type'        => 'string',
							'enum'        => array( 'asc', 'desc' ),
							'default'     => 'asc',
							'description' => 'Sort direction.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'Max rows per page.',
						),
						'page'     => array(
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
						'sub_group' => 'locations',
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

		if ( ! GeoDirectory_Guard::has_location_manager() ) {
			return GeoDirectory_Guard::addon_required_envelope( 'Location Manager' );
		}

		try {
			$type = trim( (string) ( $input['type'] ?? 'cities' ) );
			if ( ! in_array( $type, array( 'countries', 'regions', 'cities', 'neighbourhoods' ), true ) ) {
				$type = 'cities';
			}

			// The neighbourhoods route is only registered when the feature is
			// on; without this the caller gets a bare rest_no_route.
			if ( 'neighbourhoods' === $type && ! GeoDirectory_Guard::has_neighbourhoods() ) {
				return array(
					'success'    => false,
					'message'    => __( 'Neighbourhoods are not enabled on this site, so no neighbourhood data exists. Enable them under GeoDirectory → Settings → Locations (the "lm_enable_neighbourhoods" option) first.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_neighbourhoods_disabled',
				);
			}

			$route = 'locations/' . $type;
			$slug  = trim( (string) ( $input['slug'] ?? '' ) );

			$params = array();
			if ( '' === $slug ) {
				$params['per_page'] = (int) ( $input['per_page'] ?? 50 );
				$params['page']     = (int) ( $input['page'] ?? 1 );

				foreach ( array( 'country', 'region', 'city', 'search', 'orderby', 'order' ) as $key ) {
					$value = trim( (string) ( $input[ $key ] ?? '' ) );
					if ( '' !== $value ) {
						$params[ $key ] = $value;
					}
				}
			} else {
				$route .= '/' . rawurlencode( $slug );
			}

			$envelope = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest( 'GET', $route, $params )
			);

			if ( ! empty( $envelope['success'] ) ) {
				$envelope['data'] = array(
					'type'      => $type,
					'locations' => $envelope['data'],
				);

				if ( in_array( $type, array( 'countries', 'regions' ), true ) ) {
					$envelope['data']['note'] = __( 'Countries and regions are projections over the city rows in post_locations, not records of their own — there is no id to update or delete at this level.', 'devxpert-mcp' );
				}
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
