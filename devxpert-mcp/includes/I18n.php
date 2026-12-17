<?php
namespace Devxpert_MCP\Includes;

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

/**
 * Define the internationalization functionality
 *
 * @package    Devxpert_MCP
 * @subpackage Devxpert_MCP/includes
 */
class I18n {

	/**
	 * Actually load the plugin textdomain on `init`
	 */
	public function do_load_textdomain() {
		load_plugin_textdomain(
			'devxpert-mcp',
			false,
			plugin_basename( dirname( \DEVXPERT_MCP_PLUGIN_FILE ) ) . '/languages/'
		);
	}
}
