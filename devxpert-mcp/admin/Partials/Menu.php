<?php
/**
 * MCP Manager admin menu — top-level + submenus + plugin action link.
 *
 * @package Devxpert_MCP
 * @subpackage Admin\Partials
 */

namespace Devxpert_MCP\Admin\Partials;

use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;
use Devxpert_Main_Menu\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's admin surface as SUBMENUS under the shared `devxpert`
 * top-level menu (owned by the devxpert-co/main-menu package, namespace
 * \Devxpert_Main_Menu\). Submenus: MCP Manager (main) and Access Control
 * (conditional). Also registers the "Settings" plugin-action link on the
 * Plugins screen.
 *
 * Per FR-018 / FR-019 / FR-020 / FR-021 (Feature 010, 2026-07-02).
 *
 * URL slug `devxpert_mcp` is PRESERVED (CONSTRAINT 5 / FR-019) — submenu
 * URLs resolve identically to top-level URLs (?page=<slug>).
 *
 * Constitution: singleton + private __construct + zero add_action/add_filter.
 * Hooks wired by Includes\Main::define_admin_hooks() targeting register_submenu().
 *
 * Page slugs live in Includes\Utilities\AdminPageSlugs (RT-1, 2026-06-17)
 * so list tables and Settings don't depend on this sibling for constants.
 */
class Menu {

	/** @var Menu|null */
	protected static $_instance = null;

	/** @var string */
	private $plugin_name;

	/** @var string */
	private $version;

	/**
	 * Return the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {
		$this->plugin_name = DEVXPERT_MCP_PLUGIN_NAME_SLUG;
		$this->version     = DEVXPERT_MCP_VERSION;
	}

	/**
	 * Register the server list under the shared `devxpert` parent menu.
	 *
	 * AppShell::hide_framed_submenus() later takes it out of the visible menu:
	 * HomePage is the plugin's one entry, and the frame's own navigation links
	 * here. It is still registered because WordPress only opens pages it finds
	 * in the menu.
	 *
	 * Rendering is delegated to Settings::instance(), which owns the list,
	 * create and edit screens and the wizard. The parent menu itself comes from
	 * \Devxpert_Main_Menu\SettingsPage (FR-029 / D15 / DEV4).
	 *
	 * @return void
	 */
	public function register_submenu(): void {
		$settings = Settings::instance();

		add_submenu_page(
			SettingsPage::PARENT_SLUG,
			__( 'MCP Servers', 'devxpert-mcp' ),
			__( 'MCP Servers', 'devxpert-mcp' ),
			'manage_options',
			AdminPageSlugs::PARENT,
			array( $settings, 'render_list_page' ),
			2
		);
	}

	/**
	 * Prepend a "Settings" action link to the plugin's row on the Plugins screen.
	 * Wired via `plugin_action_links_<basename>` so this callback only fires
	 * for this plugin (FR-003).
	 *
	 * S5/B6: admin_url() output is wrapped with esc_url() at the boundary.
	 *
	 * @param array<int|string, string> $links Existing action links.
	 * @return array<int|string, string> Modified links.
	 */
	public function plugin_action_links( $links ): array {
		// Settings link targets the shared Devxpert Settings page with the MCP
		// tab preselected. Servers and Quick Connect are reached from the
		// Devxpert admin menu; the tab body no longer carries a sub-nav.
		$settings_url  = esc_url(
			admin_url(
				'admin.php?page=' . SettingsPage::SETTINGS_SLUG
				. '&tab=' . SettingsMenu::TAB_SLUG
			)
		);
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			$settings_url,
			esc_html__( 'Settings', 'devxpert-mcp' )
		);

		$quick_connect_url  = esc_url(
			admin_url( 'admin.php?page=' . AdminPageSlugs::PARENT . '&quick-connect=1&step=1&server=1' )
		);
		$quick_connect_link = sprintf(
			'<a href="%s">%s</a>',
			$quick_connect_url,
			esc_html__( 'Connect via Devxpert', 'devxpert-mcp' )
		);

		// Prepend Connect via Devxpert first, then Settings, so the final row order
		// reads Settings | Connect via Devxpert | Deactivate | Download (F072 FR-002).
		array_unshift( $links, $quick_connect_link );
		array_unshift( $links, $settings_link );

		return $links;
	}
}
