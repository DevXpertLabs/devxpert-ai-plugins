<?php
/**
 * Ability: geodirectory/list-directory-pages
 *
 * The orientation call for page building. Returns which WordPress page backs
 * each GeoDirectory role — Add Listing, Search, Location, the CPT archive, the
 * archive loop item, and the single-listing detail template — together with
 * each page's edit link and whether its content still holds GeoDirectory
 * blocks.
 *
 * There is no REST route for any of this. The page ids live inside the single
 * serialized `geodir_settings` option, so this reads them through
 * `geodir_get_option()` / `geodir_get_page_id()`.
 *
 * Two traps worth knowing before editing any of these pages:
 *
 *  - `geodir_get_page_id()` returns **-1** when a page is unset, not 0 or
 *    false. Code that tests truthiness reads -1 as "configured". The guard
 *    normalizes that to 0 and this ability reports `configured: false`.
 *
 *  - Four of the roles (add, details, archive, archive_item) support a
 *    per-listing-type override stored separately from the site-wide value. A
 *    site with two directories can point `gd_place` and `gd_event` at
 *    different add-listing pages, and editing only the site-wide page would
 *    then change nothing for either. Both levels are reported here.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Pages
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Pages;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Directory_Pages extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'list-directory-pages',
			'slug_label'     => __( 'GeoDirectory List Directory Pages', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/list-directory-pages',
			'args'           => array(
				'label'               => __( 'List GeoDirectory directory pages', 'devxpert-mcp' ),
				'description'         => __( 'Start here before editing any directory page. Returns the WordPress page backing each GeoDirectory role — Add Listing, Search, Location, CPT Archive, Archive Item, and single-listing Details — with its id, title, edit link, and whether it still contains GeoDirectory blocks. Also reports per-listing-type page overrides, which is what a multi-directory site actually uses.', 'devxpert-mcp' ),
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
							'description' => 'Report the per-listing-type overrides for this listing type. Defaults to the site default listing type.',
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
						'sub_group' => 'pages',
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
			// Falls back to the default type; an unknown explicit value is
			// still worth reporting rather than failing, since the site-wide
			// pages are valid regardless.
			$post_type = trim( (string) ( $input['post_type'] ?? '' ) );
			if ( '' === $post_type || ! GeoDirectory_Guard::is_post_type( $post_type ) ) {
				$post_type = GeoDirectory_Guard::default_post_type();
			}

			$pages = array();
			foreach ( GeoDirectory_Guard::PAGE_KEYS as $option_key => $short ) {
				$site_id      = GeoDirectory_Guard::page_id( $short );
				$supports_cpt = in_array( $option_key, GeoDirectory_Guard::PER_CPT_PAGE_KEYS, true );

				$row = array(
					'role'                               => $short,
					'option_key'                         => $option_key,
					'page_id'                            => $site_id,
					'configured'                         => $site_id > 0,
					'supports_per_listing_type_override' => $supports_cpt,
				) + $this->describe_page( $site_id );

				if ( $supports_cpt && '' !== $post_type ) {
					$cpt_id          = GeoDirectory_Guard::page_id( $short, $post_type );
					$row['override'] = array(
						'post_type'         => $post_type,
						'page_id'           => $cpt_id,
						'is_override'       => $cpt_id > 0 && $cpt_id !== $site_id,
						'effective_page_id' => $cpt_id > 0 ? $cpt_id : $site_id,
					) + $this->describe_page( $cpt_id );
				}

				$pages[] = $row;
			}

			return array(
				'success' => true,
				'data'    => array(
					'post_type' => $post_type,
					'pages'     => $pages,
					'notes'     => array(
						__( 'These page ids are not REST-exposed; use geodirectory/assign-directory-page to re-point one.', 'devxpert-mcp' ),
						__( 'Page content is built from geodirectory/geodir-widget-* blocks — call geodirectory/list-display-blocks to see them.', 'devxpert-mcp' ),
					),
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Describe a WP page so the caller can act on it without a second lookup.
	 *
	 * @param int $page_id Page id, or 0 when unset.
	 * @return array<string, mixed>
	 */
	private function describe_page( int $page_id ): array {
		if ( $page_id <= 0 ) {
			return array(
				'title'  => '',
				'status' => '',
				'exists' => false,
			);
		}

		$page = get_post( $page_id );
		if ( ! $page instanceof \WP_Post ) {
			// A configured id pointing at a deleted page is a real and silent
			// breakage — the directory role simply stops working — so say so.
			return array(
				'title'  => '',
				'status' => '',
				'exists' => false,
				'broken' => true,
			);
		}

		return array(
			'title'                   => (string) $page->post_title,
			'slug'                    => (string) $page->post_name,
			'status'                  => (string) $page->post_status,
			'exists'                  => true,
			'edit_link'               => (string) get_edit_post_link( $page_id, 'raw' ),
			'permalink'               => (string) get_permalink( $page_id ),
			'has_geodirectory_blocks' => false !== strpos( (string) $page->post_content, 'geodirectory/geodir-widget-' ),
		);
	}
}
