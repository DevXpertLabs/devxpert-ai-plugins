<?php
/**
 * ActivationRedirect — one-shot redirect to the missing-dependency Quick
 * Setup wizard after license activation.
 *
 * Feature 012: state-based trigger. On every `admin_init`, checks whether
 * the wizard should render "right now" and redirects if so. State is
 * persistent (option-backed) rather than transient-based, because Freemius's
 * `fs_after_connect_<slug>` fires inconsistently across activation paths
 * (fresh opt-in vs license entry vs premium reactivation) and would often
 * mis-time the transient.
 *
 * `admin_init` fires on far more than real page views — `admin-ajax.php`
 * fires it too (wp-admin/admin-ajax.php:45), as do cron, REST and XML-RPC
 * requests. Because the "shown" option is a permanent one-shot, burning it
 * on a request whose response the browser throws away (a Heartbeat POST, one
 * of Freemius's own opt-in AJAX calls) spends the wizard forever without the
 * operator ever seeing it. Guard 1 exists to stop exactly that.
 *
 * Guards (all must pass to redirect):
 *   1. This is a real, navigable admin page view: not AJAX / cron / REST /
 *      XML-RPC / autosave, a GET request, and not one of core's non-viewable
 *      admin endpoints (update.php, options.php, admin-post.php, …).
 *   2. Not mid-Freemius-action (`?fs_action=…`) — let the SDK finish its own
 *      `admin_init` work and land the operator on a real screen first; we
 *      catch them on the next page view.
 *   3. Not already on the wizard page (would loop forever).
 *   4. Not a bulk-plugin-activation flow (`?activate-multi=true`) — leave the
 *      operator's multi-plugin activate flow alone.
 *   5. Not network-admin (no single activating user in network-wide flows).
 *   6. Current user can `manage_options`.
 *   7. Freemius license is active (`devxpert_pro()->can_use_premium_code()`).
 *   8. mcp-manager is neither site-active nor network-active.
 *   9. The persistent `devxpert_pro_setup_wizard_shown` option is not set
 *      (we've never redirected this install to the wizard before).
 *  10. The persistent `devxpert_pro_setup_wizard_dismissed` option is not set
 *      (operator clicked Exit / Continue without installing previously).
 *
 * The "shown" option is NOT written here. It is written by
 * `QuickSetupPage::render()` — that is, only once the wizard has actually
 * been delivered to the operator. Burning a permanent one-shot before the
 * redirect is confirmed means any failure to deliver (a redirect another
 * handler bounces away, headers already sent, a response the browser never
 * follows) costs the wizard forever. Writing it on render instead makes the
 * flow self-healing: a failed hand-off simply retries on the next page view.
 *
 * `ATTEMPTS_TRANSIENT` bounds that retry. If something upstream keeps
 * redirecting back off the wizard page, we would otherwise ping-pong the
 * browser indefinitely; after MAX_ATTEMPTS tries we give up and set the shown
 * option so the operator is left alone. The admin notice still carries the
 * same call to action.
 *
 * The dismiss option is set by QuickSetupPage's dismiss handler when the user
 * clicks Exit setup.
 *
 * @package    Devxpert_Pro
 * @subpackage Admin/Partials/QuickSetup
 * @since      0.9.3
 */

namespace Devxpert_Pro\Admin\Partials\QuickSetup;

defined( 'ABSPATH' ) || exit;

final class ActivationRedirect {

	public const SHOWN_OPTION = 'devxpert_pro_setup_wizard_shown';

	/** Bounded retry so a redirect fight upstream can't ping-pong forever. */
	public const ATTEMPTS_TRANSIENT = 'devxpert_pro_setup_wizard_attempts';
	public const MAX_ATTEMPTS       = 3;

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
	 * `admin_init` callback (priority 5). Redirects to the Quick Setup wizard
	 * on the first admin request after license activation, if mcp-manager is
	 * still missing and the operator hasn't dismissed the wizard before.
	 *
	 * Deliberately thin: the decision lives in {@see self::should_redirect()}
	 * and the retry accounting in {@see self::consume_redirect_attempt()}, so
	 * both are unit-testable without this method's `exit`.
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		if ( ! $this->should_redirect() ) {
			return;
		}

		if ( ! $this->consume_redirect_attempt() ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . QuickSetupPage::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Should the wizard be handed to the operator on this request?
	 *
	 * Every guard from the class docblock, in order. Pure decision — writes
	 * nothing, so calling it is free and it can be asserted directly.
	 *
	 * @return bool
	 */
	public function should_redirect(): bool {
		if ( ! $this->is_navigable_admin_request() ) {
			return false;
		}

		// Freemius owns the request while it is processing its own action;
		// redirecting out from under it would abort the opt-in. We pick the
		// operator up on the next page view instead.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['fs_action'] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && QuickSetupPage::PAGE_SLUG === $_GET['page'] ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['activate-multi'] ) ) {
			return false;
		}

		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return false;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( ! function_exists( 'devxpert_pro' ) || ! \devxpert_pro()->can_use_premium_code() ) {
			return false;
		}

		if ( get_option( self::SHOWN_OPTION ) ) {
			return false;
		}

		if ( get_option( QuickSetupPage::DISMISS_OPTION ) ) {
			return false;
		}

		// Guarded so the unit suite can supply its own plugin-API stubs
		// without needing a wp-admin tree on disk.
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if (
			is_plugin_active_for_network( QuickSetupPage::MCPM_BASENAME )
			|| is_plugin_active( QuickSetupPage::MCPM_BASENAME )
		) {
			return false;
		}

		return true;
	}

	/**
	 * Record one redirect attempt, or stand down if we've used them all up.
	 *
	 * Bounds the retry that {@see QuickSetupPage::render()}'s deferred
	 * one-shot introduces: if something upstream keeps bouncing the operator
	 * off the wizard page, the browser would otherwise ping-pong forever.
	 * After MAX_ATTEMPTS we give up and set the shown option so they are left
	 * alone — the admin notice still carries the same call to action.
	 *
	 * @return bool True when the caller may redirect; false when we've given up.
	 */
	public function consume_redirect_attempt(): bool {
		$attempts = (int) get_transient( self::ATTEMPTS_TRANSIENT );

		if ( $attempts >= self::MAX_ATTEMPTS ) {
			delete_transient( self::ATTEMPTS_TRANSIENT );
			update_option( self::SHOWN_OPTION, time(), false );
			return false;
		}

		set_transient( self::ATTEMPTS_TRANSIENT, $attempts + 1, 5 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Freemius `after_license_change` / `after_account_connection` callback —
	 * re-arm the wizard whenever a licence is newly activated.
	 *
	 * The `admin_init` check below is state-based and fires once per install:
	 * after the operator has seen the wizard (or dismissed it), the persistent
	 * options keep it shut for good. That is right for a single lifecycle, but
	 * wrong across licence activations — an operator who opts out and
	 * re-activates, or activates a licence on a site where the wizard was
	 * dismissed months ago, should be walked through setup again if the
	 * dependency is still missing.
	 *
	 * Clearing the two options here re-arms the state check; the redirect
	 * itself still happens on the next navigable page view, with all its
	 * guards intact. That keeps the reliable delivery path and adds the
	 * event only as a trigger — deliberately NOT the reverse. Freemius fires
	 * these actions inconsistently across activation paths (fresh opt-in vs
	 * licence entry vs premium reactivation), so an event-only design would
	 * miss activations outright. Belt and braces: if the event never fires,
	 * first-time activation is still covered by the state check alone.
	 *
	 * @param mixed $context `after_license_change` passes a plan-transition
	 *                       label (string); `after_account_connection` passes
	 *                       an FS_User object. Typed loosely on purpose.
	 * @return void
	 */
	public function rearm_on_license_change( $context = 'upgraded' ): void {
		// Only re-arm when the operator GAINED access. `after_license_change`
		// also fires on downgrade, expiry and routine syncs — re-showing a
		// setup wizard because a licence quietly renewed would be noise.
		//
		// A non-string $context means we were called from
		// `after_account_connection`, which passes an FS_User: a fresh
		// connection is always a gain, so there is nothing to filter on.
		if ( is_string( $context ) ) {
			$gained = array( 'upgraded', 'changed', 'trial_started' );

			if ( ! in_array( $context, $gained, true ) ) {
				return;
			}
		}

		delete_option( self::SHOWN_OPTION );
		delete_option( QuickSetupPage::DISMISS_OPTION );
		delete_transient( self::ATTEMPTS_TRANSIENT );
	}

	/**
	 * Is the current request a real admin page view the operator will actually
	 * see land in their browser?
	 *
	 * `admin_init` also runs for `admin-ajax.php`, cron, REST and XML-RPC. A
	 * `wp_safe_redirect()` there is discarded by the caller, but our one-shot
	 * "shown" option would still have been spent — so the wizard would never
	 * appear. Core's own non-viewable admin endpoints (form handlers, the
	 * plugin installer, uploaders) are excluded for the same reason: a
	 * redirect out of them breaks the flow the operator is already in.
	 */
	private function is_navigable_admin_request(): bool {
		if ( wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}

		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| ( defined( 'WP_CLI' ) && WP_CLI )
		) {
			return false;
		}

		if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
			return false;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			: 'GET';

		if ( 'GET' !== $method ) {
			return false;
		}

		$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';

		$non_viewable = array(
			'admin-ajax.php',
			'admin-post.php',
			'options.php',
			'update.php',
			'update-core.php',
			'plugin-install.php',
			'theme-install.php',
			'async-upload.php',
			'media-upload.php',
			'customize.php',
		);

		return ! in_array( $pagenow, $non_viewable, true );
	}
}
