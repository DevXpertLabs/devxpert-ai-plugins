<?php

namespace Devxpert_Main_Menu;

/**
 * Registers the Devxpert parent menu and its shared submenus (Settings, Notices).
 *
 * Parent menu is registered at the default admin_menu priority (10).
 * Settings is registered at priority 20 so it lands right after the Dashboard.
 * Notices is registered at priority 25. It always registers the page (so
 * direct URL visits render the "All clear" empty state); when no notices
 * exist the sidebar entry is hidden via a small inline CSS block printed
 * to admin_head.
 * Add-ons is registered at priority 1000. Like Notices, the page always
 * registers and its sidebar row is hidden via CSS when the add-ons list
 * is empty.
 * Consultations is registered at priority 1010 so it lands after Add-ons.
 * `enforce_order()` then runs at 1100 and puts the whole group into the
 * intended order — see that method for why those priorities, and why the
 * hidden Add-ons row still has a job.
 */
class MenuRegistrar {

	/** @var string */
	private $parent_slug;

	/** @var string */
	private $settings_slug;

	/** @var string */
	private $notices_slug;

	/** @var DashboardRenderer */
	private $dashboard_renderer;

	/** @var TabbedPageRenderer */
	private $settings_renderer;

	/** @var NoticesPageRenderer */
	private $notices_renderer;

	/** @var Notices */
	private $notices;

	/** @var string|null Hook suffix returned by the Settings add_submenu_page(). */
	private $hook_suffix = null;

	/** @var string|null Hook suffix returned by the Notices add_submenu_page(). */
	private $notices_hook_suffix = null;

	public function __construct(
		string $parent_slug,
		string $settings_slug,
		string $notices_slug,
		DashboardRenderer $dashboard_renderer,
		TabbedPageRenderer $settings_renderer,
		NoticesPageRenderer $notices_renderer,
		Notices $notices
	) {
		$this->parent_slug            = $parent_slug;
		$this->settings_slug          = $settings_slug;
		$this->notices_slug           = $notices_slug;
		$this->dashboard_renderer     = $dashboard_renderer;
		$this->settings_renderer      = $settings_renderer;
		$this->notices_renderer       = $notices_renderer;
		$this->notices                = $notices;
	}

	public function register_parent(): void {
		add_menu_page(
			__( 'Devxpert', 'devxpert-mcp' ),
			__( 'Devxpert', 'devxpert-mcp' ),
			'manage_options',
			$this->parent_slug,
			[ $this->dashboard_renderer, 'render' ]
		);
	}

	public function register_settings_submenu(): void {
		$this->hook_suffix = add_submenu_page(
			$this->parent_slug,
			__( 'Settings', 'devxpert-mcp' ),
			__( 'Settings', 'devxpert-mcp' ),
			'manage_options',
			$this->settings_slug,
			[ $this->settings_renderer, 'render' ]
		);
	}

	/**
	 * Register the Notices submenu. The page is always attached to the
	 * Devxpert parent so both the sidebar link and a direct visit to
	 * admin.php?page={notices_slug} work. When notices exist, the menu
	 * title includes a count bubble styled the same as WordPress core's
	 * plugin-update badge. When there are no notices, the sidebar row is
	 * hidden via a small inline CSS block printed on admin_head — the page
	 * itself remains reachable and renders the "All clear" empty state.
	 *
	 * We use CSS rather than remove_submenu_page(), because removing the
	 * entry desyncs get_admin_page_parent() / $_registered_pages and causes
	 * user_can_access_admin_page() to reject the request with "not allowed".
	 */
	public function register_notices_submenu(): void {
		$count = $this->notices->count();

		if ( $count > 0 ) {
			$menu_title = sprintf(
				/* translators: %s: notice count HTML bubble */
				__( 'Notices %s', 'devxpert-mcp' ),
				'<span class="awaiting-mod devxpert-notices-count count-' . absint( $count ) . '"><span class="devxpert-notices-count-num">'
					. esc_html( number_format_i18n( $count ) )
					. '</span></span>'
			);
		} else {
			$menu_title = __( 'Notices', 'devxpert-mcp' );
		}

		$this->notices_hook_suffix = add_submenu_page(
			$this->parent_slug,
			__( 'Notices', 'devxpert-mcp' ),
			$menu_title,
			'manage_options',
			$this->notices_slug,
			[ $this->notices_renderer, 'render' ]
		);

		if ( 0 === $count ) {
			add_action( 'admin_head', [ $this, 'print_notices_hide_css' ] );
		}
	}

	/**
	 * Hide the empty Notices row from the Devxpert submenu. Printed only
	 * when the notice count is zero.
	 */
	public function print_notices_hide_css(): void {
		$this->print_submenu_hide_css( $this->notices_slug, 'devxpert-hide-empty-notices' );
	}

	/**
	 * Print a scoped inline rule collapsing the sidebar <li> that links to
	 * the given submenu slug. Uses :has() (supported in all evergreen
	 * browsers) to hit the <li> rather than the anchor, so no orphan bullet
	 * is left behind.
	 */
	private function print_submenu_hide_css( string $slug, string $style_id ): void {
		printf(
			"<style id=\"%s\">#adminmenu .wp-submenu li:has(> a[href=\"%s\"]){display:none;}</style>\n",
			esc_attr( $style_id ),
			esc_attr( 'admin.php?page=' . $slug )
		);
	}

	public function get_hook_suffix(): ?string {
		return $this->hook_suffix;
	}

	public function get_notices_hook_suffix(): ?string {
		return $this->notices_hook_suffix;
	}

	/**
	 * Put the Devxpert submenu into one deliberate order.
	 *
	 * ## Why this lives here
	 *
	 * Five repositories register pages under this one parent — this package,
	 * the Abilities Manager, the MCP Manager, Devxpert Pro, and Freemius on
	 * Pro's behalf. Each chose an `admin_menu` priority in isolation, so the
	 * order a site ends up with is an accident of which numbers happened to
	 * be picked and which plugins happen to be active. Nobody could state the
	 * intended order, because no file contained it.
	 *
	 * This package owns the parent menu, so it is the only honest home for
	 * the answer. The list below IS the intended order, in one place, and
	 * `devxpert_menu_order` lets a site or a later plugin change it without a
	 * release here.
	 *
	 * ## Priority 1100
	 *
	 * After everything that registers a page — Consultations is the latest at
	 * 1010 — and before `PHP_INT_MAX`, which Devxpert Pro uses to group its
	 * Freemius rows. That grouping lifts `devxpert-pro-account` out and
	 * re-inserts it directly after the Add-ons entry, so Add-ons appears in
	 * the list below immediately before Pro: the row itself is hidden by CSS,
	 * and its only remaining job is to be the anchor that puts Pro in the
	 * right place. Fighting that would mean two passes arguing; placing the
	 * anchor correctly means they agree.
	 *
	 * ## Unknown entries are kept, never dropped
	 *
	 * Anything not named below keeps its relative order and follows the named
	 * entries. A plugin this package has never heard of must not lose its
	 * page because it was not in a list written before it existed.
	 *
	 * @since 0.0.38
	 * @return void
	 */
	public function enforce_order(): void {
		global $submenu;

		if ( empty( $submenu[ $this->parent_slug ] ) || ! is_array( $submenu[ $this->parent_slug ] ) ) {
			return;
		}

		/**
		 * The intended order of the Devxpert submenu, as page slugs.
		 *
		 * A value matches a slug exactly, or — for a page registered as a full
		 * `admin.php?...` URL rather than a bare slug, as Quick Connect is —
		 * as a substring of it.
		 *
		 * @since 0.0.38
		 *
		 * @param string[] $order Page slugs, in the order they should appear.
		 */
		$order = (array) apply_filters(
			'devxpert_menu_order',
			array(
				$this->parent_slug,           // Devxpert — WordPress repeats the parent as the first row.
				'quick-connect',              // Connect — registered as a URL, matched by substring.
				'devxpert_mcp',       // MCP
				'devxpert-abilities-manager', // Abilities
				'devxpert-integrations',      // Integrations
				'devxpert-pro-fleet',         // Fleet
				'devxpert-settings',          // Settings
				'devxpert_mcp_logs',          // Logs
				'devxpert-notices',           // Notices
				'devxpert_mcp_troubleshoot',  // Troubleshoot
				'devxpert-pro-account',       // Pro
			)
		);

		$entries = array_values( $submenu[ $this->parent_slug ] );
		$taken   = array();
		$placed  = array();

		// Exact matches first, across the WHOLE list, before any substring
		// matching runs. Otherwise `devxpert_mcp` would claim Quick
		// Connect, whose URL contains it, and the real MCP page would be left
		// to fall through to the unknown pile.
		foreach ( $order as $position => $slug ) {
			foreach ( $entries as $i => $entry ) {
				if ( isset( $taken[ $i ] ) || ! isset( $entry[2] ) ) {
					continue;
				}

				if ( (string) $entry[2] === $slug ) {
					$placed[ $position ] = $entry;
					$taken[ $i ]         = true;
					break;
				}
			}
		}

		foreach ( $order as $position => $slug ) {
			if ( isset( $placed[ $position ] ) ) {
				continue;
			}

			foreach ( $entries as $i => $entry ) {
				if ( isset( $taken[ $i ] ) || ! isset( $entry[2] ) ) {
					continue;
				}

				if ( false !== strpos( (string) $entry[2], $slug ) ) {
					$placed[ $position ] = $entry;
					$taken[ $i ]         = true;
					break;
				}
			}
		}

		ksort( $placed );

		$ordered = array_values( $placed );

		// Everything this list did not name, in the order it already had.
		foreach ( $entries as $i => $entry ) {
			if ( ! isset( $taken[ $i ] ) ) {
				$ordered[] = $entry;
			}
		}

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering this package's own parent menu is the point of the method.
		$submenu[ $this->parent_slug ] = $ordered;
	}
}
