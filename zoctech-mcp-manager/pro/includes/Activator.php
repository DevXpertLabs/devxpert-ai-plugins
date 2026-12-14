<?php
namespace Zoctech_Pro\Includes;

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Fired during plugin activation
 *
 * @link       https://zoctech.com/
 * @since      0.0.1
 *
 * @package    Zoctech_Pro
 * @subpackage Zoctech_Pro/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      0.0.1
 * @package    Zoctech_Pro
 * @subpackage Zoctech_Pro/includes
 * @author     WPBoilerplate <contact@wpboilerplate.com>
 */
class Activator {

	/**
	 * Runs on plugin activation.
	 *
	 * Feature 012 (FR-001): activation no longer hard-fails when
	 * zoctech-mcp-manager is missing. The dependency is surfaced via
	 * an admin notice with an install/activate CTA (see
	 * Main::render_mcp_manager_missing_notice). Premium features stay
	 * gated by the existing class_exists guards in Main.php.
	 *
	 * @return void
	 * @since 0.0.1
	 */
	public static function activate() {
		// zoctech-mcp-manager owns the OAuth server, its database tables, the
		// cleanup cron and the discovery rewrite rules, and its own Activator
		// provisions all of them. This plugin serves no OAuth endpoints and,
		// until Fleet, registered no tables either.
		//
		// The four `zoctech_pro_mcp_*` tables left behind by earlier
		// releases are intentionally untouched — they remain the rollback
		// path for mcp-manager's data migration and are dropped only by
		// uninstall.php, behind its operator opt-in. They are not precedent
		// for the table below: nothing creates them any more.

		// The fleet roster — this plugin's only table. Mirrored on
		// `admin_init` by `Main::reconcile_database_schemas()`, because
		// WordPress skips activation hooks on a plugin UPDATE, so a site that
		// already had this plugin active when Fleet shipped would otherwise
		// get the menu and no table.
		\Zoctech_Pro\Includes\Database\FleetSites\Table::instance()->maybe_upgrade();

		// Drains the pre-release roster option into that table. No-ops on
		// every install that never ran the feature branch.
		\Zoctech_Pro\Includes\Fleet\Roster::maybe_migrate();
	}
}
