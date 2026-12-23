<?php
/**
 * BuddyBoss availability + REST-dispatch helper for the devxpert-pro
 * BuddyBoss ability suite.
 *
 * Sibling of `LearnDash_Guard` (Feature 025) and `GeoDirectory_Guard`
 * (Feature 022) — same shape, different probe / category / prefix / namespace.
 * Kept as a separate class so each integration owns its own frozen constants
 * and can evolve independently (D16).
 *
 * BuddyBoss-specific concerns this guard absorbs so no ability has to:
 *
 *   - **Dispatch goes through REST, not the PHP layer.** This inverts the
 *     LearnDash decision, and for a specific reason: BuddyBoss's PHP write
 *     functions do NO authorization whatsoever. `groups_ban_member()`,
 *     `bp_activity_delete()` and `messages_delete_thread()` execute whatever
 *     they are handed. Every guard in the plugin lives in the REST
 *     controllers' `permission_callback`s, so calling PHP directly would mean
 *     reimplementing all of it — and one mistake there is a privacy hole
 *     rather than a bug.
 *   - **The namespace is filterable.** `bp_rest_namespace()` and
 *     `bp_rest_version()` are both `apply_filters`-terminated, so the base is
 *     resolved at runtime rather than hardcoded to `buddyboss/v1`.
 *   - **Routes, not classes.** If the separate *BuddyBoss Platform REST API*
 *     plugin is active, the bundled controller classes never register and that
 *     plugin's own copies serve the same routes. Anything keyed on class names
 *     would break; route-keyed dispatch does not.
 *   - **Component gating.** `BP_Component::rest_api_init()` returns early
 *     unless `bp_is_active( $id )`, so deactivating Groups removes every
 *     `/groups/*` route. Each ability preflights its component and says so,
 *     rather than surfacing a bare `rest_no_route`.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss;

defined( 'ABSPATH' ) || exit;

final class BuddyBoss_Guard {

	/**
	 * The FQN of the BuddyBoss bootstrap class.
	 *
	 * Kept for convention parity with the sibling guards, but deliberately NOT
	 * what `is_available()` tests — see that method.
	 */
	public const PROBE_CLASS = '\\BuddyPress';

	/**
	 * Frozen ability-category slug — every BuddyBoss ability MUST declare
	 * `category => self::CATEGORY` so the abilities-manager groups them under
	 * one card. Also used by `Category_Registrar`.
	 */
	public const CATEGORY = 'devxpert-buddyboss';

	/**
	 * Namespace prefix for every ability `name`, e.g. `buddyboss/list-members`.
	 * Kept distinct from CATEGORY per D16 so the agent-facing identifier and the
	 * provider-brand grouping can evolve independently.
	 */
	public const NAME_PREFIX = 'buddyboss';

	/**
	 * Human-readable category label for the abilities-manager UI.
	 */
	public const CATEGORY_LABEL = 'Devxpert Pro — BuddyBoss';

	/**
	 * Top-level `tab_group` for the abilities-manager Integrations page.
	 */
	public const TAB_GROUP = 'buddyboss';

	/**
	 * Fallback REST namespace, used only when the runtime helpers are missing.
	 *
	 * `rest_base()` resolves the live value instead; this exists so a broken
	 * install fails with a clean 404 rather than a fatal.
	 */
	public const REST_NAMESPACE = 'buddyboss/v1';

	/**
	 * Minimum BuddyBoss version this suite is written against.
	 *
	 * 3.4.0 introduced the Settings 2.0 feature registry and the `bb-features/`
	 * tree; the route shapes this suite dispatches to are stable from 3.4.
	 */
	public const MIN_VERSION = '3.4.0';

	/**
	 * Routes this suite will never call, whatever an ability asks for.
	 *
	 * Enforced centrally in `dispatch()` rather than trusted to each ability,
	 * because the cost of one slip is disproportionate:
	 *
	 *   - `components` activates and deactivates entire components site-wide.
	 *   - `settings` writes site options INCLUDING the REST kill switches, so
	 *     an agent holding it could disable its own guardrails.
	 *   - `signup` is account creation; that belongs to humans.
	 *   - the two `proxy` routes and both `link-preview` routes are
	 *     server-side URL fetchers — SSRF-adjacent, and gated only on
	 *     `is_user_logged_in()` upstream.
	 *
	 * @var string[]
	 */
	public const DENIED_ROUTES = array(
		'components',
		'settings',
		'signup',
		'help-content/proxy',
		'integrations/proxy',
		'activity/link-preview',
		'forums/link-preview',
	);

	/**
	 * Components this suite touches, mapped to the sub-groups that need them.
	 *
	 * `document` and `video` are absent deliberately: BuddyBoss force-syncs
	 * them to `media` on every `bp_init` (`bp-core/bp-core-actions.php:157`),
	 * so `media` is the only honest thing to probe for any of the three.
	 *
	 * @var array<string, string>
	 */
	public const COMPONENT_LABELS = array(
		'members'       => 'Member Profiles',
		'xprofile'      => 'Profile Fields',
		'activity'      => 'Activity Feeds',
		'groups'        => 'Social Groups',
		'friends'       => 'Member Connections',
		'messages'      => 'Private Messaging',
		'notifications' => 'Notifications',
		'media'         => 'Media Uploading',
		'forums'        => 'Forum Discussions',
		'moderation'    => 'Moderation',
		'invites'       => 'Email Invites',
		'search'        => 'Network Search',
		'settings'      => 'Account Settings',
	);

	/**
	 * Cheap presence check — is BuddyBoss loaded and usable in this process?
	 *
	 * Deliberately not `class_exists( self::PROBE_CLASS )`. BuddyBoss ships a
	 * class literally named `BuddyPress` and spoofs `BP_VERSION` as `'4.3.0'`,
	 * so both are ambiguous with real BuddyPress. `BP_PLATFORM_VERSION` is
	 * defined at file-load time (`bp-loader.php:28`) and is unique to
	 * BuddyBoss, which makes it both earlier and unambiguous.
	 */
	public static function is_available(): bool {
		return defined( 'BP_PLATFORM_VERSION' )
			&& function_exists( 'buddypress' )
			&& function_exists( 'bp_is_active' );
	}

	/**
	 * Is the loaded BuddyBoss new enough for the routes this suite calls?
	 */
	public static function is_supported_version(): bool {
		if ( ! defined( 'BP_PLATFORM_VERSION' ) ) {
			return false;
		}
		return version_compare( (string) BP_PLATFORM_VERSION, self::MIN_VERSION, '>=' );
	}

	/**
	 * Is one BuddyBoss component switched on?
	 *
	 * Reads the LEGACY registry via `bp_is_active()`, not the newer
	 * `bb-active-features` option. That is deliberate: `BP_Component::rest_api_init()`
	 * gates on `bp_is_active()`, so it is the legacy registry that decides
	 * whether a route exists at all. The two registries are dual-written but
	 * can drift — on the development site they already hold different numbers
	 * of entries — and only one of them can be the authority here.
	 *
	 * @param string $component Component slug, e.g. `groups`.
	 */
	public static function component_active( string $component ): bool {
		if ( ! function_exists( 'bp_is_active' ) ) {
			return false;
		}
		return (bool) \bp_is_active( $component );
	}

	/**
	 * Is BuddyBoss's REST surface switched on at all?
	 */
	public static function is_rest_available(): bool {
		if ( ! function_exists( 'bp_rest_api_is_available' ) ) {
			return false;
		}
		return (bool) \bp_rest_api_is_available();
	}

	/**
	 * The live REST namespace, resolved rather than hardcoded.
	 *
	 * Both halves pass through `apply_filters`, so a site can rename either.
	 */
	public static function rest_base(): string {
		if ( ! function_exists( 'bp_rest_namespace' ) || ! function_exists( 'bp_rest_version' ) ) {
			return self::REST_NAMESPACE;
		}

		$namespace = trim( (string) \bp_rest_namespace(), '/' );
		$version   = trim( (string) \bp_rest_version(), '/' );

		if ( '' === $namespace || '' === $version ) {
			return self::REST_NAMESPACE;
		}

		return $namespace . '/' . $version;
	}

	/**
	 * Shared precondition check for every ability's `execute()`.
	 *
	 * @param string $component Component the ability needs, '' to skip that check.
	 * @return array<string, mixed>|null Error envelope, or null when safe to proceed.
	 */
	public static function preflight( string $component = '' ): ?array {
		if ( ! self::is_available() ) {
			return self::unavailable_envelope();
		}

		if ( ! self::is_supported_version() ) {
			return self::unsupported_version_envelope();
		}

		if ( ! self::is_rest_available() ) {
			return self::rest_disabled_envelope();
		}

		if ( '' !== $component && ! self::component_active( $component ) ) {
			return self::component_inactive_envelope( $component );
		}

		return null;
	}

	/**
	 * Dispatch a request against a BuddyBoss REST route.
	 *
	 * Reuses the already-initialized router via `rest_do_request()` and
	 * preserves the caller's user context, so every `permission_callback` and
	 * every `bp_rest_*_permissions_check` filter still runs. That inheritance
	 * is the whole reason this suite dispatches over REST.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Path relative to the namespace — no leading slash.
	 * @param array<string, mixed> $params Query / body params.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function dispatch( string $method, string $route, array $params = array() ) {
		$route = ltrim( $route, '/' );

		// Central enforcement, rather than trusting every ability to remember.
		// A denied route reaching here is a bug in the calling ability, so it
		// fails loudly instead of being silently dropped.
		foreach ( self::DENIED_ROUTES as $denied ) {
			if ( $route === $denied || 0 === strpos( $route, $denied . '/' ) ) {
				return new \WP_Error(
					'devxpert_denied_route',
					sprintf(
						/* translators: %s: the REST route that was refused */
						__( 'The route %s is on this suite\'s deny-list and is never called. It can activate components, rewrite site settings, or fetch arbitrary URLs server-side.', 'devxpert-mcp' ),
						$route
					),
					array( 'status' => 403 )
				);
			}
		}

		self::sync_logged_in_user();

		$request = new \WP_REST_Request( $method, '/' . self::rest_base() . '/' . $route );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		if ( 'GET' !== strtoupper( $method ) && ! empty( $params ) ) {
			$request->set_body( (string) wp_json_encode( $params ) );
			$request->set_header( 'Content-Type', 'application/json' );
		}

		return rest_do_request( $request );
	}

	/**
	 * Make BuddyPress agree with WordPress about who is logged in.
	 *
	 * `bp_loggedin_user_id()` reads `buddypress()->loggedin_user->id`, which is
	 * populated during `bp_setup_current_user` on a normal page load. Abilities
	 * do not arrive that way: they run inside an already-dispatched request and
	 * hand work to `rest_do_request()`, and in that path BuddyPress's global can
	 * still be 0 while WordPress's current user is perfectly well established.
	 *
	 * That divergence is not cosmetic. Every BuddyBoss route that falls back to
	 * "the logged-in user" then falls back to nobody — `groups_create_group()`
	 * bails on `! $group->creator_id`, and the controller reports a bare
	 * "Cannot create new group." with no hint that the caller was treated as
	 * anonymous. Found exactly that way: `manage-group` refused to create a
	 * group while `groups_create_group()` worked fine when called directly.
	 *
	 * Fixed here rather than in each ability because it affects every route with
	 * a logged-in-user fallback, and because an ability cannot reasonably be
	 * expected to know which those are.
	 *
	 * Only ever fills a gap — if BuddyPress already has a user, or WordPress has
	 * none, nothing is touched.
	 *
	 * @return void
	 */
	private static function sync_logged_in_user(): void {
		$wp_user_id = get_current_user_id();

		if ( $wp_user_id <= 0 || ! function_exists( 'buddypress' ) ) {
			return;
		}

		if ( function_exists( 'bp_loggedin_user_id' ) && (int) \bp_loggedin_user_id() === $wp_user_id ) {
			return;
		}

		$bp = \buddypress();

		if ( ! isset( $bp->loggedin_user ) ) {
			return;
		}

		// Mirrors what bp_setup_current_user() would have set. `id` is what
		// bp_loggedin_user_id() reads; the rest keep dependent helpers coherent.
		$bp->loggedin_user->id       = $wp_user_id;
		$bp->loggedin_user->userdata = function_exists( 'bp_core_get_core_userdata' )
			? \bp_core_get_core_userdata( $wp_user_id )
			: get_userdata( $wp_user_id );

		if ( function_exists( 'bp_core_get_username' ) ) {
			$bp->loggedin_user->fullname = \bp_core_get_user_displayname( $wp_user_id );
			$bp->loggedin_user->domain   = function_exists( 'bp_members_get_user_url' )
				? \bp_members_get_user_url( $wp_user_id )
				: '';
		}
	}

	/**
	 * Read the total-row count from a REST response.
	 *
	 * WP REST puts collection totals in the `X-WP-Total` header rather than the
	 * body, so a list ability that only looked at the payload would report the
	 * size of the current page as if it were the whole set — which reads as
	 * "this community has 20 members" on a site with thousands.
	 *
	 * @param \WP_REST_Response|\WP_Error|mixed $response Dispatch result.
	 * @return int|null Null when the header is absent.
	 */
	public static function total_from( $response ): ?int {
		if ( ! $response instanceof \WP_REST_Response ) {
			return null;
		}

		$headers = $response->get_headers();

		return isset( $headers['X-WP-Total'] ) ? (int) $headers['X-WP-Total'] : null;
	}

	/**
	 * Canned envelope for when BuddyBoss is not loaded.
	 *
	 * @return array<string, mixed>
	 */
	public static function unavailable_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( 'BuddyBoss Platform is not active on this site. Install and activate it to use this ability.', 'devxpert-mcp' ),
			'error_code' => 'buddyboss_unavailable',
		);
	}

	/**
	 * Canned envelope for a BuddyBoss older than this suite supports.
	 *
	 * @return array<string, mixed>
	 */
	public static function unsupported_version_envelope(): array {
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: 1: installed BuddyBoss version, 2: minimum supported version */
				__( 'BuddyBoss Platform %1$s is older than the minimum supported version %2$s. Update BuddyBoss to use this ability.', 'devxpert-mcp' ),
				defined( 'BP_PLATFORM_VERSION' ) ? (string) BP_PLATFORM_VERSION : __( '(unknown)', 'devxpert-mcp' ),
				self::MIN_VERSION
			),
			'error_code' => 'buddyboss_unsupported_version',
		);
	}

	/**
	 * Canned envelope for when BuddyBoss's REST surface is switched off.
	 *
	 * Distinguished from "component off" because the remedy is different: this
	 * one is a site-wide kill switch, not a per-feature toggle.
	 *
	 * @return array<string, mixed>
	 */
	public static function rest_disabled_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( "BuddyBoss's REST API is switched off site-wide, so none of these abilities can reach it. It is controlled by the bp_rest_api_is_available filter.", 'devxpert-mcp' ),
			'error_code' => 'buddyboss_rest_disabled',
		);
	}

	/**
	 * Canned envelope for a component that is switched off.
	 *
	 * Names the component in human terms and says what to do, because the raw
	 * symptom is a 404 on a route that simply does not exist.
	 *
	 * @param string $component Component slug.
	 * @return array<string, mixed>
	 */
	public static function component_inactive_envelope( string $component ): array {
		$label = self::COMPONENT_LABELS[ $component ] ?? $component;

		$extra = '';
		if ( 'media' === $component ) {
			// Worth saying, because documents and videos have their own
			// abilities but no component of their own to switch on.
			$extra = ' ' . __( 'Documents and videos are part of this component too — BuddyBoss keeps all three switched together.', 'devxpert-mcp' );
		}

		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: 1: human component name, 2: component slug */
				__( 'The %1$s component (%2$s) is switched off on this site, so BuddyBoss does not register its REST routes. Enable it under BuddyBoss settings to use this ability.', 'devxpert-mcp' ),
				$label,
				$component
			) . $extra,
			'error_code' => 'buddyboss_component_inactive',
		);
	}

	/**
	 * Canned envelope for an id that is missing or of the wrong kind.
	 *
	 * @param string $kind Entity name, e.g. `group`.
	 * @param int    $id   The rejected id.
	 * @return array<string, mixed>
	 */
	public static function not_found_envelope( string $kind, int $id ): array {
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: 1: entity type, 2: submitted id */
				__( 'No %1$s found with ID %2$d on this site.', 'devxpert-mcp' ),
				$kind,
				$id
			),
			'error_code' => 'buddyboss_not_found',
		);
	}

	/**
	 * Canned envelope for the top-level try/catch in every ability's
	 * `execute()`. Never leaks exception details into the wire body.
	 *
	 * @return array<string, mixed>
	 */
	public static function exception_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( 'BuddyBoss ability handler threw an unexpected exception. Check the WordPress debug log.', 'devxpert-mcp' ),
			'error_code' => 'buddyboss_ability_exception',
		);
	}

	/**
	 * Wrap a successful payload in the house envelope.
	 *
	 * @param mixed $data Payload.
	 * @return array<string, mixed>
	 */
	public static function success( $data ): array {
		return array(
			'success' => true,
			'data'    => self::normalize( $data ),
		);
	}

	/**
	 * Wrap a failure in the house envelope.
	 *
	 * @param string $message    Human-readable cause.
	 * @param string $error_code Machine-readable code.
	 * @return array<string, mixed>
	 */
	public static function failure( string $message, string $error_code ): array {
		return array(
			'success'    => false,
			'message'    => $message,
			'error_code' => $error_code,
		);
	}

	/**
	 * Normalize an arbitrary BuddyBoss return value into the house envelope.
	 *
	 * @param mixed $result WP_Error, WP_REST_Response, or a plain payload.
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

			if ( $status >= 200 && $status < 300 ) {
				return array(
					'success' => true,
					'data'    => self::normalize( $data ),
				);
			}

			$data = is_object( $data ) ? (array) $data : $data;

			return array(
				'success'    => false,
				'message'    => is_array( $data ) && isset( $data['message'] )
					? (string) $data['message']
					: sprintf( /* translators: %d: HTTP status code */ __( 'BuddyBoss returned HTTP %d.', 'devxpert-mcp' ), $status ),
				'error_code' => is_array( $data ) && isset( $data['code'] )
					? (string) $data['code']
					: 'buddyboss_error',
			);
		}

		return array(
			'success' => true,
			'data'    => self::normalize( $result ),
		);
	}

	/**
	 * Recursively cast objects to arrays so downstream consumers see one shape (B14).
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function normalize( $value ) {
		if ( $value instanceof \WP_Post ) {
			$value = $value->to_array();
		}
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::normalize( $item );
			}
		}
		return $value;
	}

	/**
	 * Confirm a destructive ability's guardrail against a live string.
	 *
	 * Resolved server-side at execute time and compared case-insensitively, so
	 * an agent must have actually read the record before it can destroy it
	 * (D18).
	 *
	 * @param string $submitted Caller-supplied confirmation.
	 * @param string $actual    The record's current value.
	 * @param string $field     Input field name, for the message.
	 * @return array<string, mixed>|null Error envelope on mismatch.
	 */
	public static function confirm_match( string $submitted, string $actual, string $field = 'confirm_name' ): ?array {
		$submitted = trim( $submitted );

		if ( '' === $submitted ) {
			return self::failure(
				sprintf(
					/* translators: %s: the confirmation field name */
					__( 'A %s matching the record on this site is required for this destructive ability.', 'devxpert-mcp' ),
					$field
				),
				'invalid_delete_input'
			);
		}

		if ( 0 !== strcasecmp( $submitted, trim( $actual ) ) ) {
			return self::failure(
				sprintf(
					/* translators: 1: confirmation field name, 2: submitted value, 3: the record's actual value */
					__( '%1$s %2$s does not match the record\'s current value %3$s. Nothing was changed.', 'devxpert-mcp' ),
					$field,
					'"' . $submitted . '"',
					'"' . trim( $actual ) . '"'
				),
				'delete_guardrail_mismatch'
			);
		}

		return null;
	}
}
