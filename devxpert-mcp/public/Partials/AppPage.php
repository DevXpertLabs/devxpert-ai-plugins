<?php
/**
 * The Devxpert app: its own address, login page and layout, outside wp-admin.
 *
 * The screens are the ones registered with add_submenu_page(). This class runs
 * the same steps wp-admin/admin.php runs before a plugin page (admin_menu,
 * admin_init, current screen, assets) and prints its own document around the
 * page callback, without the WordPress menu and toolbar.
 *
 * @package Devxpert_MCP
 * @subpackage Devxpert_MCP/public/Partials
 * @since   0.5.0
 */

namespace Devxpert_MCP\Public\Partials;

use Devxpert_MCP\Admin\Main as AdminMain;
use Devxpert_MCP\Admin\Partials\AppShell;
use Devxpert_MCP\Admin\Partials\Notices;
use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;
use Devxpert_MCP\Includes\Utilities\AppRole;
use Devxpert_Main_Menu\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the app. Hook wiring lives in Main.php per A1.
 */
final class AppPage {

	/** Path under the site address. */
	public const SLUG = 'devxpert-ai';

	/** Query argument used when the site has plain permalinks. */
	public const QUERY_ARG = 'devxpert-app';

	/** Capability every screen in the app requires. */
	private const CAPABILITY = 'manage_options';

	/** Nonce action of the login form. */
	private const LOGIN_ACTION = 'devxpert_mcp_app_login';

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
	 * Address of the app.
	 *
	 * @since  0.5.0
	 * @param  string $query Optional query string, without the question mark.
	 * @return string Unescaped URL.
	 */
	public static function url( string $query = '' ): string {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return home_url( '/?' . self::QUERY_ARG . '=1' . ( '' !== $query ? '&' . $query : '' ) );
		}
		return home_url( '/' . self::SLUG . '/' . ( '' !== $query ? '?' . $query : '' ) );
	}

	/**
	 * Whether this request is for the app.
	 *
	 * Decided from the address alone, so it works before the main query and
	 * needs no rewrite rule.
	 *
	 * @since  0.5.0
	 * @return bool
	 */
	public static function is_app_request(): bool {
		if ( defined( 'WP_ADMIN' ) || wp_doing_cron() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared with a fixed path.
		$path = untrailingslashit( (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) );
		$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		return $home . '/' . self::SLUG === $path || ( $home === $path && isset( $_GET[ self::QUERY_ARG ] ) );
	}

	/**
	 * Answer the request when it is for the app. Hooked to `wp_loaded`.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public function maybe_render(): void {
		if ( ! self::is_app_request() ) {
			return;
		}
		nocache_headers();
		send_frame_options_header();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );

		if ( force_ssl_admin() && ! is_ssl() ) {
			wp_safe_redirect( set_url_scheme( self::url( $this->current_query() ), 'https' ) );
			exit;
		}
		if ( ! is_user_logged_in() ) {
			$this->render_login( $this->maybe_log_in() );
			exit;
		}
		if ( ! current_user_can( self::CAPABILITY ) ) {
			$this->render_denied();
			exit;
		}
		$this->render_screen();
		exit;
	}

	/**
	 * Point `admin.php` links at the app while the app is rendering.
	 *
	 * Every screen builds its links and redirects with admin_url( 'admin.php' ).
	 *
	 * @since  0.5.0
	 * @param  mixed $url  Complete admin URL.
	 * @param  mixed $path Path that was asked for.
	 * @return mixed
	 */
	public function filter_admin_url( $url, $path = '' ) {
		if ( 1 !== preg_match( '#^/?admin\.php(?:\?(.*))?$#', (string) $path, $match ) || ! self::is_app_request() ) {
			return $url;
		}
		$query = $match[1] ?? '';
		parse_str( $query, $args );
		$page = isset( $args['page'] ) && is_string( $args['page'] ) ? $args['page'] : '';

		return '' === $page || in_array( $page, AppShell::app_page_slugs(), true ) ? self::url( $query ) : $url;
	}

	/**
	 * Send people from wp-admin to the app. Hooked to `admin_init`, first.
	 *
	 * Everyone leaves the pages that live in the app. Users with only the
	 * Devxpert AI role leave the rest of wp-admin too.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public function redirect_from_wp_admin(): void {
		if ( self::is_app_request() || wp_doing_ajax() ) {
			return;
		}
		$target = $this->wp_admin_target( (string) ( $GLOBALS['pagenow'] ?? '' ), $this->is_post() );
		if ( null !== $target ) {
			wp_safe_redirect( $target );
			exit;
		}
	}

	/**
	 * Where a wp-admin request should go instead, or null to let it through.
	 *
	 * @since  0.5.0
	 * @param  string $script  File being requested, such as `index.php`.
	 * @param  bool   $is_post Whether it is a form submission.
	 * @return string|null
	 */
	public function wp_admin_target( string $script, bool $is_post ): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		if ( 'admin.php' === $script && ! $is_post && in_array( $page, AppShell::page_slugs(), true ) ) {
			return self::url( $this->current_query() );
		}
		if ( ! AppRole::is_app_only() ) {
			return null;
		}
		// Form handlers, uploads, the user's own profile, and the core screen
		// that approves an application password for an AI client.
		$allowed = array( 'admin-post.php', 'async-upload.php', 'profile.php', 'authorize-application.php' );
		if ( in_array( $script, $allowed, true ) || ( 'options.php' === $script && $is_post ) ) {
			return null;
		}
		if ( 'admin.php' === $script && in_array( $page, AppShell::app_page_slugs(), true ) ) {
			return $is_post ? null : self::url( $this->current_query() );
		}
		return self::url();
	}

	/**
	 * Empty the WordPress menu on the few wp-admin pages the role can open.
	 *
	 * Hooked to `admin_head`, after WordPress has checked access to the page.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public function clear_wp_admin_menu(): void {
		if ( self::is_app_request() || ! AppRole::is_app_only() ) {
			return;
		}
		foreach ( (array) ( $GLOBALS['menu'] ?? array() ) as $item ) {
			if ( isset( $item[2] ) ) {
				remove_menu_page( $item[2] );
			}
		}
		// Their links lead to pages this role is sent away from.
		remove_all_actions( 'admin_notices' );
		echo '<style>#adminmenumain{display:none}#wpcontent,#wpfooter{margin-left:0!important;margin-right:0!important}</style>';
	}

	/**
	 * Reduce the toolbar to a way back to the app and the account menu.
	 *
	 * @since  0.5.0
	 * @param  \WP_Admin_Bar $bar Toolbar.
	 * @return void
	 */
	public function reduce_toolbar( $bar ): void {
		if ( ! AppRole::is_app_only() ) {
			return;
		}
		$keep = array( 'top-secondary', 'my-account', 'user-actions', 'user-info', 'edit-profile', 'logout', 'menu-toggle' );
		foreach ( (array) $bar->get_nodes() as $node ) {
			if ( ! in_array( $node->id, $keep, true ) ) {
				$bar->remove_node( $node->id );
			}
		}
		$bar->add_node(
			array(
				'id'    => 'devxpert-app',
				'title' => esc_html__( 'Back to Devxpert', 'devxpert-mcp' ),
				'href'  => esc_url( self::url() ),
			)
		);
	}

	/**
	 * Keep the WordPress toolbar off the public site for the role.
	 *
	 * @since  0.5.0
	 * @param  mixed $show Whether the toolbar shows.
	 * @return mixed
	 */
	public function filter_show_admin_bar( $show ) {
		return AppRole::is_app_only() ? false : $show;
	}

	/**
	 * Run one registered admin page inside the app's own document.
	 *
	 * @return void
	 */
	private function render_screen(): void {
		// The names wp-admin/admin.php sets. Core functions and page callbacks read them.
		global $pagenow, $plugin_page, $hook_suffix, $page_hook, $title, $typenow, $taxnow, $parent_file, $menu, $submenu;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( '' === $page ) {
			$page = AdminPageSlugs::HOME;
		}
		if ( ! in_array( $page, AppShell::app_page_slugs(), true ) ) {
			// A Devxpert page that stays in wp-admin. Only administrators can go there.
			wp_safe_redirect( AppRole::is_app_only() ? self::url() : site_url( 'wp-admin/admin.php?' . $this->current_query(), 'admin' ) );
			exit;
		}

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- This request stands in for wp-admin/admin.php, which sets these.
		$_GET['page'] = $page;
		$pagenow      = 'admin.php';
		$plugin_page  = $page;
		$parent_file  = SettingsPage::PARENT_SLUG;
		$typenow      = '';
		$taxnow       = '';
		$menu         = array();
		$submenu      = array();

		require_once ABSPATH . 'wp-admin/includes/admin.php';

		// is_admin() answers from the current screen, and menu callbacks may ask.
		set_current_screen( 'toplevel_page_' . SettingsPage::PARENT_SLUG );
		do_action( 'admin_menu', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

		$hook_suffix = get_plugin_page_hookname( $page, SettingsPage::PARENT_SLUG );
		$page_hook   = $hook_suffix;
		if ( ! has_action( $hook_suffix ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		// Core hooks, in the order wp-admin/admin.php fires them.
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores
		do_action( 'admin_init' );
		set_current_screen( $hook_suffix );
		do_action( "load-{$hook_suffix}" );

		$title = wp_strip_all_tags( (string) get_admin_page_title() );

		// The core command palette only lists wp-admin pages.
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
		wp_enqueue_style( 'colors' );
		// The palette also brought these styles in, and the React screens use them.
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_script( 'utils' );
		wp_enqueue_script( 'common' );
		do_action( 'admin_enqueue_scripts', $hook_suffix );

		$this->print_document_start( $title, 'wp-admin wp-core-ui js ' . ( AppRole::is_app_only() ? 'devxpert-app-only ' : '' ) . (string) apply_filters( 'admin_body_class', '' ), true );
		$this->print_screen_body( $hook_suffix );

		do_action( 'admin_footer', '' );
		do_action( "admin_print_footer_scripts-{$hook_suffix}" );
		do_action( 'admin_print_footer_scripts' );
		do_action( "admin_footer-{$hook_suffix}" );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.WP.GlobalVariablesOverride.Prohibited
		echo '</body></html>';
	}

	/**
	 * Print the frame and the page inside it.
	 *
	 * @param non-empty-string $hook_suffix Page hook to run.
	 * @return void
	 */
	private function print_screen_body( string $hook_suffix ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		$is_wizard = isset( $_GET['quick-connect'] ) && '1' === $_GET['quick-connect'];
		$shell     = AppShell::instance();

		echo '<div id="wpbody-content">';
		if ( ! $is_wizard ) {
			$shell->open( AppShell::key_for_page( (string) $GLOBALS['plugin_page'] ) );
			// Only this plugin's own messages. Other plugins' admin notices belong in wp-admin.
			Notices::instance()->render_action_result_notice();
		}

		ob_start();
		do_action( $hook_suffix ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Page callback registered through add_submenu_page().
		// Settings forms post to a path relative to wp-admin.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The page callback escapes its own output.
		echo str_replace( 'action="options.php"', 'action="' . esc_url( admin_url( 'options.php' ) ) . '"', (string) ob_get_clean() );

		if ( ! $is_wizard ) {
			$shell->close();
		}
		echo '</div>';
	}

	/**
	 * Print everything up to and including the opening body tag.
	 *
	 * @param string $title      Page title.
	 * @param string $body_class Space separated classes.
	 * @param bool   $is_screen  Whether an app screen follows, not the login page.
	 * @return void
	 */
	private function print_document_start( string $title, string $body_class, bool $is_screen ): void {
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		echo '<!DOCTYPE html><html ';
		language_attributes();
		echo '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">';
		echo '<title>' . esc_html( $title . ' - ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</title>';
		wp_site_icon();

		if ( $is_screen ) {
			$screen = get_current_screen();
			wp_print_inline_script_tag(
				sprintf(
					'var ajaxurl=%1$s,pagenow=%2$s,typenow="",adminpage=%3$s,thousandsSeparator=%4$s,decimalPoint=%5$s,isRtl=%6$d;',
					wp_json_encode( admin_url( 'admin-ajax.php', 'relative' ), JSON_HEX_TAG ),
					wp_json_encode( null !== $screen ? $screen->id : '', JSON_HEX_TAG ),
					wp_json_encode( sanitize_html_class( (string) $GLOBALS['hook_suffix'] ), JSON_HEX_TAG ),
					wp_json_encode( $GLOBALS['wp_locale']->number_format['thousands_sep'], JSON_HEX_TAG ),
					wp_json_encode( $GLOBALS['wp_locale']->number_format['decimal_point'], JSON_HEX_TAG ),
					(int) is_rtl()
				)
			);
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core hooks.
			$hook_suffix = (string) $GLOBALS['hook_suffix'];
			do_action( "admin_print_styles-{$hook_suffix}" );
			do_action( 'admin_print_styles' );
			do_action( "admin_print_scripts-{$hook_suffix}" );
			do_action( 'admin_print_scripts' );
			do_action( "admin_head-{$hook_suffix}" );
			do_action( 'admin_head' );
			// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores
		} else {
			AdminMain::instance()->enqueue_app_login_styles();
			wp_styles()->do_items(); // Not wp_print_styles(): its hook prints the theme side's inline styles too.
		}
		echo '</head><body class="' . esc_attr( trim( $body_class ) . ' devxpert-standalone' ) . '">';
	}

	/**
	 * Log the visitor in when the login form was sent.
	 *
	 * Calling wp_signon() with no arguments reads the same fields as wp-login.php and
	 * runs the same hooks, so login limits and two-factor plugins still apply.
	 *
	 * @return string Error message, or an empty string when nothing was sent.
	 */
	private function maybe_log_in(): string {
		if ( ! $this->is_post() ) {
			return '';
		}
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::LOGIN_ACTION ) ) {
			return __( 'This page was open for too long. Please try again.', 'devxpert-mcp' );
		}
		$user = wp_signon();
		if ( ! is_wp_error( $user ) ) {
			wp_safe_redirect( self::url( $this->current_query() ) );
			exit;
		}
		$credentials = array( 'invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo', 'empty_username', 'empty_password' );
		// One message for a wrong name and a wrong password, so it does not reveal which accounts exist.
		if ( '' === $user->get_error_message() || in_array( $user->get_error_code(), $credentials, true ) ) {
			return __( 'The username or password is not correct.', 'devxpert-mcp' );
		}
		return wp_strip_all_tags( $user->get_error_message() );
	}

	/**
	 * Print the login page.
	 *
	 * @param string $error Message to show above the form.
	 * @return void
	 */
	private function render_login( string $error ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only fills the field again after a failed attempt.
		$login = isset( $_POST['log'] ) && is_string( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';

		$this->print_document_start( __( 'Log in', 'devxpert-mcp' ), 'wp-core-ui devxpert-mcp-admin', false );
		echo '<main class="devxpert-login"><h1>' . esc_html( get_bloginfo( 'name' ) ) . '</h1>';
		echo '<p class="devxpert-login__lede">' . esc_html__( 'Log in to Devxpert', 'devxpert-mcp' ) . '</p>';
		if ( '' !== $error ) {
			echo '<p class="devxpert-login__error" role="alert">' . esc_html( $error ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( self::url( $this->current_query() ) ) . '">';
		wp_nonce_field( self::LOGIN_ACTION, '_wpnonce', false );
		printf(
			'<label for="user_login">%1$s</label><input type="text" name="log" id="user_login" value="%2$s" autocomplete="username" autocapitalize="off" required>',
			esc_html__( 'Username or email address', 'devxpert-mcp' ),
			esc_attr( $login )
		);
		printf(
			'<label for="user_pass">%s</label><input type="password" name="pwd" id="user_pass" autocomplete="current-password" required>',
			esc_html__( 'Password', 'devxpert-mcp' )
		);
		// Lets captcha and two-factor plugins add their fields, as on wp-login.php.
		do_action( 'login_form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		printf(
			'<label class="devxpert-login__remember"><input type="checkbox" name="rememberme" value="forever"> %1$s</label><button type="submit" class="button button-primary">%2$s</button></form>',
			esc_html__( 'Remember me', 'devxpert-mcp' ),
			esc_html__( 'Log in', 'devxpert-mcp' )
		);
		printf(
			'<p class="devxpert-login__links"><a href="%1$s">%2$s</a><a href="%3$s">%4$s</a></p></main>',
			esc_url( wp_lostpassword_url( self::url() ) ),
			esc_html__( 'Lost your password?', 'devxpert-mcp' ),
			esc_url( home_url( '/' ) ),
			esc_html__( 'Go to the site', 'devxpert-mcp' )
		);
		wp_print_footer_scripts();
		echo '</body></html>';
	}

	/**
	 * Tell a logged-in user without access what to do.
	 *
	 * @return void
	 */
	private function render_denied(): void {
		status_header( 403 );
		$this->print_document_start( __( 'No access', 'devxpert-mcp' ), 'wp-core-ui devxpert-mcp-admin', false );
		printf(
			'<main class="devxpert-login"><h1>%1$s</h1><p>%2$s</p><p class="devxpert-login__links"><a href="%3$s">%4$s</a><a href="%5$s">%6$s</a></p></main></body></html>',
			esc_html__( 'This account has no access', 'devxpert-mcp' ),
			esc_html__( 'Ask an administrator to give you the Devxpert AI role, or log in with another account.', 'devxpert-mcp' ),
			esc_url( wp_logout_url( self::url() ) ),
			esc_html__( 'Log in with another account', 'devxpert-mcp' ),
			esc_url( home_url( '/' ) ),
			esc_html__( 'Go to the site', 'devxpert-mcp' )
		);
	}

	/**
	 * This request's query string, rebuilt from its parsed arguments.
	 *
	 * @return string
	 */
	private function current_query(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Carried along unchanged. The receiving screen checks its own nonce.
		$args = wp_unslash( $_GET );
		unset( $args[ self::QUERY_ARG ] );
		return http_build_query( $args );
	}

	/**
	 * Whether this request is a form submission.
	 *
	 * @return bool
	 */
	private function is_post(): bool {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
	}
}
