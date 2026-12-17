<?php
namespace Devxpert_Pro\Includes;

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Define the internationalization functionality
 *
 * @package    Devxpert_Pro
 * @subpackage Devxpert_Pro/includes
 */
class I18n {

	/**
	 * Actually load the plugin textdomain on `init`
	 */
	public function do_load_textdomain() {
		load_plugin_textdomain(
			'devxpert-pro',
			false,
			plugin_basename( dirname( \DEVXPERT_PRO_PLUGIN_FILE ) ) . '/languages/'
		);
	}
}
