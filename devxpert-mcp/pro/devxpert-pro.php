<?php
/**
 * Devxpert Pro module.
 *
 * The former standalone Devxpert Pro plugin, now shipped inside Devxpert MCP
 * Manager. The main plugin file requires this once; activation and
 * deactivation are driven from there. Classes autoload through MCP Manager's
 * Composer autoloader (`Devxpert_Pro\Includes\` → pro/includes/,
 * `Devxpert_Pro\Admin\` → pro/admin/).
 *
 * @package Devxpert_Pro
 */

namespace Devxpert_Pro;

use Devxpert_Pro\Includes\Main;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

if ( defined( 'DEVXPERT_PRO_PLUGIN_FILE' ) ) {
	// Already loaded (for example, an old standalone copy is still active).
	return;
}

// Licence stub (`devxpert_pro()`): every feature is enabled.
require_once __DIR__ . '/includes/freemius-init.php';

define( 'DEVXPERT_PRO_PLUGIN_FILE', __FILE__ );

/**
 * Runs from MCP Manager's activation hook.
 *
 * @return void
 */
function devxpert_pro_activate() {
	require_once __DIR__ . '/includes/Activator.php';
	Includes\Activator::activate();
}

/**
 * Runs from MCP Manager's deactivation hook.
 *
 * @return void
 */
function devxpert_pro_deactivate() {
	require_once __DIR__ . '/includes/Deactivator.php';
	Includes\Deactivator::deactivate();
}

require __DIR__ . '/includes/Main.php';

add_action( 'plugins_loaded', array( Main::instance(), 'run' ), 0 );
