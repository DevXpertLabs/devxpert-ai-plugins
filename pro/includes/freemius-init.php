<?php
/**
 * Licence stub.
 *
 * Devxpert Pro is built to run without the Freemius SDK or any licence
 * server. Code that used to ask Freemius whether premium features may run
 * calls `devxpert_pro()`, which now returns this stub and always answers yes.
 *
 * @package Devxpert_Pro
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_DEVXPERT_PRO__PLUGIN_DIR' ) ) {
	define( 'WP_DEVXPERT_PRO__PLUGIN_DIR', dirname( __DIR__ ) );
	if ( function_exists( 'plugins_url' ) && function_exists( 'plugin_basename' ) ) {
		define( 'WP_DEVXPERT_PRO__PLUGIN_URL', plugins_url( plugin_basename( WP_DEVXPERT_PRO__PLUGIN_DIR ) ) );
	}
}

if ( ! class_exists( 'Devxpert_Pro_License' ) ) {
	/**
	 * Stand-in for the Freemius instance: every feature is enabled.
	 */
	final class Devxpert_Pro_License {

		/** @return bool Premium features are always available. */
		public function can_use_premium_code(): bool {
			return true;
		}

		/** @return bool There is no licence activation screen. */
		public function is_activation_mode(): bool {
			return false;
		}

		/** No-op: there is no SDK to hand the basename to. */
		public function set_basename( ...$args ): void {}

		/** No-op: there are no SDK events to listen to. */
		public function add_action( ...$args ): void {}
	}
}

if ( ! function_exists( 'devxpert_pro' ) ) {
	/**
	 * The licence object.
	 *
	 * @return Devxpert_Pro_License
	 */
	function devxpert_pro() {
		static $license = null;
		if ( null === $license ) {
			$license = new Devxpert_Pro_License();
		}
		return $license;
	}
}

// Pro's classes load through Devxpert MCP's Composer autoloader.

if ( function_exists( 'do_action' ) ) {
	do_action( 'devxpert_pro_loaded' );
}
