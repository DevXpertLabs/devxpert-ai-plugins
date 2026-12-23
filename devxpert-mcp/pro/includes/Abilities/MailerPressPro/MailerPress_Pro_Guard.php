<?php
/**
 * MailerPress Pro availability + REST-dispatch helper.
 *
 * Sibling of `MailerPress_Guard` (Feature 014). Same shape, different
 * probe / category / prefix. Kept as a separate class so each integration
 * owns its own frozen constants and can evolve independently.
 *
 * MailerPress Pro extends MailerPress (free)'s REST namespace: every
 * endpoint here lives under `/wp-json/mailerpress/v1/…`. Confirmed at
 * `mailerpress-pro/src/container-config.php:6`.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro;

use Devxpert_Pro\Includes\Abilities\Support\Numeric_Payload;

defined( 'ABSPATH' ) || exit;

final class MailerPress_Pro_Guard {

	public const PROBE_CLASS   = '\\MailerPressPro\\Core\\Kernel';
	public const CATEGORY      = 'devxpert-mailerpress-pro';
	public const CATEGORY_LABEL = 'Devxpert Pro — MailerPress Pro';
	public const TAB_GROUP      = 'mailerpress-pro';
	public const NAME_PREFIX    = 'mailerpress-pro';
	public const REST_NAMESPACE = 'mailerpress/v1';

	public static function is_available(): bool {
		return class_exists( self::PROBE_CLASS );
	}

	/**
	 * True when WooCommerce is loaded. The 4 `save-woocommerce-email-template`
	 * / etc. abilities nest their own `class_exists` gate on this (mirror of
	 * the Elementor Pro nested pattern in devxpert-abilities-manager).
	 */
	public static function has_woocommerce(): bool {
		return class_exists( 'WooCommerce' );
	}

	public static function unavailable_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( 'MailerPress Pro is not active on this site. Install and activate MailerPress Pro to use this ability.', 'devxpert-mcp' ),
			'error_code' => 'mailerpress_pro_unavailable',
		);
	}

	public static function exception_envelope( ?\Throwable $e = null ): array {
		// Same reasoning as MailerPress_Guard::exception_envelope(): the wire
		// body stays sanitized, but the exception reaches the debug log so a
		// failing ability is diagnosable at all. See issue #120.
		if ( null !== $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operator-facing diagnostics; the wire body stays sanitized.
			error_log(
				sprintf(
					'devxpert-pro MailerPress Pro ability exception: %s in %s:%d — %s',
					get_class( $e ),
					$e->getFile(),
					$e->getLine(),
					$e->getMessage()
				)
			);
		}

		return array(
			'success'    => false,
			'message'    => __( 'MailerPress Pro ability handler threw an unexpected exception. Check the WordPress debug log.', 'devxpert-mcp' ),
			'error_code' => 'mailerpress_pro_ability_exception',
		);
	}

	/**
	 * Dispatch a request against a MailerPress Pro REST route via
	 * `rest_do_request()`. Every dispatch attaches `X-WP-Nonce` because
	 * MailerPress's `Api\Permissions::checkAuthentication` (Permissions.php:86)
	 * demands it for cookie-authenticated users — internal `rest_do_request()`
	 * calls don't carry a browser session's nonce, so we synthesize one.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Path relative to `/wp-json/mailerpress/v1/`.
	 * @param array<string, mixed> $params Body / query params.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function dispatch_rest( string $method, string $route, array $params = array() ) {
		$request = new \WP_REST_Request( $method, '/' . self::REST_NAMESPACE . '/' . ltrim( $route, '/' ) );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		// Defense-in-depth: for non-GET methods, ALSO set the JSON body +
		// Content-Type so endpoints that read via `$request->get_json_params()`
		// (rather than `$request->get_param()`) see the same data. MailerPress
		// Pro's `Cpt::update_field` (Cpt.php:131) is an example — it reads the
		// entire update payload from `get_json_params()`, so `set_param()`
		// alone yields a "null body" no-op that silently corrupts the field.
		if ( 'GET' !== strtoupper( $method ) && ! empty( $params ) ) {
			$request->set_body( wp_json_encode( $params ) );
			$request->set_header( 'Content-Type', 'application/json' );
		}

		return rest_do_request( $request );
	}

	/**
	 * Unwrap a `WP_REST_Response` / `WP_Error` into the abilities-manager
	 * envelope shape. Identical semantics to `MailerPress_Guard::to_envelope`.
	 *
	 * @param mixed $result Response object, error, or raw payload.
	 * @return array<string, mixed>
	 */
	public static function to_envelope( $result ): array {
		if ( is_wp_error( $result ) ) {
			return array(
				'success'    => false,
				'message'    => $result->get_error_message(),
				'error_code' => $result->get_error_code(),
			);
		}
		if ( $result instanceof \WP_REST_Response ) {
			$data   = $result->get_data();
			$status = $result->get_status();
			$ok     = $status >= 200 && $status < 300;
			return $ok
				? array(
					'success' => true,
					'data'    => Numeric_Payload::normalize( $data ),
				)
				: array(
					'success'    => false,
					'message'    => is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : sprintf( 'MailerPress Pro returned HTTP %d.', $status ),
					'error_code' => is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : 'mailerpress_pro_error',
				);
		}
		return array(
			'success' => true,
			'data'    => Numeric_Payload::normalize( $result ),
		);
	}
}
