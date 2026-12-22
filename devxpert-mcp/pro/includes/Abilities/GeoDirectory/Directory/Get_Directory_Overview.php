<?php
/**
 * Ability: geodirectory/get-directory-overview
 *
 * One call that tells an agent what this directory actually is before it tries
 * to do anything: which listing types exist and their REST bases, which add-ons
 * are active, and therefore which parameters and abilities will work here.
 *
 * This is deliberately the cheapest possible orientation call. Without it an
 * agent has to guess the post type (`gd_place` is only the default, not a
 * guarantee), guess the REST base (`places`, not `gd_place` — GeoDirectory
 * rewrites it), and guess whether proximity search is available (it is only
 * with Location Manager). Every one of those guesses fails silently or 404s.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Directory
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Directory;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Directory_Overview extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'get-directory-overview',
			'slug_label'     => __( 'GeoDirectory Overview', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/get-directory-overview',
			'args'           => array(
				'label'               => __( 'Get a GeoDirectory overview', 'devxpert-mcp' ),
				'description'         => __( 'Start here. Returns every GeoDirectory listing type on this site with its REST base and listing count, plus which add-ons are active. Call this before any other GeoDirectory ability: the listing type is NOT always `gd_place`, and location/proximity parameters only work when Location Manager is active.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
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
						'sub_group' => 'directory',
						'tab_group' => GeoDirectory_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		unset( $input );

		if ( ! GeoDirectory_Guard::is_available() ) {
			return GeoDirectory_Guard::unavailable_envelope();
		}

		try {
			$types = array();
			foreach ( GeoDirectory_Guard::post_types() as $post_type ) {
				$object = get_post_type_object( $post_type );
				$counts = wp_count_posts( $post_type );

				$types[] = array(
					'post_type'         => $post_type,
					'rest_base'         => GeoDirectory_Guard::post_type_rest_base( $post_type ),
					'label'             => $object instanceof \WP_Post_Type ? (string) $object->labels->name : $post_type,
					'is_default'        => GeoDirectory_Guard::default_post_type() === $post_type,
					'published'         => isset( $counts->publish ) ? (int) $counts->publish : 0,
					'pending'           => isset( $counts->pending ) ? (int) $counts->pending : 0,
					'draft'             => isset( $counts->draft ) ? (int) $counts->draft : 0,
					'supports_location' => class_exists( '\\GeoDir_Post_types' )
						? (bool) \GeoDir_Post_types::supports( $post_type, 'location' )
						: true,
				);
			}

			return array(
				'success' => true,
				'data'    => array(
					'api_enabled'    => GeoDirectory_Guard::is_api_enabled(),
					'rest_namespace' => GeoDirectory_Guard::REST_NAMESPACE,
					'listing_types'  => $types,
					'addons'         => array(
						'location_manager'  => GeoDirectory_Guard::has_location_manager(),
						'custom_post_types' => GeoDirectory_Guard::has_custom_post_types(),
						'pricing_manager'   => GeoDirectory_Guard::has_pricing(),
						'advanced_search'   => GeoDirectory_Guard::has_advanced_search(),
						'franchise'         => GeoDirectory_Guard::has_franchise(),
						'buddypress'        => GeoDirectory_Guard::has_buddypress(),
					),
					'capabilities'   => array(
						// Spelled out so an agent does not have to infer the
						// consequences of the add-on flags above.
						'proximity_search'    => GeoDirectory_Guard::has_location_manager(),
						'linked_post_filters' => GeoDirectory_Guard::has_custom_post_types(),
						'neighbourhoods'      => GeoDirectory_Guard::has_neighbourhoods(),
						'paid_listings'       => GeoDirectory_Guard::has_pricing(),
					),
					'notes'          => array(
						__( 'Listing routes use rest_base, not the post type: gd_place is served at /geodir/v2/places.', 'devxpert-mcp' ),
						__( 'Listing fields are dynamic per listing type — call geodirectory/list-listing-fields before writing a listing.', 'devxpert-mcp' ),
					),
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
