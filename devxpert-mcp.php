<?php
/**
 * Instantiates the Devxpert MCP plugin
 *
 * @package Devxpert_MCP
 */

namespace Devxpert_MCP;

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://devxpert.com/
 * @since             0.0.1
 * @package           Devxpert_MCP
 *
 * @wordpress-plugin
 * Plugin Name: Devxpert MCP
 * Plugin URI: https://devxpert.com/
 * Description: WordPress MCP server and admin for MCP Adapter: multiple servers, access control and one-click connectors for Claude, ChatGPT, Gemini, Grok and Cursor.
 * Version: 0.4.9
 * Requires at least: 6.9
 * Requires PHP: 8.1
 * Author: Devxpert
 * Author URI: https://devxpert.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: devxpert-mcp
 * Domain Path: /languages
 *
 * @package Devxpert_MCP
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Currently plugin version.
 * Start at version 0.0.1 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'DEVXPERT_MCP_PLUGIN_FILE', __FILE__ );

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/activator.php
 */
function devxpert_mcp_activate() {
	// FR-011: Load the vendor autoloader before the Activator so BerlinDB Kern
	// base classes and the four Database\<Module>\Query FQNs autoload cleanly
	// during activation — `plugins_loaded` (where Main::__construct() normally
	// registers the vendor autoloader) has not yet fired at this point.
	// The priority-1 pre-guard on `activate_<plugin>` (below) provides the
	// fail-early wp_die() on a missing vendor install (DEV4 / D15 / B14).
	require_once __DIR__ . '/vendor/autoload_packages.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/Activator.php';
	// Rebrand data migration first, so activation upgrades the migrated tables.
	require_once plugin_dir_path( __FILE__ ) . 'includes/Database/RebrandMigration.php';
	Includes\Database\RebrandMigration::instance()->maybe_run();

	Includes\Activator::activate();

	// Devxpert Pro module (bundled in pro/), only when switched on.
	if ( get_option( 'devxpert_pro_active' ) ) {
		require_once __DIR__ . '/pro/devxpert-pro.php';
		if ( function_exists( '\Devxpert_Pro\devxpert_pro_activate' ) ) {
			\Devxpert_Pro\devxpert_pro_activate();
		}
	}

	// F069 T014 — Set the one-shot redirect signal so the very next admin
	// page load lands the activating admin on the Quick Connect via Devxpert wizard step 1.
	// Consumed by ActivationRedirect::maybe_redirect() on `admin_init` @ 5.
	// Short TTL (30s) so a WP-CLI activation without a subsequent admin
	// request lets the signal expire naturally instead of ambushing the
	// operator on their next unrelated admin visit hours later.
	// function_exists() guard is defensive: WordPress guarantees set_transient
	// is loaded here (we're running under the WP activation lifecycle), but a
	// broken WP core install would fatal before this — cheap belt-and-suspenders.
	if ( function_exists( 'set_transient' ) ) {
		set_transient( 'devxpert_mcp_quick_connect_do_redirect', '1', 30 );
	}
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/deactivator.php
 */
function devxpert_mcp_deactivate() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/Deactivator.php';
	Includes\Deactivator::deactivate();

	if ( function_exists( '\Devxpert_Pro\devxpert_pro_deactivate' ) ) {
		\Devxpert_Pro\devxpert_pro_deactivate();
	}
}

register_activation_hook( __FILE__, 'Devxpert_MCP\devxpert_mcp_activate' );
register_deactivation_hook( __FILE__, 'Devxpert_MCP\devxpert_mcp_deactivate' );

/**
 * Pre-activation vendor autoload guard (FR-030).
 *
 * Registered at priority 1 on the WordPress-internal `activate_<plugin>` action
 * so it runs BEFORE the default-priority-10 callback registered by the
 * register_activation_hook above. Without this priority shift the existing
 * callback would fatal on a missing-vendor install and never reach this guard.
 *
 * Mirrors the reference pattern from `devxpert-abilities-manager` Feature 038.
 */
add_action(
	'activate_' . plugin_basename( __FILE__ ),
	static function () {
		if ( ! file_exists( __DIR__ . '/vendor/autoload_packages.php' ) ) {
			wp_die(
				esc_html__(
					'Devxpert MCP cannot activate: the Composer autoloader is missing. Run "composer install" inside the plugin directory and try again.',
					'devxpert-mcp'
				)
			);
		}
	},
	1
);

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
/**
 * Zoctech → Devxpert rebrand: move legacy tables, options and identifiers to
 * their Devxpert names. Must run before Main is constructed, because Main
 * instantiates BerlinDB tables that would otherwise be created empty.
 * A no-op once the done flag is set.
 */
require_once plugin_dir_path( __FILE__ ) . 'includes/Database/RebrandMigration.php';
Includes\Database\RebrandMigration::instance()->maybe_run();

require plugin_dir_path( __FILE__ ) . 'includes/Main.php';

use Devxpert_MCP\Includes\Main;

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    0.0.1
 */
function devxpert_mcp_run() {

	$plugin = Main::instance();

	/**
	 * Run this plugin on the plugins_loaded functions
	 */
	add_action( 'plugins_loaded', array( $plugin, 'run' ), 0 );
}

/**
 * Bootstrap the shared `devxpert-co/main-menu` top-level menu host (FR-029).
 *
 * Registered at plugins_loaded priority 0 so the shared parent menu exists
 * before any plugin's admin_menu hooks fire on default priority 10. The
 * `did_action()` guard makes the bootstrap idempotent across multiple
 * Devxpert plugins consuming the same shared menu. The `class_exists()` guard
 * provides Constitution §V Integration Resilience graceful degradation when
 * the package is absent — submenus simply won't have a parent rather than
 * fataling.
 *
 * Accepted deviation from architecture constraint A1 per FR-031 / D15 / DEV4:
 * the bootstrap lives in the plugin entry file rather than in includes/Main.php
 * because the host menu must be the canonical owner of the shared parent menu,
 * independent of any single consuming plugin's internal Loader. Mirrors
 * `devxpert-abilities-manager` Feature 038 `DEC-EXTERNAL-PACKAGE-HOOK-CTOR`.
 * See docs/memory/DECISIONS.md D15 for the full pattern rationale.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( did_action( 'devxpert_main_menu_bootstrapped' ) ) {
			return;
		}
		if ( class_exists( \Devxpert_Main_Menu\SettingsPage::class ) ) {
			new \Devxpert_Main_Menu\SettingsPage();
			do_action( 'devxpert_main_menu_bootstrapped' );
		}
	},
	0
);

devxpert_mcp_run();

/**
 * Devxpert Pro module: Fleet, n8n, MCP embeds, membership access-control
 * providers and the extra integration abilities. Formerly a separate plugin.
 * Loads only after an administrator presses "Activate Pro" on the Devxpert
 * dashboard (see Admin\Partials\ProActivation).
 */
if ( get_option( 'devxpert_pro_active' ) ) {
	require_once __DIR__ . '/pro/devxpert-pro.php';
}
