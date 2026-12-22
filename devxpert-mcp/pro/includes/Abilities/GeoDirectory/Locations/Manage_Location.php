<?php
/**
 * Ability: geodirectory/manage-location
 *
 * **Requires the Location Manager add-on.**
 *
 * Omnibus create/update/set-default for locations (D17). Location Manager
 * registers no write routes at all — its REST surface is GET-only — so these
 * dispatch to `geodir_location_insert_city()`,
 * `geodir_location_update_city()` and `geodir_location_set_default()`.
 *
 * **A "location" is a city row.** Countries and regions are not separate
 * records; each row in `{prefix}post_locations` is a city that carries its
 * region and country as columns. So there is no "create a region" operation —
 * you create a city and name its region, and the region comes into existence
 * as a side effect. The action names here say `city` for that reason.
 *
 * Both insert and update require the full coordinate set: city, region,
 * country, latitude and longitude. That is Location Manager's own requirement,
 * not a choice made here, and a partial update would otherwise fail deep in
 * the function with no useful message.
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

final class Manage_Location extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-location',
			'slug_label'     => __( 'GeoDirectory Manage Location', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/manage-location',
			'args'           => array(
				'label'               => __( 'Create, update, or default a GeoDirectory location', 'devxpert-mcp' ),
				'description'         => __( 'Manage the locations a directory covers. Requires the Location Manager add-on. action=create adds a city (naming its region and country, which are stored on the same row), action=update edits one by location_id, action=set_default makes one the site default. City, region, country, latitude and longitude are all required on create and update. Deleting is a separate ability.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'           => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update', 'set_default' ),
							'description' => 'Which operation to perform.',
						),
						'location_id'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Location row id. Required for action=update and action=set_default.',
						),
						'city'             => array(
							'type'        => 'string',
							'description' => 'City name. Required for create/update.',
						),
						'region'           => array(
							'type'        => 'string',
							'description' => 'Region/state name. Required for create/update.',
						),
						'country'          => array(
							'type'        => 'string',
							'description' => 'Country name. Required for create/update, and must be a country GeoDirectory recognises or the write is rejected.',
						),
						'latitude'         => array(
							'type'        => 'number',
							'minimum'     => -90,
							'maximum'     => 90,
							'description' => 'City centre latitude. Required for create/update.',
						),
						'longitude'        => array(
							'type'        => 'number',
							'minimum'     => -180,
							'maximum'     => 180,
							'description' => 'City centre longitude. Required for create/update.',
						),
						'meta_title'       => array(
							'type'        => 'string',
							'description' => 'SEO title for this location\'s pages.',
						),
						'meta_description' => array(
							'type'        => 'string',
							'description' => 'SEO meta description for this location\'s pages.',
						),
						'description'      => array(
							'type'        => 'string',
							'description' => 'Location description shown on its archive.',
						),
						'image_tagline'    => array(
							'type'        => 'string',
							'description' => 'Caption for the location header image.',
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
		if ( ! GeoDirectory_Guard::is_available() ) {
			return GeoDirectory_Guard::unavailable_envelope();
		}

		if ( ! GeoDirectory_Guard::has_location_manager() ) {
			return GeoDirectory_Guard::addon_required_envelope( 'Location Manager' );
		}

		try {
			$action = (string) ( $input['action'] ?? '' );

			if ( 'set_default' === $action ) {
				return $this->set_default( $input );
			}

			if ( 'create' !== $action && 'update' !== $action ) {
				return array(
					'success'    => false,
					'message'    => __( 'action must be one of: create, update, set_default.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_action',
				);
			}

			return $this->save( $input, 'create' === $action );
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Create or update a city row.
	 *
	 * @param array<string, mixed> $input     Ability input.
	 * @param bool                 $is_create Whether this is a create.
	 * @return array<string, mixed>
	 */
	private function save( array $input, bool $is_create ): array {
		$function = $is_create ? 'geodir_location_insert_city' : 'geodir_location_update_city';
		if ( ! function_exists( $function ) ) {
			return GeoDirectory_Guard::missing_api_envelope( $function . '()' );
		}

		$location_id = (int) ( $input['location_id'] ?? 0 );
		if ( ! $is_create && $location_id <= 0 ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=update requires location_id. Call geodirectory/list-locations to find it.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_location_id',
			);
		}

		$city    = trim( (string) ( $input['city'] ?? '' ) );
		$region  = trim( (string) ( $input['region'] ?? '' ) );
		$country = trim( (string) ( $input['country'] ?? '' ) );

		$missing = array();
		foreach ( array(
			'city'    => $city,
			'region'  => $region,
			'country' => $country,
		) as $key => $value ) {
			if ( '' === $value ) {
				$missing[] = $key;
			}
		}

		// Coordinates are required by Location Manager itself, and are also
		// interpolated into distance SQL, so validate them here rather than
		// letting a non-numeric value through.
		$coords = array();
		foreach ( array( 'latitude', 'longitude' ) as $coord ) {
			if ( ! isset( $input[ $coord ] ) || '' === trim( (string) $input[ $coord ] ) ) {
				$missing[] = $coord;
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
			$coords[ $coord ] = (float) $input[ $coord ];
		}

		if ( ! empty( $missing ) ) {
			return array(
				'success'    => false,
				'message'    => sprintf(
					/* translators: %s: comma-separated list of missing field names */
					__( 'Location Manager requires the complete set on both create and update; missing: %s. A partial update is not supported here.', 'devxpert-mcp' ),
					implode( ', ', $missing )
				),
				'error_code' => 'geodirectory_incomplete_location',
			);
		}

		$args = array(
			'city'      => $city,
			'region'    => $region,
			'country'   => $country,
			'latitude'  => $coords['latitude'],
			'longitude' => $coords['longitude'],
		);

		if ( ! $is_create ) {
			$args['location_id'] = $location_id;
		}

		// SEO fields live in a companion table, written only when the flag is
		// set — passing them without it silently discards them.
		$has_seo = false;
		foreach ( array(
			'meta_title'       => 'meta_title',
			'meta_description' => 'meta_desc',
			'description'      => 'location_desc',
			'image_tagline'    => 'image_tagline',
		) as $input_key => $arg_key ) {
			if ( array_key_exists( $input_key, $input ) ) {
				$args[ $arg_key ] = (string) $input[ $input_key ];
				$has_seo          = true;
			}
		}

		$result = $is_create
			? \geodir_location_insert_city( $args, $has_seo )
			: \geodir_location_update_city( $args, $has_seo );

		if ( is_wp_error( $result ) ) {
			return array(
				'success'    => false,
				'message'    => $result->get_error_message(),
				'error_code' => (string) $result->get_error_code(),
			);
		}

		if ( empty( $result ) ) {
			return array(
				'success'    => false,
				'message'    => sprintf(
					/* translators: %s: submitted country name */
					__( 'Location Manager rejected the write and returned no id. The most common cause is an unrecognised country name (%s) — it is validated against GeoDirectory\'s own country list. Check the spelling against geodirectory/list-locations with type=countries.', 'devxpert-mcp' ),
					$country
				),
				'error_code' => 'geodirectory_location_write_rejected',
			);
		}

		return array(
			'success' => true,
			'data'    => array(
				'action'      => $is_create ? 'created' : 'updated',
				'location_id' => (int) $result,
				'city'        => $city,
				'region'      => $region,
				'country'     => $country,
				'seo_written' => $has_seo,
			),
		);
	}

	/**
	 * Make one location the site default.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function set_default( array $input ): array {
		if ( ! function_exists( 'geodir_location_set_default' ) ) {
			return GeoDirectory_Guard::missing_api_envelope( 'geodir_location_set_default()' );
		}

		$location_id = (int) ( $input['location_id'] ?? 0 );
		if ( $location_id <= 0 ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=set_default requires location_id.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_location_id',
			);
		}

		\geodir_location_set_default( $location_id );

		return array(
			'success' => true,
			'data'    => array(
				'action'      => 'set_default',
				'location_id' => $location_id,
				'note'        => __( 'The default location seeds the city/region/country on new listings that omit them.', 'devxpert-mcp' ),
			),
		);
	}
}
