<?php
/**
 * Ability: geodirectory/list-display-blocks
 *
 * The catalog an agent needs before it can build or restyle a directory page.
 * Returns every GeoDirectory display block with its block name, its underlying
 * shortcode, and the block-comment markup to insert into page content.
 *
 * **Why this ability has to exist.** GeoDirectory does not use `block.json` or
 * `register_block_type()`. Its blocks are generated at runtime by AyeCode's
 * Super Duper, which injects `wp.blocks.registerBlockType()` as inline
 * JavaScript. That means they are invisible to every normal block-discovery
 * path: `WP_Block_Type_Registry` does not know them, there is no block
 * directory entry, and no REST route lists them. An agent asked to "add a map
 * to the search page" has no way to find `geodirectory/geodir-widget-map`
 * without this.
 *
 * **The markup contract.** Each block serializes an `sd_shortcode` attribute
 * holding its rendered shortcode, and the block body is that same shortcode.
 * Emitting the block comment with a matching `sd_shortcode` is what makes the
 * page render correctly in both the editor and the front end — a bare
 * shortcode in a paragraph renders but is not editable as a block, and a block
 * comment without the attribute renders empty.
 *
 * The list is maintained here rather than probed at runtime because the
 * registration is JavaScript-side and unreadable from PHP.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Blocks
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Blocks;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Display_Blocks extends Ability_Definition {

	/**
	 * Block short name => [ shortcode, group, one-line purpose ].
	 *
	 * Block name is `geodirectory/geodir-widget-{key}`; shortcode is
	 * `[gd_{shortcode}]`. Grouped by where each one belongs, because "which
	 * blocks go on the archive page" is the actual question being asked.
	 *
	 * @var array<string, array{0: string, 1: string, 2: string}>
	 */
	private const BLOCKS = array(
		// Archive / listing-grid pages.
		'listings'             => array( 'listings', 'archive', 'A configurable grid or list of listings. The main building block of an archive or "featured listings" section.' ),
		'loop'                 => array( 'loop', 'archive', 'Renders the current query loop. Use on the CPT archive page rather than gd_listings.' ),
		'loop-paging'          => array( 'loop_paging', 'archive', 'Pagination controls for a loop.' ),
		'loop-actions'         => array( 'loop_actions', 'archive', 'Sort dropdown and layout switcher above a loop.' ),
		'archive-item-section' => array( 'archive_item_section', 'archive', 'A section wrapper used inside the Archive Item template page.' ),
		'simple-archive'       => array( 'simple_archive', 'archive', 'Simplified archive output.' ),
		'simple-archive-item'  => array( 'simple_archive_item', 'archive', 'Simplified archive loop-item output.' ),
		'category-description' => array( 'category_description', 'archive', 'The current category term description.' ),
		'page-title'           => array( 'page_title', 'archive', 'The archive/page title.' ),

		// Search + discovery.
		'search'               => array( 'search', 'search', 'The main search form (keyword + location + filters).' ),
		'az-search'            => array( 'az_search', 'search', 'An A-Z alphabetical filter bar.' ),
		'categories'           => array( 'categories', 'search', 'A category list or tile grid.' ),
		'tags'                 => array( 'tags', 'search', 'A tag cloud / tag list.' ),
		'best-of'              => array( 'best_of', 'search', 'Top-rated listings across categories.' ),
		'recent-reviews'       => array( 'recent_reviews', 'search', 'Site-wide recent reviews.' ),
		'recently-viewed'      => array( 'recently_viewed', 'search', "The visitor's recently viewed listings." ),

		// Maps.
		'map'                  => array( 'map', 'map', 'A map of listings. The primary map block.' ),
		'map-pinpoint'         => array( 'map_pinpoint', 'map', 'A single pinpoint map.' ),

		// Single-listing (detail) template page.
		'single-tabs'          => array( 'single_tabs', 'single', 'The tabbed section on a listing page. Its contents are configured separately — see geodirectory/list-listing-tabs.' ),
		'single-taxonomies'    => array( 'single_taxonomies', 'single', "The listing's categories and tags." ),
		'single-reviews'       => array( 'single_reviews', 'single', 'The reviews list and review form.' ),
		'single-next-prev'     => array( 'single_next_prev', 'single', 'Previous/next listing navigation.' ),
		'post-title'           => array( 'post_title', 'single', "The listing's title." ),
		'post-content'         => array( 'post_content', 'single', "The listing's description body." ),
		'post-images'          => array( 'post_images', 'single', "The listing's image gallery / slider." ),
		'post-meta'            => array( 'post_meta', 'single', 'A single custom field rendered with its label and icon. Set the `key` attribute to the field htmlvar_name. This is the main block for showing custom fields.' ),
		'post-address'         => array( 'post_address', 'single', "The listing's formatted address." ),
		'post-badge'           => array( 'post_badge', 'single', 'A conditional badge driven by a field value, e.g. "Featured" or "Open now".' ),
		'post-rating'          => array( 'post_rating', 'single', 'The star rating.' ),
		'post-fav'             => array( 'post_fav', 'single', 'The add-to-favourites control.' ),
		'post-features'        => array( 'post_features', 'single', 'A features/amenities list.' ),
		'post-directions'      => array( 'post_directions', 'single', 'A "get directions" link.' ),
		'post-distance'        => array( 'post_distance', 'single', 'Distance from the visitor. Requires the Location Manager add-on.' ),

		// Forms + author area.
		'add-listing'          => array( 'add_listing', 'form', 'The add/edit listing form. This is the block that makes the Add Listing page work.' ),
		'dashboard'            => array( 'dashboard', 'author', 'The author dashboard.' ),
		'author-actions'       => array( 'author_actions', 'author', 'Edit/delete controls shown to a listing owner.' ),
		'notifications'        => array( 'notifications', 'author', 'User notification messages.' ),

		// Utility.
		'dynamic-content'      => array( 'dynamic_content', 'utility', 'Conditionally shown content driven by field values.' ),
		'cpt-meta'             => array( 'cpt_meta', 'utility', 'Post-type-level meta output.' ),
		'output-location'      => array( 'output_location', 'utility', 'Renders all fields assigned to a given show_in location.' ),
		'report-post'          => array( 'report_post', 'utility', 'A "report this listing" control. AUI design style only.' ),
	);

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'list-display-blocks',
			'slug_label'     => __( 'GeoDirectory List Display Blocks', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/list-display-blocks',
			'args'           => array(
				'label'               => __( 'List GeoDirectory display blocks', 'devxpert-pro' ),
				'description'         => __( 'Returns every GeoDirectory block available for building directory pages, with its block name, shortcode, purpose, and ready-to-insert block markup. CALL THIS BEFORE EDITING ANY DIRECTORY PAGE: GeoDirectory blocks are registered from JavaScript at runtime, so they do not appear in the WordPress block registry and cannot be discovered any other way. Filter by `group` to get just the blocks for an archive, search, single-listing, or form page.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'group'  => array(
							'type'        => 'string',
							'enum'        => array( 'archive', 'search', 'map', 'single', 'form', 'author', 'utility' ),
							'description' => 'Only return blocks belonging to this page role.',
						),
						'search' => array(
							'type'        => 'string',
							'description' => 'Free-text filter across block name, shortcode, and purpose.',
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
			$group  = trim( (string) ( $input['group'] ?? '' ) );
			$search = strtolower( trim( (string) ( $input['search'] ?? '' ) ) );

			$blocks = array();
			foreach ( self::BLOCKS as $key => $meta ) {
				list( $shortcode, $block_group, $purpose ) = $meta;

				if ( '' !== $group && $group !== $block_group ) {
					continue;
				}

				$block_name = 'geodirectory/geodir-widget-' . $key;

				if ( '' !== $search ) {
					$haystack = strtolower( $block_name . ' ' . $shortcode . ' ' . $purpose );
					if ( false === strpos( $haystack, $search ) ) {
						continue;
					}
				}

				$blocks[] = array(
					'block'     => $block_name,
					'shortcode' => '[gd_' . $shortcode . ']',
					'group'     => $block_group,
					'purpose'   => $purpose,
					'markup'    => $this->markup( $block_name, 'gd_' . $shortcode ),
				);
			}

			return array(
				'success' => true,
				'data'    => array(
					'blocks'         => $blocks,
					'count'          => count( $blocks ),
					'block_category' => 'geodirectory',
					'usage'          => array(
						__( 'Insert the `markup` value directly into a page\'s post_content to add the block.', 'devxpert-pro' ),
						__( 'The sd_shortcode attribute must match the shortcode in the block body, or the block renders empty.', 'devxpert-pro' ),
						__( 'Most blocks accept extra shortcode attributes (e.g. post_type, category, sort). Add them inside both the sd_shortcode attribute and the body shortcode.', 'devxpert-pro' ),
					),
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Build the Gutenberg block comment for a Super Duper block.
	 *
	 * The `sd_shortcode` attribute is what the block's edit/save round-trip
	 * reads; without it the block saves but renders nothing.
	 *
	 * @param string $block_name Full block name.
	 * @param string $shortcode  Shortcode tag without brackets.
	 * @return string
	 */
	private function markup( string $block_name, string $shortcode ): string {
		$attrs = wp_json_encode( array( 'sd_shortcode' => '[' . $shortcode . ']' ) );

		return sprintf(
			'<!-- wp:%1$s %2$s -->[%3$s]<!-- /wp:%1$s -->',
			$block_name,
			(string) $attrs,
			$shortcode
		);
	}
}
