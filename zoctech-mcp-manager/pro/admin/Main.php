<?php
/**
 * Admin-area enqueue surface.
 *
 * Owns the built JS + CSS enqueue for the AI Connectors tab on
 * mcp-manager's server-edit screen. The custom landing page was removed
 * in 0.7.0, so this class no longer enqueues landing-page assets.
 *
 * @package Zoctech_Pro
 * @since   0.3.0
 */

namespace Zoctech_Pro\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues built admin assets for the AI Connectors tab.
 *
 * @since 0.3.0
 */
class Main {

	/**
	 * Plugin slug — used as the handle prefix.
	 *
	 * @var string
	 * @since 0.3.0
	 */
	private $plugin_name;

	/**
	 * Plugin version — cache-buster fallback when the wp-scripts
	 * asset.php sidecar isn't present (build not yet run).
	 *
	 * @var string
	 * @since 0.3.0
	 */
	private $version;

	/**
	 * Constructor. Side-effect-free per Architecture Principle A1 — the
	 * caller wires hooks against these methods via the Loader.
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
	 * Feature 013 (T021): enqueue the n8n admin JS + CSS bundle on
	 * mcp-manager's server-edit page when `?tab=n8n` is active AND the n8n
	 * integration is enabled.
	 *
	 * REST namespace is
	 * `zoctech-mcp-manager/v1` (do not rename — A3). The URL template
	 * contains a `{server_id}` sentinel that the JS interpolates before POST.
	 *
	 * @param string $hook_suffix Current admin page hook (unused —
	 *                            routing check uses $_GET directly per
	 *                            the source pattern).
	 * @return void
	 * @since 0.10.0
	 */
	public function maybe_enqueue_n8n_admin_app( $hook_suffix ): void {
		unset( $hook_suffix );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		$is_mcp_page = isset( $_GET['page'] ) && 'zoctech_mcp_manager' === sanitize_key( wp_unslash( $_GET['page'] ) );
		$is_edit     = isset( $_GET['action'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['action'] ) );
		// phpcs:enable

		// Feature 020 — matches both address shapes (`?tab=connect&method=n8n`
		// and the legacy `?tab=n8n`), with a capability check this gate
		// previously lacked.
		$is_n8n_tab = \Zoctech_Pro\Includes\HostCapabilities::is_connect_method_request( 'n8n' );
		if ( ! $is_mcp_page || ! $is_edit || ! $is_n8n_tab || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Double-gate on enablement — matches N8nTab::visible_for() and the
		// REST permission callback. Belt-and-braces per FR-003.
		if ( ! \Zoctech_Pro\Admin\ServerTabs\N8nTab::is_enabled() ) {
			return;
		}

		// Prefer the compiled bundle at build/js/n8n-admin.js. Fall back to
		// the raw source at src/js/n8n-admin.js when webpack has not been
		// run — n8n-admin.js is pure ES2015+ vanilla with no imports, so
		// modern browsers accept it without a transpile step. This lets
		// the feature work out of the box on a fresh checkout.
		$built_asset_path = \ZOCTECH_PRO_PLUGIN_PATH . 'build/js/n8n-admin.asset.php';
		$built_js_path    = \ZOCTECH_PRO_PLUGIN_PATH . 'build/js/n8n-admin.js';
		$source_js_path   = \ZOCTECH_PRO_PLUGIN_PATH . 'src/js/n8n-admin.js';

		if ( file_exists( $built_js_path ) ) {
			$js_url = \ZOCTECH_PRO_PLUGIN_URL . 'build/js/n8n-admin.js';
			$asset  = file_exists( $built_asset_path ) ? include $built_asset_path : array();
			if ( ! is_array( $asset ) ) {
				$asset = array();
			}
			$deps    = isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array();
			$version = isset( $asset['version'] ) ? $asset['version'] : $this->version;
		} elseif ( file_exists( $source_js_path ) ) {
			$js_url  = \ZOCTECH_PRO_PLUGIN_URL . 'src/js/n8n-admin.js';
			$deps    = array();
			$version = filemtime( $source_js_path ) ?: $this->version;
			$asset   = array();
		} else {
			return; // Nothing to enqueue.
		}

		$handle = $this->plugin_name . '-n8n-admin';
		wp_enqueue_script(
			$handle,
			esc_url( $js_url ),
			$deps,
			$version,
			true
		);

		// Prefer compiled CSS; the panel's critical styles are inlined
		// server-side by N8nTab::print_bearer_auth_styles() so this
		// stylesheet is optional refinement — absence is not fatal.
		$css_path = \ZOCTECH_PRO_PLUGIN_PATH . 'build/css/n8n.css';
		if ( file_exists( $css_path ) ) {
			wp_enqueue_style(
				$handle,
				esc_url( \ZOCTECH_PRO_PLUGIN_URL . 'build/css/n8n.css' ),
				array(),
				isset( $asset['version'] ) ? $asset['version'] : $this->version
			);
		}

		// The endpoint URL template contains a `{server_id}` sentinel —
		// buildEndpoint() in n8n-admin.js substitutes it before the POST.
		// wp_localize_script provides `zoctechProN8n` as the sole global.
		wp_localize_script(
			$handle,
			'zoctechProN8n',
			array(
				'restEndpointTemplate' => esc_url_raw( rest_url( 'zoctech-mcp-manager/v1/servers/{server_id}/n8n/bearer/token' ) ),
				'nonce'                => wp_create_nonce( 'wp_rest' ),
				'namespace'            => 'zoctech-mcp-manager/v1',
				'i18n'                 => array(
					'copied'                => __( 'Copied!', 'zoctech-pro' ),
					'reveal'                => __( 'Reveal', 'zoctech-pro' ),
					'hide'                  => __( 'Hide', 'zoctech-pro' ),
					'copy'                  => __( 'Copy', 'zoctech-pro' ),
					'working'               => __( 'Generating…', 'zoctech-pro' ),
					'regenerate'            => __( 'Regenerate Token', 'zoctech-pro' ),
					'error'                 => __( 'Failed to generate. Please try again.', 'zoctech-pro' ),
					'expiresAt'             => __( 'Expires', 'zoctech-pro' ),
					'tokenIssued'           => __( 'Bearer token (copy it now — shown once):', 'zoctech-pro' ),
					'tokenRegenerated'      => __( 'Bearer token (regenerated — your previous token was revoked):', 'zoctech-pro' ),
					'appPasswordIssued'     => __( 'Application Password (copy it now — shown once):', 'zoctech-pro' ),
					'regenerateAppPassword' => __( 'Regenerate Application Password', 'zoctech-pro' ),
					'username'              => __( 'Username', 'zoctech-pro' ),
				),
			)
		);
	}
}
