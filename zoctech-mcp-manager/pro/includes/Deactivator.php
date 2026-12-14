<?php
namespace Zoctech_Pro\Includes;

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Fired during plugin deactivation
 *
 * @link       https://zoctech.com/
 * @since      0.0.1
 *
 * @package    Zoctech_Pro
 * @subpackage Zoctech_Pro/includes
 */

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      0.0.1
 * @package    Zoctech_Pro
 * @subpackage Zoctech_Pro/includes
 * @author     WPBoilerplate <contact@wpboilerplate.com>
 */
class Deactivator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    0.0.1
	 */
	public static function deactivate() {
		// Nothing to tear down. The OAuth cleanup cron and the discovery
		// rewrite rules belong to zoctech-mcp-manager, whose own Deactivator
		// clears them; this plugin never registers either.
	}
}
