<?php
/**
 * The frame around every Devxpert MCP screen: side menu and content column.
 *
 * Pages call open() before their own `.wrap` and close() after it. The pages
 * keep their markup, mount points and URLs; only the frame is shared.
 *
 * @package Devxpert_MCP
 * @subpackage Devxpert_MCP/admin/Partials
 * @since   0.5.0
 */

namespace Devxpert_MCP\Admin\Partials;

use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;
use Devxpert_MCP\Includes\Utilities\AppRole;
use Devxpert_MCP\Public\Partials\AppPage;
use Devxpert_Main_Menu\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the app frame. Hook wiring lives in Main.php per A1.
 */
final class AppShell {

	/** Navigation keys. Pages pass one of these to open(). */
	public const HOME         = 'home';
	public const SERVERS      = 'servers';
	public const CLIENTS      = 'clients';
	public const ACTIVITY     = 'activity';
	public const TROUBLESHOOT = 'troubleshoot';
	public const SETTINGS     = 'settings';
	public const ABILITIES    = 'abilities';
	public const INTEGRATIONS = 'integrations';

	/**
	 * How many open() calls are waiting for their close(). The app opens the
	 * frame itself, and the pages inside it still call open() and close().
	 *
	 * @var int
	 */
	private $depth = 0;

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	protected static $_instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/** Private constructor: use instance(). */
	private function __construct() {}

	/**
	 * URL of the setup wizard.
	 *
	 * @since  0.5.0
	 * @return string Unescaped URL.
	 */
	public static function wizard_url(): string {
		return admin_url( 'admin.php?page=' . AdminPageSlugs::PARENT . '&quick-connect=1&step=1' );
	}

	/**
	 * URL of the page behind one navigation key.
	 *
	 * @since  0.5.0
	 * @param  string $key Navigation key.
	 * @return string Unescaped URL. Falls back to Home for an unknown key.
	 */
	public static function url( string $key ): string {
		$items = self::items();
		$item  = $items[ $key ] ?? $items[ self::HOME ];
		return admin_url( 'admin.php?page=' . $item['page'] );
	}

	/**
	 * `?page=` slugs that render inside the frame.
	 *
	 * Settings is absent: that page belongs to every Devxpert plugin.
	 *
	 * @since  0.5.0
	 * @return string[]
	 */
	public static function page_slugs(): array {
		return array(
			AdminPageSlugs::HOME,
			AdminPageSlugs::PARENT,
			ClientsPage::PAGE_SLUG,
			ActivityLogPage::PAGE_SLUG,
			TroubleshootPage::PAGE_SLUG,
		);
	}

	/**
	 * `?page=` slugs the app can show: the framed pages, plus shared Devxpert
	 * pages that also exist in wp-admin.
	 *
	 * @since  0.5.0
	 * @return string[]
	 */
	public static function app_page_slugs(): array {
		$slugs = array( SettingsPage::SETTINGS_SLUG );
		foreach ( self::items() as $item ) {
			$slugs[] = $item['page'];
		}
		return array_values( array_unique( array_merge( self::page_slugs(), $slugs ) ) );
	}

	/**
	 * Navigation key of a page, or Home when it has none.
	 *
	 * @since  0.5.0
	 * @param  string $page `?page=` slug.
	 * @return string
	 */
	public static function key_for_page( string $page ): string {
		foreach ( self::items() as $key => $item ) {
			if ( strtok( $item['page'], '&' ) === $page ) {
				return $key;
			}
		}
		return self::HOME;
	}

	/**
	 * Take the framed pages out of the wp-admin menu, leaving Home.
	 *
	 * Runs on `admin_head`, not `admin_menu`: WordPress decides whether a user
	 * may open a page by looking it up in the menu, so removing it any earlier
	 * would turn every old link into "you are not allowed to access this page".
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public function hide_framed_submenus(): void {
		foreach ( self::page_slugs() as $slug ) {
			if ( AdminPageSlugs::HOME !== $slug ) {
				remove_submenu_page( SettingsPage::PARENT_SLUG, $slug );
			}
		}
	}

	/**
	 * Put Home where the server list used to sit in the shared menu.
	 *
	 * The shared menu orders entries by slug and drops unknown ones to the end.
	 *
	 * @since  0.5.0
	 * @param  mixed $order Page slugs in display order.
	 * @return string[]
	 */
	public function order_menu( $order ): array {
		$order = array_values( array_filter( (array) $order, 'is_string' ) );
		$index = array_search( AdminPageSlugs::PARENT, $order, true );
		array_splice( $order, false === $index ? 0 : (int) $index, 0, array( AdminPageSlugs::HOME ) );
		return $order;
	}

	/**
	 * Keep the MCP menu entry highlighted on every framed page.
	 *
	 * @since  0.5.0
	 * @param  string|null $submenu_file Current submenu slug.
	 * @return string|null
	 */
	public function highlight_submenu( $submenu_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return in_array( $page, self::page_slugs(), true ) ? AdminPageSlugs::HOME : $submenu_file;
	}

	/**
	 * Print the side menu and open the content column.
	 *
	 * @since  0.5.0
	 * @param  string $current Navigation key of the page being rendered.
	 * @return void
	 */
	public function open( string $current ): void {
		if ( ++$this->depth > 1 ) {
			return;
		}
		// The section modifier lets a screen style what only it renders, such
		// as the Settings page's Settings API forms.
		printf(
			'<div class="devxpert-app devxpert-app--%5$s"><header class="devxpert-app__side"><div class="devxpert-app__brand"><a class="devxpert-app__name" href="%1$s">%2$s</a><a class="devxpert-app__site" href="%3$s">%4$s</a></div>',
			esc_url( self::url( self::HOME ) ),
			esc_html__( 'Devxpert', 'devxpert-mcp' ),
			esc_url( home_url( '/' ) ),
			esc_html( get_bloginfo( 'name' ) ),
			esc_attr( sanitize_html_class( $current ) )
		);
		printf(
			'<button type="button" class="devxpert-app__toggle" aria-expanded="false" aria-controls="devxpert-app-nav">%1$s</button><nav id="devxpert-app-nav" class="devxpert-app__nav" aria-label="%2$s"><ul>',
			esc_html__( 'Menu', 'devxpert-mcp' ),
			esc_attr__( 'Devxpert', 'devxpert-mcp' )
		);
		foreach ( self::items() as $key => $item ) {
			$this->print_link( self::url( $key ), $item['label'], $key === $current );
		}
		echo '</ul>';
		$this->print_account_links();
		echo '</nav></header><main class="devxpert-app__content">';
	}

	/**
	 * Close what open() opened.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public function close(): void {
		if ( --$this->depth > 0 ) {
			return;
		}
		echo '</main></div>';
		wp_print_inline_script_tag( "document.querySelector('.devxpert-app__toggle').addEventListener('click',function(){this.setAttribute('aria-expanded',this.getAttribute('aria-expanded')==='true'?'false':'true');});" );
	}

	/**
	 * Print the signed-in user's links at the end of the navigation.
	 *
	 * @return void
	 */
	private function print_account_links(): void {
		echo '<ul class="devxpert-app__account">';
		if ( ! AppRole::is_app_only() ) {
			$this->print_link( admin_url(), __( 'WordPress admin', 'devxpert-mcp' ) );
		}
		$this->print_link( get_edit_profile_url(), wp_get_current_user()->display_name );
		$this->print_link( wp_logout_url( AppPage::url() ), __( 'Log out', 'devxpert-mcp' ) );
		echo '</ul>';
	}

	/**
	 * Print one menu link.
	 *
	 * Text only: none of the available icons says more than its label.
	 *
	 * @param string $url        Address.
	 * @param string $label      Link text.
	 * @param bool   $is_current Whether it is the open page.
	 * @return void
	 */
	private function print_link( string $url, string $label, bool $is_current = false ): void {
		printf(
			'<li><a class="devxpert-app__link" href="%1$s"%2$s>%3$s</a></li>',
			esc_url( $url ),
			$is_current ? ' aria-current="page"' : '',
			esc_html( $label )
		);
	}

	/**
	 * Navigation entries, in display order.
	 *
	 * @return array<string, array{label: string, page: string}>
	 */
	private static function items(): array {
		$items = array(
			self::HOME         => array(
				'label' => __( 'Home', 'devxpert-mcp' ),
				'page'  => AdminPageSlugs::HOME,
			),
			self::SERVERS      => array(
				'label' => __( 'Servers', 'devxpert-mcp' ),
				'page'  => AdminPageSlugs::PARENT,
			),
			self::CLIENTS      => array(
				'label' => __( 'Clients', 'devxpert-mcp' ),
				'page'  => ClientsPage::PAGE_SLUG,
			),
			self::ACTIVITY     => array(
				'label' => __( 'Activity', 'devxpert-mcp' ),
				'page'  => ActivityLogPage::PAGE_SLUG,
			),
			self::TROUBLESHOOT => array(
				'label' => __( 'Troubleshoot', 'devxpert-mcp' ),
				'page'  => TroubleshootPage::PAGE_SLUG,
			),
			self::SETTINGS     => array(
				'label' => __( 'Settings', 'devxpert-mcp' ),
				'page'  => SettingsPage::SETTINGS_SLUG . '&tab=' . SettingsMenu::TAB_SLUG,
			),
		);

		// Pages of Devxpert Abilities Manager, when it is active.
		if ( defined( 'DEVXPERT_ABILITIES_MANAGER_PLUGIN_FILE' ) ) {
			$abilities = array(
				self::ABILITIES    => array(
					'label' => __( 'Abilities', 'devxpert-mcp' ),
					'page'  => 'devxpert-abilities-manager',
				),
				self::INTEGRATIONS => array(
					'label' => __( 'Integrations', 'devxpert-mcp' ),
					'page'  => 'devxpert-integrations',
				),
			);
			$items     = array_slice( $items, 0, 2, true ) + $abilities + $items;
		}
		return $items;
	}
}
