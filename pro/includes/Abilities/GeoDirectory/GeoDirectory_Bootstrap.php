<?php
/**
 * GeoDirectory integration bootstrap.
 *
 * Owns the three lifecycle steps for the devxpert-geodirectory ability suite
 * (abilities register as `geodirectory/<slug>`):
 *   - `is_available()`: `class_exists( '\GeoDirectory' )` probe.
 *   - `register_category()`: delegates to the frozen `Category_Registrar`.
 *   - `register_abilities()`: instantiates the ability classes.
 *
 * Add-on-specific abilities are gated inside `register_abilities()` on their
 * own probes (Location Manager, Custom Post Types, Pricing Manager) — the
 * nested-gate pattern established for WooCommerce-Emails inside MailerPress Pro
 * (A11). One integration bootstrap, several conditional tranches, so a site
 * with core GeoDirectory only never sees an ability it cannot run.
 *
 * Registered from `Devxpert_Pro_Abilities_Bootstrap::integrations()`.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Abilities\GeoDirectory
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory;

use Devxpert_Pro\Includes\Abilities\Contracts\Integration_Bootstrap;

defined( 'ABSPATH' ) || exit;

final class GeoDirectory_Bootstrap implements Integration_Bootstrap {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function is_available(): bool {
		return GeoDirectory_Guard::is_available();
	}

	public function register_category(): void {
		Category_Registrar::instance()->register();
	}

	public function register_abilities(): void {
		// Tier 1 — orientation + read-only discovery.
		new Directory\Get_Directory_Overview();
		new Fields\List_Listing_Fields();

		// Tier 1 — listing reads.
		new Listings\List_Listings();
		new Listings\Get_Listing();

		// Tier 2 — listing writes.
		new Listings\Create_Listing();
		new Listings\Update_Listing();
		new Listings\Delete_Listing();

		// Tier 3 — page building. None of this surface is REST-exposed, so
		// these dispatch through GeoDirectory's PHP APIs instead.
		new Blocks\List_Display_Blocks();
		new Pages\List_Directory_Pages();
		new Pages\Assign_Directory_Page();
		new Tabs\List_Listing_Tabs();
		new Tabs\Manage_Listing_Tab();
		new Tabs\Delete_Listing_Tab();
		new Fields\Manage_Listing_Field();
		new Fields\Delete_Listing_Field();
		new Sorting\List_Sort_Options();
		new Sorting\Manage_Sort_Option();
		new Sorting\Delete_Sort_Option();

		// Tier 4 — add-on-gated tranches (A11 nested-gate pattern). A site
		// running core GeoDirectory only never sees an ability it cannot run,
		// and the abilities themselves still re-check at execute time because
		// an add-on can be deactivated between registration and invocation.
		if ( GeoDirectory_Guard::has_location_manager() ) {
			new Locations\List_Locations();
			new Locations\Manage_Location();
			new Locations\Delete_Location();
		}

		if ( GeoDirectory_Guard::has_pricing() ) {
			new Pricing\List_Packages();
			new Pricing\Manage_Package();
			new Pricing\Delete_Package();
			new Pricing\Get_Listing_Package();
		}
	}
}
