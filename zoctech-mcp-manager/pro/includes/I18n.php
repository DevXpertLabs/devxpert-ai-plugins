<?php
namespace Zoctech_Pro\Includes;

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Define the internationalization functionality
 *
 * @package    Zoctech_Pro
 * @subpackage Zoctech_Pro/includes
 */
class I18n {

	/**
	 * Actually load the plugin textdomain on `init`
	 */
	public function do_load_textdomain() {
		load_plugin_textdomain(
			'zoctech-pro',
			false,
			plugin_basename( dirname( \ZOCTECH_PRO_PLUGIN_FILE ) ) . '/languages/'
		);
	}
}
