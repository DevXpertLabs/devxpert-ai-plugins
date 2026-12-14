<?php
/**
 * QuickSetupPage — full-screen "Install Zoctech MCP Manager" wizard.
 *
 * Feature 012: when the operator lands on `?page=zoctech-pro-setup` (via the
 * post-license redirect in ActivationRedirect), this class:
 *
 *   1. Registers a hidden admin page under the Zoctech parent (no submenu
 *      row rendered — the page is reachable only via the redirect or a
 *      direct URL).
 *   2. Applies the full-page body class so admin chrome hides (WooCommerce
 *      setup-wizard pattern — see quick-setup.css `body.zoctech-pro-quick-setup-fullpage`).
 *   3. Enqueues the hand-written stylesheet (assets/css/quick-setup.css).
 *   4. Renders a single-step "Install Zoctech MCP Manager" gate card
 *      matching the visual mocks. The footer carries a single primary
 *      action — Install & Continue / Activate & Continue / "Ask a site
 *      administrator" — chosen by install state and capability.
 *
 * Skipping the wizard is deliberately only offered as "Exit setup" in the
 * header, so the gate card presents one obvious way forward. Exit still
 * routes through `maybe_handle_dismiss()`, setting
 * `zoctech_pro_setup_wizard_dismissed` and redirecting to plugins.php.
 *
 * If mcp-manager is already active or the license is not active, we render a
 * short "you're done" panel instead of the install card — the user got here by
 * a stale bookmark or a race, and we don't want to prompt them for a
 * dependency they already have.
 *
 * The whole page suppresses render_mcp_manager_missing_notice via a
 * `screen->id` check in the notice method (see Main::render_mcp_manager_missing_notice).
 *
 * @package    Zoctech_Pro
 * @subpackage Admin/Partials/QuickSetup
 * @since      0.9.3
 */

namespace Zoctech_Pro\Admin\Partials\QuickSetup;

defined( 'ABSPATH' ) || exit;

final class QuickSetupPage {

	public const PAGE_SLUG       = 'zoctech-pro-setup';
	public const DISMISS_OPTION  = 'zoctech_pro_setup_wizard_dismissed';
	public const MCPM_BASENAME   = 'zoctech-mcp-manager/zoctech-mcp-manager.php';
	public const MCPM_SLUG       = 'zoctech-mcp-manager';
	public const MCPM_WP_ORG_URL = 'https://wordpress.org/plugins/zoctech-mcp-manager/';

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	protected static $_instance = null; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore

	/**
	 * Shared instance.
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
	 * Private — use {@see self::instance()}.
	 */
	private function __construct() {}

	/**
	 * `admin_menu` — register a hidden page (parent = null) so WP resolves the
	 * URL without rendering a submenu row.
	 */
	public function register_page(): void {
		add_submenu_page(
			'', // Hidden — no parent slug means no menu row.
			esc_html__( 'Zoctech Pro — Quick Connect', 'zoctech-pro' ),
			esc_html__( 'Zoctech Pro — Quick Connect', 'zoctech-pro' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * `admin_body_class` — add full-page class when we're on the wizard URL so
	 * the stylesheet can hide WP admin chrome.
	 *
	 * @param  string $classes Space-separated admin body classes.
	 * @return string
	 */
	public function add_body_class( string $classes ): string {
		if ( $this->is_wizard_screen() ) {
			$classes .= ' zoctech-pro-quick-setup-fullpage';
		}
		return $classes;
	}

	/**
	 * `admin_enqueue_scripts` — ship the stylesheet only on the wizard URL.
	 *
	 * @param  string $hook_suffix Current admin page hook. Unused — the wizard
	 *                             is identified by its `page` query arg, which
	 *                             is stabler than the generated hook suffix for
	 *                             a parentless submenu page.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by the `admin_enqueue_scripts` signature.
		if ( ! $this->is_wizard_screen() ) {
			return;
		}
		wp_enqueue_style(
			'zoctech-pro-quick-setup',
			plugins_url( 'admin/Partials/QuickSetup/quick-setup.css', \ZOCTECH_PRO_PLUGIN_FILE ),
			array(),
			defined( 'ZOCTECH_PRO_VERSION' ) ? \ZOCTECH_PRO_VERSION : '0.9.4'
		);
	}

	/**
	 * `admin_init` (priority ~10) — handle the "Continue (skip)" dismiss action.
	 * A GET request with `dismiss=1` + valid nonce sets the persistent
	 * dismissal option and redirects out to plugins.php. The install action is
	 * the standard WP-core update.php URL — no custom handler needed.
	 */
	public function maybe_handle_dismiss(): void {
		if ( ! isset( $_GET['page'] ) || self::PAGE_SLUG !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( empty( $_GET['dismiss'] ) || '1' !== $_GET['dismiss'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'zoctech_pro_setup_dismiss' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_option( self::DISMISS_OPTION, time(), false );
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Page render callback (registered via add_submenu_page).
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'zoctech-pro' ) );
		}

		// The wizard is being delivered right now — this, not the redirect
		// that aimed at us, is what "shown" means. See ActivationRedirect's
		// class docblock for why the one-shot is burned here.
		update_option( ActivationRedirect::SHOWN_OPTION, time(), false );
		delete_transient( ActivationRedirect::ATTEMPTS_TRANSIENT );

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$is_active    = is_plugin_active_for_network( self::MCPM_BASENAME ) || is_plugin_active( self::MCPM_BASENAME );
		$installed    = array_key_exists( self::MCPM_BASENAME, get_plugins() );
		$is_network   = is_network_admin();
		$can_install  = current_user_can( 'install_plugins' );
		$can_activate = current_user_can( 'activate_plugins' );

		$plugins_url = admin_url( 'plugins.php' );
		$dismiss_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'    => self::PAGE_SLUG,
					'dismiss' => '1',
				),
				admin_url( 'admin.php' )
			),
			'zoctech_pro_setup_dismiss'
		);

		$install_url  = wp_nonce_url(
			( $is_network ? network_admin_url( 'update.php?action=install-plugin&plugin=' . self::MCPM_SLUG ) : self_admin_url( 'update.php?action=install-plugin&plugin=' . self::MCPM_SLUG ) ),
			'install-plugin_' . self::MCPM_SLUG
		);
		$activate_url = wp_nonce_url(
			( $is_network ? network_admin_url( 'plugins.php?action=activate&plugin=' . self::MCPM_BASENAME ) : self_admin_url( 'plugins.php?action=activate&plugin=' . self::MCPM_BASENAME ) ),
			'activate-plugin_' . self::MCPM_BASENAME
		);

		?>
		<div class="zoctech-pro-quick-setup-wrap">
			<div class="qs__progress" role="progressbar" aria-valuenow="1" aria-valuemin="1" aria-valuemax="1" aria-label="<?php esc_attr_e( 'Wizard progress', 'zoctech-pro' ); ?>">
				<span class="qs__progress-fill" style="width: 100%;"></span>
			</div>

			<header class="qs__header">
				<span class="qs__header-brand">
					<img
						class="qs__header-brand__logo"
						src="<?php echo esc_url( plugins_url( 'admin/Partials/QuickSetup/icon.svg', \ZOCTECH_PRO_PLUGIN_FILE ) ); ?>"
						width="32"
						height="32"
						alt="<?php esc_attr_e( 'Zoctech', 'zoctech-pro' ); ?>"
					/>
				</span>
				<span class="qs__header-title"><?php esc_html_e( 'Quick Connect', 'zoctech-pro' ); ?></span>
				<a class="qs__header-exit" href="<?php echo esc_url( $dismiss_url ); ?>">
					<?php esc_html_e( 'Exit setup', 'zoctech-pro' ); ?>
				</a>
			</header>

			<div class="qs__content">
				<?php if ( $is_active ) : ?>
					<div class="qs__gate-card">
						<h2 class="qs__step-title">
							<?php esc_html_e( 'You’re all set.', 'zoctech-pro' ); ?>
						</h2>
						<p class="qs__gate-copy">
							<?php esc_html_e( 'Zoctech MCP Manager is active. Head to the Plugins list to continue.', 'zoctech-pro' ); ?>
						</p>
						<div class="qs__gate-actions">
							<a class="qs-btn" href="<?php echo esc_url( $plugins_url ); ?>">
								<?php esc_html_e( 'Go to Plugins', 'zoctech-pro' ); ?>
							</a>
						</div>
					</div>
				<?php else : ?>
					<div class="qs__gate-card">
						<div class="qs__gate-card__icon" aria-hidden="true">
							<img
								src="<?php echo esc_url( plugins_url( 'admin/Partials/QuickSetup/icon.svg', \ZOCTECH_PRO_PLUGIN_FILE ) ); ?>"
								width="72"
								height="72"
								alt=""
							/>
						</div>
						<h2 class="qs__step-title">
							<?php
							printf(
								/* translators: %s: Zoctech wordmark rendered inline. */
								esc_html__( 'Install %s MCP Manager', 'zoctech-pro' ),
								'<span class="qs__brand-mark qs__brand-mark--inline"><span class="qs__brand-mark__across">Across</span><span class="qs__brand-mark__ai">AI</span></span>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup, no user input.
							);
							?>
						</h2>

						<div class="qs__gate-categories">
							<ul class="qs__gate-bullets qs__gate-bullets--grid">
								<li><?php esc_html_e( 'Claude', 'zoctech-pro' ); ?></li>
								<li><?php esc_html_e( 'ChatGPT', 'zoctech-pro' ); ?></li>
								<li><?php esc_html_e( 'Cursor', 'zoctech-pro' ); ?></li>
								<li><?php esc_html_e( 'Gemini', 'zoctech-pro' ); ?></li>
								<li><?php esc_html_e( 'Grok', 'zoctech-pro' ); ?></li>
								<li><?php esc_html_e( 'OAuth 2.1 server', 'zoctech-pro' ); ?></li>
								<li><?php esc_html_e( 'DCR + CIMD clients', 'zoctech-pro' ); ?></li>
								<li><?php esc_html_e( 'Approved-user gating', 'zoctech-pro' ); ?></li>
							</ul>
						</div>

						<div class="qs__gate-actions">
							<a class="qs-btn qs-btn--secondary" href="<?php echo esc_url( self::MCPM_WP_ORG_URL ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'View on WordPress.org ↗', 'zoctech-pro' ); ?>
							</a>
						</div>
					</div>

					<div class="qs__notice qs__notice--info">
						<?php esc_html_e( 'Zoctech Pro needs Zoctech MCP Manager to work. Pro adds the connectors listed above to MCP Manager. Install MCP Manager to start using them.', 'zoctech-pro' ); ?>
					</div>

					<div class="qs__footer">
						<?php if ( $installed && $can_activate ) : ?>
							<a class="qs-btn" href="<?php echo esc_url( $activate_url ); ?>">
								<?php esc_html_e( 'Activate & Continue', 'zoctech-pro' ); ?>
							</a>
						<?php elseif ( ! $installed && $can_install ) : ?>
							<a class="qs-btn" href="<?php echo esc_url( $install_url ); ?>">
								<?php esc_html_e( 'Install & Continue', 'zoctech-pro' ); ?>
							</a>
						<?php else : ?>
							<span class="qs-btn qs-btn--disabled" aria-disabled="true">
								<?php esc_html_e( 'Ask a site administrator', 'zoctech-pro' ); ?>
							</span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * `in_admin_header` — strip every queued admin notice on the wizard screen.
	 *
	 * The wizard is a full-page takeover, but the CSS only hides WP's own
	 * chrome (adminbar, menu, footer) — notices render inside `#wpbody-content`
	 * and land on top of the card. In this flow that is not a rare collision:
	 * the wizard fires on the first page view after the licence goes active,
	 * so Freemius's sticky "your account was successfully activated" banner is
	 * always there, and any other plugin's notices pile on behind it.
	 *
	 * `in_admin_header` runs after WordPress has built the notice queue and
	 * before it renders, which is the one point where clearing it works.
	 * Mirrors mcp-manager's `suppress_admin_notices_on_quick_setup()`.
	 */
	public function suppress_admin_notices(): void {
		if ( ! $this->is_wizard_screen() ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
	}

	/**
	 * True when we're on `?page=zoctech-pro-setup`.
	 */
	private function is_wizard_screen(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['page'] ) && self::PAGE_SLUG === $_GET['page'];
	}
}
