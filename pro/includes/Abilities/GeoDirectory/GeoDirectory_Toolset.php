<?php
/**
 * GeoDirectory's toolset declaration.
 *
 * Sibling of `MailerPress_Toolset` — same shape, different guard. See that class for why an
 * undeclared group is a tab with no MCP tool behind it, which is the defect this fixes.
 *
 * The "we supply everything" shape: GeoDirectory registers no abilities of its own — verified, zero
 * `wp_register_ability()` calls in the plugin — so `ability_prefixes()` is empty.
 *
 * One group, not one per add-on. GeoDirectory's paid add-ons (Location Manager, Pricing Manager,
 * Custom Post Types, Advanced Search) extend the same directory rather than standing alone, and
 * `GeoDirectory_Guard` already probes each one individually so an ability can decline when its add-on
 * is absent. Splitting them into four toolsets would multiply MCP tools — which
 * `DEC-ABILITY-GROUP-TAXONOMY` caps deliberately — to describe one product.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory;

use Devxpert_Abilities_Manager\Includes\Abilities\Integrations\Devxpert_Toolset_Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Groups devxpert-pro's GeoDirectory abilities into their own toolset.
 */
final class GeoDirectory_Toolset implements Devxpert_Toolset_Integration {

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function group(): string {
		return GeoDirectory_Guard::TAB_GROUP;
	}

	/**
	 * Display name.
	 *
	 * Declared rather than derived: the label rule would render `geodirectory` as "Geodirectory",
	 * losing the internal capital in a product name.
	 *
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_label(): string {
		return __( 'GeoDirectory', 'devxpert-pro' );
	}

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_description(): string {
		return __(
			'GeoDirectory business directories: read, create, update and delete listings; shape what a listing holds through its custom fields and detail tabs; manage the locations listings are filed under and the sort options visitors order them by; manage pricing packages; and read the directory overview, its pages and the display blocks available for building them. Some abilities depend on GeoDirectory add-ons — Location Manager for locations, Pricing Manager for packages — and report plainly when the add-on is absent rather than failing obscurely. Deleting a listing, field, tab, location, package or sort option is permanent, so those require administrator rights and must be confirmed. Narrow action=discover with sub_group: listings, fields, tabs, locations, sorting, pricing, pages, page-building and directory. action=execute runs one ability.',
			'devxpert-pro'
		);
	}

	/**
	 * Claims no prefixes — every ability in this group is declared by devxpert-pro.
	 *
	 * @since  0.9.14
	 * @return string[]
	 */
	public function ability_prefixes(): array {
		return array();
	}

	/**
	 * @since  0.9.14
	 * @return bool
	 */
	public function is_active(): bool {
		return GeoDirectory_Guard::is_available();
	}
}
