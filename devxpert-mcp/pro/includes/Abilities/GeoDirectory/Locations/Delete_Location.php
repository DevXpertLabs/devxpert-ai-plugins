<?php
/**
 * Ability: geodirectory/delete-location
 *
 * **Requires the Location Manager add-on. Destructive.**
 *
 * Deletes a location row from `{prefix}post_locations`, along with its SEO row
 * and any neighbourhoods attached to it.
 *
 * D18 single-entity tier — `confirm_name` matching the location's current city
 * name, looked up and compared at runtime.
 *
 * Two things make this more dangerous than it looks:
 *
 *  - **Listings are not deleted, but they are orphaned.** A listing stores its
 *    city/region/country as plain strings on its own detail row, so removing
 *    the location leaves those listings pointing at a location archive that no
 *    longer exists. They stop appearing in location-filtered searches while
 *    still existing. The count of affected listings is reported before the
 *    delete so the caller sees the blast radius.
 *
 *  - **Deleting the default location** leaves the site with no default, which
 *    changes what new listings inherit and what the location switcher shows.
 *    That case is refused unless acknowledged.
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

final class Delete_Location extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-location',
			'slug_label'     => __( 'GeoDirectory Delete Location (destructive)', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/delete-location',
			'args'           => array(
				'label'               => __( 'Delete a GeoDirectory location (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Permanently delete a location (city) row, its SEO settings, and its neighbourhoods. Requires the Location Manager add-on and confirm_name matching the location\'s city name. Listings in that location are NOT deleted, but they are orphaned — they keep their city text while the location archive disappears, so they stop showing in location-filtered searches. Deleting the default location additionally requires confirm_default_removal.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'location_id', 'confirm_name' ),
					'properties' => array(
						'location_id'             => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Location row id, from geodirectory/list-locations.',
						),
						'confirm_name'            => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => "MUST equal the location's current city name. Aborts otherwise.",
						),
						'confirm_default_removal' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required when deleting the site default location.',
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
						'sub_group' => 'locations-destructive',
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
			$location_id  = (int) ( $input['location_id'] ?? 0 );
			$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );

			if ( $location_id <= 0 || '' === $confirm_name ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive location_id and a non-empty confirm_name are both required.', 'devxpert-pro' ),
					'error_code' => 'geodirectory_invalid_delete_input',
				);
			}

			if ( ! class_exists( '\\GeoDir_Location_City' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Location_City' );
			}

			$location = GeoDirectory_Guard::normalize( \GeoDir_Location_City::get_info_by_id( $location_id ) );
			$location = is_array( $location ) ? $location : array();

			$actual_city = (string) ( $location['city'] ?? '' );

			if ( '' === $actual_city ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: location id */
						__( 'Guardrail lookup failed — no location with id %d exists. Delete aborted.', 'devxpert-pro' ),
						$location_id
					),
					'error_code' => 'geodirectory_delete_guardrail_lookup_failed',
				);
			}

			if ( 0 !== strcasecmp( $actual_city, $confirm_name ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted confirm_name, 2: location id, 3: actual city name */
						__( 'Guardrail mismatch: confirm_name %1$s does not match location %2$d\'s current city %3$s. Delete aborted.', 'devxpert-pro' ),
						$confirm_name,
						$location_id,
						$actual_city
					),
					'error_code' => 'geodirectory_delete_guardrail_mismatch',
				);
			}

			$is_default = ! empty( $location['is_default'] );
			if ( $is_default && empty( $input['confirm_default_removal'] ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %s: city name */
						__( '%s is the site default location. Deleting it leaves the directory with no default, changing what new listings inherit and what the location switcher shows. Set another location as the default first, or pass confirm_default_removal: true.', 'devxpert-pro' ),
						$actual_city
					),
					'error_code' => 'geodirectory_default_location_removal_unconfirmed',
				);
			}

			$orphaned = $this->count_listings( $location );

			$result = \GeoDir_Location_City::delete_location( $location_id );

			if ( is_wp_error( $result ) ) {
				return array(
					'success'    => false,
					'message'    => $result->get_error_message(),
					'error_code' => (string) $result->get_error_code(),
				);
			}

			$data = array(
				'action'      => 'deleted',
				'location_id' => $location_id,
				'city'        => $actual_city,
				'region'      => (string) ( $location['region'] ?? '' ),
				'country'     => (string) ( $location['country'] ?? '' ),
				'was_default' => $is_default,
			);

			if ( null !== $orphaned ) {
				$data['orphaned_listings'] = $orphaned;
				if ( $orphaned > 0 ) {
					$data['warning'] = sprintf(
						/* translators: 1: number of listings, 2: city name */
						__( '%1$d listing(s) still record %2$s as their city. They were not deleted, but their location archive no longer exists — reassign them with geodirectory/update-listing.', 'devxpert-pro' ),
						$orphaned,
						$actual_city
					);
				}
			}

			return array(
				'success' => true,
				'data'    => $data,
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Count listings that will be orphaned, across every listing type.
	 *
	 * Best-effort: returns null when the count cannot be established, so the
	 * response omits the figure rather than reporting a misleading zero.
	 *
	 * @param array<string, mixed> $location Location row.
	 * @return int|null
	 */
	private function count_listings( array $location ): ?int {
		if ( ! function_exists( 'geodir_get_posttypes' ) ) {
			return null;
		}

		$city = (string) ( $location['city'] ?? '' );
		if ( '' === $city ) {
			return null;
		}

		$total = 0;
		foreach ( GeoDirectory_Guard::post_types() as $post_type ) {
			$query  = new \WP_Query(
				array(
					'post_type'              => $post_type,
					'post_status'            => 'any',
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'gd_location'            => false,
					'meta_query'             => array(
						array(
							'key'     => 'city',
							'value'   => $city,
							'compare' => '=',
						),
					),
				)
			);
			$total += (int) $query->found_posts;
		}

		return $total;
	}
}
