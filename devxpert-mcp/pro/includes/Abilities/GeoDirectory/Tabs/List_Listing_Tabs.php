<?php
/**
 * Ability: geodirectory/list-listing-tabs
 *
 * Returns the tab layout for a listing type — the tabbed strip on a single
 * listing page (Profile, Photos, Map, Reviews, and any site-defined tabs).
 *
 * There is no REST route for tabs. They live in `{prefix}geodir_tabs_layout`
 * and are read here through `GeoDir_Settings_Cpt_Tabs::get_tabs_fields()`.
 *
 * Note the table name: it is `geodir_tabs_layout`, not `geodir_tabs`.
 *
 * Tabs nest one level: a row with `tab_level` 0 is a top-level tab, and rows
 * with `tab_level` 1 are its children, linked by `tab_parent`. The response
 * keeps the flat row order (which is the display order) but adds the parent
 * relationship explicitly so a caller does not have to infer it.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Tabs
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Tabs;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Listing_Tabs extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'list-listing-tabs',
			'slug_label'     => __( 'GeoDirectory List Listing Tabs', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/list-listing-tabs',
			'args'           => array(
				'label'               => __( 'List GeoDirectory listing tabs', 'devxpert-pro' ),
				'description'         => __( 'Returns the tab layout for a listing type — the tabs shown on a single listing page. Call this before adding, reordering, or removing a tab so you have the real ids and current sort order. Tabs are not REST-exposed; this reads them directly from the tab layout table.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Listing type, e.g. `gd_place`. Defaults to the site default.',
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
						'sub_group' => 'page-building',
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

		try {
			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			if ( ! GeoDirectory_Guard::ensure_admin_class( '\\GeoDir_Settings_Cpt_Tabs' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Settings_Cpt_Tabs' );
			}

			$rows = \GeoDir_Settings_Cpt_Tabs::get_tabs_fields( $post_type, 'post' );
			$rows = GeoDirectory_Guard::normalize( $rows );

			$tabs = array();
			foreach ( (array) $rows as $row ) {
				$row = (array) $row;

				$tabs[] = array(
					'id'          => (int) ( $row['id'] ?? 0 ),
					'tab_name'    => (string) ( $row['tab_name'] ?? '' ),
					'tab_key'     => (string) ( $row['tab_key'] ?? '' ),
					'tab_type'    => (string) ( $row['tab_type'] ?? '' ),
					'tab_icon'    => (string) ( $row['tab_icon'] ?? '' ),
					'tab_parent'  => (int) ( $row['tab_parent'] ?? 0 ),
					'tab_level'   => (int) ( $row['tab_level'] ?? 0 ),
					'sort_order'  => (int) ( $row['sort_order'] ?? 0 ),
					'tab_content' => (string) ( $row['tab_content'] ?? '' ),
					'is_child'    => (int) ( $row['tab_level'] ?? 0 ) > 0,
				);
			}

			return array(
				'success' => true,
				'data'    => array(
					'post_type'  => $post_type,
					'tab_layout' => 'post',
					'tabs'       => $tabs,
					'count'      => count( $tabs ),
					'tab_types'  => array(
						'meta'      => __( 'Renders one custom field, named by tab_key.', 'devxpert-pro' ),
						'standard'  => __( 'A built-in section such as reviews, post_map, or post_images.', 'devxpert-pro' ),
						'fieldset'  => __( 'A grouping header from the custom-field fieldset of the same key.', 'devxpert-pro' ),
						'shortcode' => __( 'Arbitrary content — tab_content holds the shortcode or HTML.', 'devxpert-pro' ),
					),
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
