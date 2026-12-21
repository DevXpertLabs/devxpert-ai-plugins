<?php
/**
 * The frame around every Devxpert MCP screen: header and side navigation.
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
	 * Print the header and navigation, and open the content column.
	 *
	 * @since  0.5.0
	 * @param  string $current Navigation key of the page being rendered.
	 * @return void
	 */
	public function open( string $current ): void {
		echo '<div class="devxpert-app"><div class="devxpert-app__header">';
		printf(
			'<a class="devxpert-app__name" href="%1$s">%2$s</a><a class="button button-primary" href="%3$s">%4$s</a></div>',
			esc_url( self::url( self::HOME ) ),
			esc_html__( 'Devxpert MCP', 'devxpert-mcp' ),
			esc_url( self::wizard_url() ),
			esc_html__( 'Connect an AI client', 'devxpert-mcp' )
		);

		printf(
			'<nav class="devxpert-app__nav" aria-label="%s"><ul>',
			esc_attr__( 'Devxpert MCP', 'devxpert-mcp' )
		);
		foreach ( self::items() as $key => $item ) {
			printf(
				'<li><a class="devxpert-app__link" href="%1$s"%2$s><span class="dashicons %3$s" aria-hidden="true"></span>%4$s</a></li>',
				esc_url( self::url( $key ) ),
				$key === $current ? ' aria-current="page"' : '',
				esc_attr( $item['icon'] ),
				esc_html( $item['label'] )
			);
		}
		echo '</ul></nav><div class="devxpert-app__content">';
	}

	/**
	 * Close what open() opened.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public function close(): void {
		echo '</div></div>';
	}

	/**
	 * Navigation entries, in display order.
	 *
	 * @return array<string, array{label: string, icon: string, page: string}>
	 */
	private static function items(): array {
		return array(
			self::HOME         => array(
				'label' => __( 'Home', 'devxpert-mcp' ),
				'icon'  => 'dashicons-admin-home',
				'page'  => AdminPageSlugs::HOME,
			),
			self::SERVERS      => array(
				'label' => __( 'Servers', 'devxpert-mcp' ),
				'icon'  => 'dashicons-networking',
				'page'  => AdminPageSlugs::PARENT,
			),
			self::CLIENTS      => array(
				'label' => __( 'Clients', 'devxpert-mcp' ),
				'icon'  => 'dashicons-groups',
				'page'  => ClientsPage::PAGE_SLUG,
			),
			self::ACTIVITY     => array(
				'label' => __( 'Activity', 'devxpert-mcp' ),
				'icon'  => 'dashicons-list-view',
				'page'  => ActivityLogPage::PAGE_SLUG,
			),
			self::TROUBLESHOOT => array(
				'label' => __( 'Troubleshoot', 'devxpert-mcp' ),
				'icon'  => 'dashicons-sos',
				'page'  => TroubleshootPage::PAGE_SLUG,
			),
			self::SETTINGS     => array(
				'label' => __( 'Settings', 'devxpert-mcp' ),
				'icon'  => 'dashicons-admin-generic',
				'page'  => SettingsPage::SETTINGS_SLUG . '&tab=' . SettingsMenu::TAB_SLUG,
			),
		);
	}
}
