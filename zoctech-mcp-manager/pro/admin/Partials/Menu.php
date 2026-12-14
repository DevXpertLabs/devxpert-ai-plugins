<?php
/**
 * AI Connectors — Plugins-screen action link.
 *
 * Wired from `\Zoctech_Pro\Includes\Main::define_admin_hooks`
 * via the Loader. Side-effect-free at construction time (Architecture
 * Principle A1 — no add_action/add_filter in the constructor).
 *
 * The custom landing page + its render logic were removed in 0.7.0 —
 * the single visible submenu row is now Freemius's Account page, relabeled
 * to "Pro" in `Includes\Main::group_freemius_under_connectors_header`.
 *
 * @package Zoctech_Pro
 * @since   0.3.0
 */

namespace Zoctech_Pro\Admin\Partials;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the "Settings" plugin-row action link on wp-admin's Plugins screen.
 *
 * @since 0.3.0
 */
class Menu {

	/**
	 * Plugin slug — kept for symmetry with the boilerplate shape.
	 *
	 * @var string
	 * @since 0.3.0
	 */
	private $plugin_name;

	/**
	 * Plugin version — kept for symmetry with the boilerplate shape.
	 *
	 * @var string
	 * @since 0.3.0
	 */
	private $version;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_name Plugin slug.
	 * @param string $version     Plugin version.
	 * @since 0.3.0
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Prepend a "Settings" link that opens the Connectors (Freemius account)
	 * page to this plugin's row on wp-admin's Plugins screen.
	 *
	 * Bound to the `plugin_action_links` filter by the caller with
	 * priority 1000 + 2 args so the entry sits after existing links
	 * without stomping on other plugins' entries.
	 *
	 * @param array<string,string> $links The current plugin action links.
	 * @param string               $file  The plugin file being processed.
	 * @return array<string,string>
	 * @since 0.3.0
	 */
	public function plugin_action_links( $links, $file ) {
		if ( \ZOCTECH_PRO_PLUGIN_BASENAME !== $file ) {
			return $links;
		}

		return array_merge(
			$links,
			array(
				'settings' => sprintf(
					'<a href="%s">%s</a>',
					esc_url( admin_url( 'admin.php?page=zoctech_mcp_manager' ) ),
					esc_html__( 'Settings', 'zoctech-pro' )
				),
			)
		);
	}
}
