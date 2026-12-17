<?php
/**
 * MailerPress availability + REST-dispatch helper for the devxpert-pro
 * MailerPress ability suite.
 *
 * Each concrete ability class extends `Ability_Definition` directly (mcp-manager
 * companion base — hard `Requires Plugins:` dependency of devxpert-pro). There
 * is NO intermediate base class for the MailerPress abilities. This class
 * holds the shared utility surface that abilities call as static methods:
 *
 *   - Class constants for the frozen category / label / tab-group strings so
 *     every ability references the same source of truth.
 *   - `is_available()` — cheap `class_exists` probe on MailerPress's Kernel.
 *   - `unavailable_envelope()` — canned response envelope for when MailerPress
 *     is not loaded (used from every ability's `execute()` as defense-in-depth
 *     beyond the Category_Registrar's probe).
 *   - `dispatch_rest()` — dispatches a request against MailerPress's own
 *     `/wp-json/mailerpress/v1/*` REST routes via `rest_do_request()`.
 *   - `to_envelope()` — unwraps a `WP_REST_Response` or `WP_Error` from the
 *     MailerPress dispatch into the abilities-manager envelope shape.
 *   - `exception_envelope()` — canned envelope for the top-level try/catch in
 *     every ability's `execute()`, matching Feature 013's SEC-021-T06 pattern
 *     of never leaking exception messages into REST wire bodies.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress;

use Devxpert_Pro\Includes\Abilities\Support\Numeric_Payload;

defined( 'ABSPATH' ) || exit;

final class MailerPress_Guard {

	/**
	 * The FQN of the MailerPress bootstrap class we probe for.
	 */
	public const PROBE_CLASS = '\\MailerPress\\Core\\Kernel';

	/**
	 * Frozen ability-category slug — every MailerPress ability MUST declare
	 * `category => self::CATEGORY` on its ability spec so the abilities-manager
	 * groups them under one card. Also referenced by `Category_Registrar` when
	 * calling `wp_register_ability_category()`.
	 */
	public const CATEGORY = 'devxpert-mailerpress';

	/**
	 * Namespace prefix for every ability's `name`. Every ability is registered
	 * as `mailerpress/<slug>` (e.g. `mailerpress/list-contacts`) so agents see
	 * a clean, plugin-native identifier. Kept distinct from `CATEGORY` (which
	 * identifies the devxpert-pro provider integration on the abilities-manager
	 * Library UI) so the two concerns can evolve independently.
	 */
	public const NAME_PREFIX = 'mailerpress';

	/**
	 * Human-readable category label rendered in the abilities-manager UI's
	 * category header + on the mcp-manager Abilities table.
	 */
	public const CATEGORY_LABEL = 'Devxpert Pro — MailerPress';

	/**
	 * Top-level `tab_group` value used by the abilities-manager Integrations
	 * page to render a dedicated "MailerPress" tab. Sanitized to key-form.
	 */
	public const TAB_GROUP = 'mailerpress';

	/**
	 * MailerPress REST namespace — every route this helper dispatches to
	 * lives under `/wp-json/mailerpress/v1/…`. Frozen public string.
	 */
	public const REST_NAMESPACE = 'mailerpress/v1';

	/**
	 * Cheap presence check — is MailerPress loaded in this PHP process?
	 */
	public static function is_available(): bool {
		return class_exists( self::PROBE_CLASS );
	}

	/**
	 * Canned response envelope for when MailerPress is not loaded. Used from
	 * every ability's `execute()` as the first-thing-in-the-method guard.
	 *
	 * @return array<string, mixed>
	 */
	public static function unavailable_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( 'MailerPress is not active on this site. Install and activate MailerPress to use this ability.', 'devxpert-pro' ),
			'error_code' => 'mailerpress_unavailable',
		);
	}

	/**
	 * Canned response envelope for the top-level try/catch in every ability's
	 * `execute()`. Never leaks exception details into the wire body (mirror
	 * of Feature 013's SEC-021-T06 pattern) — but does log them, so a failing
	 * ability is diagnosable.
	 *
	 * @param \Throwable|null $e The caught exception, logged but never returned.
	 * @return array<string, mixed>
	 */
	public static function exception_envelope( ?\Throwable $e = null ): array {
		// The wire body still says nothing about the exception — leaking a
		// message or a stack trace to an MCP caller is the thing Feature 013's
		// SEC-021-T06 forbids. But swallowing it entirely left the debug log
		// empty too, so the only signal anyone got was
		// `mailerpress_ability_exception` with no way to find the cause. That
		// is how `update-contact` silently sent the wrong tag shape for weeks
		// (issue #120): the envelope was identical whether MailerPress
		// rejected the payload, the route had moved, or our own code threw.
		if ( null !== $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operator-facing diagnostics; the wire body stays sanitized.
			error_log(
				sprintf(
					'devxpert-pro MailerPress ability exception: %s in %s:%d — %s',
					get_class( $e ),
					$e->getFile(),
					$e->getLine(),
					$e->getMessage()
				)
			);
		}

		return array(
			'success'    => false,
			'message'    => __( 'MailerPress ability handler threw an unexpected exception. Check the WordPress debug log.', 'devxpert-pro' ),
			'error_code' => 'mailerpress_ability_exception',
		);
	}

	/**
	 * Normalize tag / list ids into the object shape MailerPress's contact
	 * editors require.
	 *
	 * `Contacts::edit` and `Contacts::editSingle` read `$tag['id']` and
	 * `$list['id']` directly, with no normalization — so a bare integer makes
	 * PHP 8 throw on the array access and the whole request dies. Verified
	 * against MailerPress 2.2, not just the version the bug was found on.
	 *
	 * Note this is NOT needed for `create-contact`: that path goes through
	 * `ContactUpsertService::normalizeRelationIds()`, which already accepts
	 * either shape. The strict readers are the edit endpoints specifically.
	 *
	 * Accepts either shape on input so a caller that already sends
	 * `[ [ 'id' => 5 ] ]` keeps working, and drops anything non-positive
	 * rather than sending `{"id":0}` for MailerPress to act on.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $ids Array of ints, or of `{id: int}` objects.
	 * @return array<int, array{id: int}>
	 */
	public static function relation_ids( $ids ): array {
		$out = array();

		foreach ( (array) $ids as $id ) {
			$id = is_array( $id ) ? (int) ( $id['id'] ?? 0 ) : (int) $id;
			if ( $id > 0 ) {
				$out[] = array( 'id' => $id );
			}
		}

		return $out;
	}

	/**
	 * Dispatch a request against a MailerPress REST route via `rest_do_request()`.
	 *
	 * We use WP's own REST dispatcher rather than instantiating MailerPress's
	 * controller classes directly for two reasons:
	 *   1. MailerPress uses a PHP-DI container (see `MailerPress\Core\Kernel::executeEndpoints`)
	 *      to instantiate controllers with constructor-injected services — there
	 *      is no `::instance()` singleton pattern to reach past.
	 *   2. MailerPress registers its routes via PHP 8 `#[Endpoint(...)]` attributes
	 *      reflected at boot time; the REST server is the authoritative execution
	 *      path. `rest_do_request()` reuses the already-initialized router (cheap;
	 *      does NOT re-fire `rest_api_init`) and preserves the caller's user
	 *      context for `current_user_can()` checks.
	 *
	 * @param string               $method HTTP method (`GET` / `POST` / `PUT` / `DELETE`).
	 * @param string               $route  Path RELATIVE to the MailerPress namespace — e.g. `'contacts/all'` (no leading slash, no `/wp-json/mailerpress/v1/` prefix).
	 * @param array<string, mixed> $params Body / query params — keyed as the MailerPress endpoint expects.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function dispatch_rest( string $method, string $route, array $params = array() ) {
		$request = new \WP_REST_Request( $method, '/' . self::REST_NAMESPACE . '/' . ltrim( $route, '/' ) );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		// MailerPress's REST permission callback (`\MailerPress\Api\Permissions::checkAuthentication`
		// at `Permissions.php:86`) demands `X-WP-Nonce` for cookie-authenticated users.
		// Internal `rest_do_request()` dispatches (from an MCP ability handler,
		// WP-CLI, cron, etc.) don't carry a browser's session nonce, so we
		// generate one here. `wp_create_nonce()` returns an empty string for
		// unauthenticated contexts — in which case MailerPress rightly rejects
		// the request one step earlier via its `is_user_logged_in()` guard.
		// This does NOT weaken auth: the ability's own `permission_callback`
		// already gates on `current_user_can('manage_options')`.
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		// Defense-in-depth: for non-GET methods, ALSO set the JSON body +
		// Content-Type so endpoints that read via `$request->get_json_params()`
		// (rather than `$request->get_param()`) see the same data. MailerPress
		// Pro's `Cpt::update_field` uses exactly that accessor — free MailerPress
		// endpoints may follow suit in future versions. Kept in the free Guard
		// for parity with `MailerPress_Pro_Guard::dispatch_rest`.
		if ( 'GET' !== strtoupper( $method ) && ! empty( $params ) ) {
			$request->set_body( wp_json_encode( $params ) );
			$request->set_header( 'Content-Type', 'application/json' );
		}

		return rest_do_request( $request );
	}

	/**
	 * Unwrap a `\WP_REST_Response` / `\WP_Error` (as returned by `dispatch_rest()`)
	 * into the abilities-manager envelope shape:
	 *
	 *   array{success: bool, data?: mixed, message?: string, error_code?: string}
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
					'message'    => is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : sprintf( 'MailerPress returned HTTP %d.', $status ),
					'error_code' => is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : 'mailerpress_error',
				);
		}
		// Raw payload (e.g., a controller method that returned an array directly).
		return array(
			'success' => true,
			'data'    => Numeric_Payload::normalize( $result ),
		);
	}
}
