<?php
/**
 * GeoDirectory availability + REST-dispatch helper for the devxpert-pro
 * GeoDirectory ability suite.
 *
 * Sibling of `MailerPress_Guard` (Feature 014) — same shape, different probe /
 * category / prefix / namespace. Kept as a separate class so each integration
 * owns its own frozen constants and can evolve independently (D16).
 *
 * GeoDirectory-specific concerns this guard absorbs so no ability has to:
 *
 *   - **`rest_base` is NOT the post type.** GeoDirectory rewrites each listing
 *     CPT's `rest_base` to its `has_archive` slug, so `gd_place` is served at
 *     `/geodir/v2/places`, not `/geodir/v2/gd_place`. Every route this guard
 *     builds resolves the base via `post_type_rest_base()`; an ability that
 *     hardcoded the post type would 404.
 *   - **The whole REST API is switchable.** `geodir_api_enabled()` (option
 *     `rest_api_enabled`) gates route registration. When it is off, only the
 *     public markers route exists and everything else 404s with a confusing
 *     `rest_no_route`, so `api_disabled_envelope()` reports the real cause.
 *   - **Add-on presence changes the available surface.** Location Manager adds
 *     location/proximity params to the listings collection; Custom Post Types
 *     adds linked-post params. The `has_*()` probes let abilities advertise and
 *     validate those params only when they will actually work.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory;

defined( 'ABSPATH' ) || exit;

final class GeoDirectory_Guard {

	/**
	 * The FQN of the GeoDirectory bootstrap class we probe for.
	 */
	public const PROBE_CLASS = '\\GeoDirectory';

	/**
	 * Frozen ability-category slug — every GeoDirectory ability MUST declare
	 * `category => self::CATEGORY` so the abilities-manager groups them under
	 * one card. Also used by `Category_Registrar`.
	 */
	public const CATEGORY = 'devxpert-geodirectory';

	/**
	 * Namespace prefix for every ability `name`, e.g. `geodirectory/list-listings`.
	 * Kept distinct from CATEGORY per D16 so the agent-facing identifier and the
	 * provider-brand grouping can evolve independently.
	 */
	public const NAME_PREFIX = 'geodirectory';

	/**
	 * Human-readable category label for the abilities-manager UI.
	 */
	public const CATEGORY_LABEL = 'Devxpert Pro — GeoDirectory';

	/**
	 * Top-level `tab_group` for the abilities-manager Integrations page.
	 */
	public const TAB_GROUP = 'geodirectory';

	/**
	 * GeoDirectory REST namespace — every dispatched route lives under
	 * `/wp-json/geodir/v2/…`. Frozen public string.
	 */
	public const REST_NAMESPACE = 'geodir/v2';

	/**
	 * Cheap presence check — is GeoDirectory loaded in this PHP process?
	 */
	public static function is_available(): bool {
		return class_exists( self::PROBE_CLASS );
	}

	/**
	 * Is GeoDirectory's REST API switched on?
	 *
	 * Distinct from `is_available()`: the plugin can be active with its API
	 * disabled, in which case every route below 404s.
	 */
	public static function is_api_enabled(): bool {
		if ( function_exists( 'geodir_api_enabled' ) ) {
			return (bool) \geodir_api_enabled();
		}
		// Mirror the plugin's own default when the helper is unavailable.
		return function_exists( 'geodir_get_option' )
			? 'yes' === \geodir_get_option( 'rest_api_enabled', 'yes' )
			: true;
	}

	/**
	 * Is the Location Manager add-on active? Gates location + proximity params.
	 */
	public static function has_location_manager(): bool {
		return defined( 'GEODIRLOCATION_VERSION' );
	}

	/**
	 * Is the Custom Post Types add-on active? Gates linked-post params and
	 * multi-directory-type management.
	 */
	public static function has_custom_post_types(): bool {
		return class_exists( '\\GeoDir_CP' );
	}

	/**
	 * Are neighbourhoods switched on?
	 *
	 * Distinct from `has_location_manager()`: neighbourhoods ship with Location
	 * Manager but are OFF by default behind the `lm_enable_neighbourhoods`
	 * option. When off, the `/locations/neighbourhoods` route is never
	 * registered and the `neighbourhood` collection param is never added, so
	 * both silently do nothing rather than erroring.
	 */
	public static function has_neighbourhoods(): bool {
		if ( ! self::has_location_manager() ) {
			return false;
		}
		if ( class_exists( '\\GeoDir_Location_Neighbourhood' ) ) {
			return (bool) \GeoDir_Location_Neighbourhood::is_active();
		}
		return (bool) self::get_option( 'lm_enable_neighbourhoods', false );
	}

	/**
	 * Is the Pricing Manager add-on active?
	 *
	 * The plugin directory is `geodir_payment_manager` but the product is named
	 * "Pricing Manager" and its class is `GeoDir_Pricing` — probing on the
	 * directory name or on a `GeoDir_Payment*` class would miss.
	 */
	public static function has_pricing(): bool {
		return class_exists( '\\GeoDir_Pricing' );
	}

	/**
	 * Is the Advanced Search Filters add-on active?
	 */
	public static function has_advanced_search(): bool {
		return class_exists( '\\GeoDir_Adv_Search' );
	}

	/**
	 * Is the Franchise add-on active?
	 */
	public static function has_franchise(): bool {
		return class_exists( '\\GeoDir_Franchise' );
	}

	/**
	 * Is the BuddyPress integration add-on active?
	 */
	public static function has_buddypress(): bool {
		return class_exists( '\\GeoDir_BuddyPress' );
	}

	/**
	 * Canned envelope for an ability whose add-on is not active.
	 *
	 * @param string $addon Human-readable add-on name.
	 * @return array<string, mixed>
	 */
	public static function addon_required_envelope( string $addon ): array {
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: %s: GeoDirectory add-on name */
				__( 'This ability requires the GeoDirectory %s add-on, which is not active on this site.', 'devxpert-pro' ),
				$addon
			),
			'error_code' => 'geodirectory_addon_required',
		);
	}

	/**
	 * Every registered GeoDirectory listing post type (e.g. `gd_place`).
	 *
	 * @return array<int, string>
	 */
	public static function post_types(): array {
		if ( ! function_exists( 'geodir_get_posttypes' ) ) {
			return array();
		}
		return array_values( array_map( 'strval', (array) \geodir_get_posttypes( 'names' ) ) );
	}

	/**
	 * The default listing post type, or '' when GeoDirectory has none.
	 */
	public static function default_post_type(): string {
		if ( function_exists( 'geodir_get_default_posttype' ) ) {
			$default = (string) \geodir_get_default_posttype();
			if ( '' !== $default ) {
				return $default;
			}
		}
		$types = self::post_types();
		return $types[0] ?? '';
	}

	/**
	 * Is this a GeoDirectory listing post type?
	 */
	public static function is_post_type( string $post_type ): bool {
		return '' !== $post_type && in_array( $post_type, self::post_types(), true );
	}

	/**
	 * Resolve a listing post type to the REST base its routes are served under.
	 *
	 * GeoDirectory sets `rest_base` to the CPT's `has_archive` slug, so
	 * `gd_place` → `places`. Falls back to the post type itself if the object
	 * carries no base, which keeps the failure a clean 404 rather than a fatal.
	 */
	public static function post_type_rest_base( string $post_type ): string {
		$object = get_post_type_object( $post_type );
		if ( $object instanceof \WP_Post_Type && ! empty( $object->rest_base ) ) {
			return (string) $object->rest_base;
		}
		return $post_type;
	}

	/**
	 * Canned envelope for when GeoDirectory is not loaded.
	 *
	 * @return array<string, mixed>
	 */
	public static function unavailable_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( 'GeoDirectory is not active on this site. Install and activate GeoDirectory to use this ability.', 'devxpert-pro' ),
			'error_code' => 'geodirectory_unavailable',
		);
	}

	/**
	 * Canned envelope for when GeoDirectory is active but its REST API is off.
	 *
	 * @return array<string, mixed>
	 */
	public static function api_disabled_envelope(): array {
		return array(
			'success'    => false,
			'message'    => __( "GeoDirectory's REST API is disabled. Enable it under GeoDirectory → Settings → API before using this ability.", 'devxpert-pro' ),
			'error_code' => 'geodirectory_api_disabled',
		);
	}

	/**
	 * Canned envelope for an unknown / non-GeoDirectory post type.
	 *
	 * @param string $post_type The rejected value.
	 * @return array<string, mixed>
	 */
	public static function unknown_post_type_envelope( string $post_type ): array {
		$known = self::post_types();
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: 1: submitted post type, 2: comma-separated list of valid post types */
				__( '%1$s is not a GeoDirectory listing type on this site. Valid types: %2$s.', 'devxpert-pro' ),
				'' === $post_type ? '(empty)' : $post_type,
				empty( $known ) ? __( '(none registered)', 'devxpert-pro' ) : implode( ', ', $known )
			),
			'error_code' => 'geodirectory_unknown_post_type',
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
			'message'    => __( 'GeoDirectory ability handler threw an unexpected exception. Check the WordPress debug log.', 'devxpert-pro' ),
			'error_code' => 'geodirectory_ability_exception',
		);
	}

	/**
	 * Dispatch a request against a GeoDirectory REST route via `rest_do_request()`.
	 *
	 * Reuses the already-initialized router (does NOT re-fire `rest_api_init`)
	 * and preserves the caller's user context for the route's own capability
	 * checks. The ability's `permission_callback` has already gated on
	 * `manage_options` before this runs.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Path relative to the namespace, e.g. `'places'` — no leading slash.
	 * @param array<string, mixed> $params Query / body params.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function dispatch_rest( string $method, string $route, array $params = array() ) {
		$request = new \WP_REST_Request( $method, '/' . self::REST_NAMESPACE . '/' . ltrim( $route, '/' ) );

		foreach ( $params as $key => $value ) {
			if ( null === $value ) {
				continue; // Never send nulls — GD treats a present-but-null param as a real filter.
			}
			$request->set_param( $key, $value );
		}

		// Internal dispatches carry no browser session nonce. GeoDirectory
		// relaxes nonce checks for its own routes, but sending one costs
		// nothing and matches the house pattern established in B13.
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		// Defense-in-depth for endpoints that read via `get_json_params()`
		// rather than `get_param()` (B13).
		if ( 'GET' !== strtoupper( $method ) && ! empty( $params ) ) {
			$request->set_body( (string) wp_json_encode( $params ) );
			$request->set_header( 'Content-Type', 'application/json' );
		}

		return rest_do_request( $request );
	}

	/**
	 * Unwrap a `\WP_REST_Response` / `\WP_Error` into the abilities-manager
	 * envelope shape.
	 *
	 * Rows are cast to arrays on the way out: GeoDirectory controllers mix
	 * `stdClass` and array shapes depending on whether the underlying query
	 * used `ARRAY_A`, and array-assuming callers fatal on the object form (B14).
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
					: sprintf( /* translators: %d: HTTP status code */ __( 'GeoDirectory returned HTTP %d.', 'devxpert-pro' ), $status ),
				'error_code' => is_array( $data ) && isset( $data['code'] )
					? (string) $data['code']
					: 'geodirectory_error',
			);
		}

		return array(
			'success' => true,
			'data'    => self::normalize( $result ),
		);
	}

	/**
	 * Recursively cast stdClass to array so downstream consumers see one shape (B14).
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function normalize( $value ) {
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
	 * Shared precondition check for every ability's `execute()`.
	 *
	 * Returns an error envelope when GeoDirectory is absent or its REST API is
	 * off, or null when it is safe to dispatch.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function preflight(): ?array {
		if ( ! self::is_available() ) {
			return self::unavailable_envelope();
		}
		if ( ! self::is_api_enabled() ) {
			return self::api_disabled_envelope();
		}
		return null;
	}

	/**
	 * GeoDirectory's directory-page option keys, mapped to the short `$page`
	 * argument `geodir_get_page_id()` expects (it prepends `page_` itself).
	 *
	 * These live inside the single serialized `geodir_settings` option and are
	 * NOT exposed by any REST route, so page abilities go through
	 * `geodir_get_option()` / `geodir_update_option()` rather than dispatch.
	 *
	 * @var array<string, string>
	 */
	public const PAGE_KEYS = array(
		'page_add'              => 'add',
		'page_search'           => 'search',
		'page_location'         => 'location',
		'page_archive'          => 'archive',
		'page_archive_item'     => 'archive_item',
		'page_details'          => 'details',
		'page_terms_conditions' => 'terms_conditions',
	);

	/**
	 * The four page keys that support a per-listing-type override, stored under
	 * `geodir_settings['post_types'][{cpt}][{key}]`. The other three are
	 * site-wide only.
	 *
	 * @var array<int, string>
	 */
	public const PER_CPT_PAGE_KEYS = array( 'page_add', 'page_details', 'page_archive', 'page_archive_item' );

	/**
	 * Read a GeoDirectory setting.
	 *
	 * @param string $key     Option key inside `geodir_settings`.
	 * @param mixed  $default Fallback when unset.
	 * @return mixed
	 */
	public static function get_option( string $key, $default = false ) {
		return function_exists( 'geodir_get_option' ) ? \geodir_get_option( $key, $default ) : $default;
	}

	/**
	 * Resolve a directory page id.
	 *
	 * `geodir_get_page_id()` returns **-1**, not 0 or false, when the page is
	 * unset — a caller testing truthiness would read -1 as "configured".
	 * Normalized to 0 here so "unset" has one unambiguous representation.
	 *
	 * @param string $page      Short page name, e.g. `add`.
	 * @param string $post_type Optional per-CPT override.
	 * @return int Page id, or 0 when unset.
	 */
	public static function page_id( string $page, string $post_type = '' ): int {
		if ( ! function_exists( 'geodir_get_page_id' ) ) {
			return 0;
		}
		$id = (int) \geodir_get_page_id( $page, $post_type );
		return $id > 0 ? $id : 0;
	}

	/**
	 * Canned envelope for a GeoDirectory PHP API that isn't loaded.
	 *
	 * Distinct from `unavailable_envelope()`: GeoDirectory can be active while
	 * a specific admin-settings class has not been loaded, because several of
	 * them are only required on admin requests.
	 *
	 * @param string $symbol The missing function or class.
	 * @return array<string, mixed>
	 */
	public static function missing_api_envelope( string $symbol ): array {
		return array(
			'success'    => false,
			'message'    => sprintf(
				/* translators: %s: the missing GeoDirectory function or class name */
				__( 'GeoDirectory is active but %s is not loaded in this request, so this ability cannot run. This usually means the GeoDirectory version installed here does not provide it.', 'devxpert-pro' ),
				$symbol
			),
			'error_code' => 'geodirectory_api_missing',
		);
	}

	/**
	 * Load GeoDirectory's admin-settings classes.
	 *
	 * The custom-field, tab and sort-field write APIs are static methods on
	 * `GeoDir_Settings_Cpt_*` classes that GeoDirectory only requires on admin
	 * screens. An ability invoked over REST or WP-CLI runs outside that path,
	 * so the class is missing even though the plugin is fully active. Nudging
	 * the autoloader here keeps those abilities working in every context.
	 *
	 * @param string $class_name Fully-qualified class name to ensure.
	 * @return bool Whether the class is now available.
	 */
	public static function ensure_admin_class( string $class_name ): bool {
		if ( class_exists( $class_name ) ) {
			return true;
		}

		// GeoDirectory registers its admin classes through this loader; calling
		// it is idempotent and safe outside wp-admin.
		if ( class_exists( '\\GeoDir_Admin' ) && defined( 'GEODIRECTORY_PLUGIN_DIR' ) ) {
			$map  = array(
				'\\GeoDir_Settings_Cpt_Cf'      => 'includes/admin/settings/class-geodir-settings-cpt-cf.php',
				'\\GeoDir_Settings_Cpt_Tabs'    => 'includes/admin/settings/class-geodir-settings-cpt-tabs.php',
				'\\GeoDir_Settings_Cpt_Sorting' => 'includes/admin/settings/class-geodir-settings-cpt-sorting.php',
			);
			$file = $map[ $class_name ] ?? '';
			if ( '' !== $file ) {
				$path = GEODIRECTORY_PLUGIN_DIR . $file;
				if ( is_readable( $path ) ) {
					require_once $path;
				}
			}
		}

		return class_exists( $class_name );
	}

	/**
	 * Control keys an ability owns itself. A site-defined custom field with one
	 * of these `htmlvar_name`s would otherwise let a `fields` payload overwrite
	 * the ability's own routing/confirmation arguments.
	 *
	 * @var array<int, string>
	 */
	public const RESERVED_WRITE_KEYS = array( 'id', 'post_type', 'context', 'fields', 'confirm_name', 'confirm_count', 'confirm_phrase', 'force' );

	/**
	 * Merge a free-form `fields` object into a REST write payload.
	 *
	 * GeoDirectory accepts custom fields as FLAT top-level request params — it
	 * does `(object) $request->get_params()` and hands the lot to
	 * `wp_insert_post()`, where `GeoDir_Post_Data::save_post()` picks out each
	 * field by `htmlvar_name`. There is no nested container, so the ability's
	 * `fields` object has to be flattened up rather than passed through.
	 *
	 * Keys that would collide with the ability's own control arguments are
	 * rejected rather than silently dropped or silently honored.
	 *
	 * @param array<string, mixed> $params Payload being built.
	 * @param mixed                $fields Caller's `fields` value.
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>|null} [ params, error_envelope|null ]
	 */
	public static function merge_custom_fields( array $params, $fields ): array {
		if ( empty( $fields ) ) {
			return array( $params, null );
		}

		if ( ! is_array( $fields ) ) {
			return array(
				$params,
				array(
					'success'    => false,
					'message'    => __( '`fields` must be an object of htmlvar_name => value pairs. Call geodirectory/list-listing-fields to see the valid keys for this listing type.', 'devxpert-pro' ),
					'error_code' => 'geodirectory_invalid_fields',
				),
			);
		}

		foreach ( $fields as $key => $value ) {
			$key = (string) $key;

			if ( in_array( $key, self::RESERVED_WRITE_KEYS, true ) ) {
				return array(
					$params,
					array(
						'success'    => false,
						'message'    => sprintf(
							/* translators: %s: the rejected field key */
							__( '`%s` is a reserved argument of this ability and cannot be set through `fields`. Pass it as a top-level argument instead.', 'devxpert-pro' ),
							$key
						),
						'error_code' => 'geodirectory_reserved_field_key',
					),
				);
			}

			$params[ $key ] = $value;
		}

		return array( $params, null );
	}

	/**
	 * Resolve and validate a post type from ability input.
	 *
	 * Falls back to the site's default listing type when the caller omits it,
	 * so single-directory sites need not pass it at all.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{0: string, 1: array<string, mixed>|null} [ post_type, error_envelope|null ]
	 */
	public static function resolve_post_type( array $input ): array {
		$post_type = trim( (string) ( $input['post_type'] ?? '' ) );
		if ( '' === $post_type ) {
			$post_type = self::default_post_type();
		}
		if ( ! self::is_post_type( $post_type ) ) {
			return array( '', self::unknown_post_type_envelope( $post_type ) );
		}
		return array( $post_type, null );
	}
}
