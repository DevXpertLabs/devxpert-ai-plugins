<?php
/**
 * Base class for per-server embed transport categories.
 *
 * An embed transport is one category of connection method that the
 * `[zoctech_mcp_embed]` shortcode and the `zoctech-pro/mcp-embed` block can
 * publish on the front end — NPM methods, MCP Clients, AI Connectors, plus
 * anything a companion plugin contributes. Each category is represented at
 * runtime by a subclass carrying a stable `transport_key` that aligns 1:1 with
 * the `category` field of mcp-manager's connection-method DTOs.
 *
 * The base owns enumeration, the gate lookup and the per-request memoization;
 * subclasses declare only identity and display metadata. Third parties extend
 * through the `zoctech_mcp_embed_transports` filter and inherit the rest.
 *
 * ## Why this is a copy, not a move
 *
 * This subsystem is duplicated from `zoctech-mcp-manager`'s
 * `Includes\Embeds\AbstractEmbedTransport`. It could not simply move: the free
 * plugin's own `[zoctech_mcp_servers]` shortcode consumes
 * `get_all_registered_transports()` and `is_enabled_for_server()`, and that
 * coupling is locked by its D40 decision, which forbids that shortcode reading
 * the meta keys directly. So the free plugin keeps its copy until that feature
 * is dealt with separately, and this copy serves the embed surface.
 *
 * Both copies therefore read and write THE SAME storage — the meta keys and the
 * filter name below are frozen public strings, byte-identical to the free
 * plugin's, so a server configured through either plugin is honoured by both.
 * Do not "tidy" them. A parity test asserts they still match.
 *
 * @package    Zoctech_Pro
 * @subpackage Includes\McpEmbeds\Transports
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Zoctech_Pro\Includes\McpEmbeds\Transports;

defined( 'ABSPATH' ) || exit;

abstract class Abstract_Embed_Transport {

	/**
	 * Built-in transport classes seeded into the enumeration filter.
	 *
	 * @since 0.11.0
	 * @var   array<int, class-string>
	 */
	public const DEFAULT_TRANSPORT_CLASSES = array(
		Npm_Embed_Transport::class,
		Client_Embed_Transport::class,
		Ai_Connector_Embed_Transport::class,
	);

	/**
	 * Meta key for the master toggle. Presence with value `'1'` means ON;
	 * absence or any other value means OFF.
	 *
	 * Frozen public string — shared with zoctech-mcp-manager.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const META_KEY_MASTER = '_embeds_enabled';

	/**
	 * Meta key holding the per-DTO enable state as a JSON map:
	 *
	 *   {
	 *     "npm": 1,
	 *     "mcp-client": [ "claude-desktop", "vscode" ],
	 *     "connectors": [ "chatgpt", "grok" ]
	 *   }
	 *
	 * A category key present and non-empty means at least one DTO in that
	 * category is enabled; absent or empty means the category is off. `npm`
	 * is a special-case integer because that category carries a single DTO.
	 *
	 * Note the deliberate aliasing between transport keys and JSON keys
	 * (`client` stores under `mcp-client`, `ai_connector` under `connectors`).
	 * That is persisted data — preserve it, do not normalise.
	 *
	 * Frozen public string — shared with zoctech-mcp-manager.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const META_KEY_ITEMS = '_embeds_clients';

	/**
	 * Filter that enumerates transport classes. Frozen public string, shared
	 * with zoctech-mcp-manager so a third-party transport registered once is
	 * seen by both plugins.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const TRANSPORTS_FILTER = 'zoctech_mcp_embed_transports';

	/**
	 * The host's per-server meta store, held as a string and probed before use:
	 * this plugin must load cleanly when zoctech-mcp-manager is absent.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const HOST_META_QUERY = '\\Zoctech_MCP_Manager\\Includes\\Database\\MCPServerMeta\\Query';

	/**
	 * The host's own transport base. A third-party transport may extend either
	 * base while both copies of this subsystem exist.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const HOST_TRANSPORT_BASE = '\\Zoctech_MCP_Manager\\Includes\\Embeds\\AbstractEmbedTransport';

	/**
	 * Per-request memoization for `is_enabled_for_server()`, keyed
	 * `"{server_id}:{transport_key}:{dto_slug}"`.
	 *
	 * @since 0.11.0
	 * @var   array<string, bool>
	 */
	private static array $enabled_cache = array();

	/**
	 * Memoized `transport_key => [ storage_key, is_single ]` map, so static
	 * callers can resolve per-transport specifics without an instance.
	 *
	 * @since 0.11.0
	 * @var   array<string, array{storage_key: string, is_single: bool}>|null
	 */
	private static ?array $meta_map = null;

	/**
	 * Stable machine identifier. MUST match `/\A[a-z0-9_-]{1,64}\z/` —
	 * underscores are allowed because DTO categories use them
	 * (`ai_connector`). Built-ins: `npm`, `client`, `ai_connector`.
	 *
	 * @since 0.11.0
	 */
	abstract public function get_transport_key(): string;

	/**
	 * Translated checkbox label for the Embeds admin tab.
	 *
	 * @since 0.11.0
	 */
	abstract public function get_checkbox_label(): string;

	/**
	 * Display sort order; lower sorts earlier. Built-ins use 10 / 20 / 30.
	 *
	 * @since 0.11.0
	 */
	public function get_priority(): int {
		return 100;
	}

	/**
	 * Optional translated description.
	 *
	 * @since 0.11.0
	 */
	public function get_description(): string {
		return '';
	}

	/**
	 * JSON category key used inside the items blob. Defaults to the transport
	 * key; override to pick a storage-facing alias.
	 *
	 * @since 0.11.0
	 */
	public function get_storage_key(): string {
		return $this->get_transport_key();
	}

	/**
	 * Whether the storage entry is a single scalar (0/1) rather than an array
	 * of enabled DTO slugs. True for categories carrying one logical DTO.
	 *
	 * @since 0.11.0
	 */
	public function is_single_item(): bool {
		return false;
	}

	/**
	 * DTOs this transport gates. Callers iterate the result and check
	 * `is_enabled_for_server( $server_id, $transport_key, $dto['slug'] )`.
	 * Defaults to empty so a companion transport with no known DTOs renders
	 * as an empty category rather than erroring.
	 *
	 * @since 0.11.0
	 * @return array<int, array<string, mixed>>
	 */
	public function get_dtos(): array {
		return array();
	}

	/**
	 * Enumerate every registered transport.
	 *
	 * Fires `zoctech_mcp_embed_transports` once per call seeded with the
	 * built-ins, silently skips unusable entries, validates the key, dedupes
	 * by key (later wins, with a `_doing_it_wrong` under `WP_DEBUG`) and sorts
	 * by priority then key.
	 *
	 * @since 0.11.0
	 * @return array<int, self>
	 */
	public static function get_all_registered_transports(): array {
		/**
		 * Filter the registered embed transport class list.
		 *
		 * @since 0.11.0
		 *
		 * @param array<int, class-string> $fqns Seeded with the built-in transports.
		 */
		$contributed = (array) apply_filters( self::TRANSPORTS_FILTER, self::DEFAULT_TRANSPORT_CLASSES );

		$seen = array();
		foreach ( $contributed as $fqn ) {
			if ( ! is_string( $fqn ) || ! class_exists( $fqn ) ) {
				continue;
			}

			// Accept a subclass of EITHER base. While zoctech-mcp-manager
			// still ships its own copy, a third-party transport registered
			// through the shared filter may extend the host's base instead of
			// this one — the free plugin's version of this check uses a bare
			// `is_subclass_of( $fqn, self::class )`, which would silently drop
			// every such transport here with no warning at all.
			if ( ! is_subclass_of( $fqn, self::class )
				&& ! is_subclass_of( $fqn, ltrim( self::HOST_TRANSPORT_BASE, '\\' ) ) ) {
				continue;
			}

			$instance = new $fqn();

			// A host-base transport is duck-compatible — it carries the same
			// public surface — but it is not an instance of self, so it cannot
			// go into the typed sort below. Skip it rather than fatal; the
			// host's own copy renders it for the host's own surfaces.
			if ( ! $instance instanceof self ) {
				continue;
			}

			$key = $instance->get_transport_key();

			if ( ! is_string( $key ) || ! preg_match( '/\A[a-z0-9_-]{1,64}\z/', $key ) ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					_doing_it_wrong(
						__METHOD__,
						sprintf(
							/* translators: %s: fully-qualified class name of the transport with an invalid key */
							esc_html__( 'Transport %s returned a transport_key not matching /[a-z0-9_-]{1,64}/ — discarded.', 'zoctech-pro' ),
							esc_html( $fqn )
						),
						'0.11.0'
					);
				}
				continue;
			}

			if ( isset( $seen[ $key ] ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				_doing_it_wrong(
					__METHOD__,
					sprintf(
						/* translators: %s: duplicate transport key */
						esc_html__( 'Duplicate embed transport key %s — the later contribution wins.', 'zoctech-pro' ),
						esc_html( $key )
					),
					'0.11.0'
				);
			}

			$seen[ $key ] = $instance;
		}

		// Coerce to int before comparing, so a companion plugin returning a
		// non-int from get_priority() cannot fatal the admin render.
		$instances = array_values( $seen );
		usort(
			$instances,
			static function ( self $a, self $b ): int {
				$cmp = ( (int) $a->get_priority() ) <=> ( (int) $b->get_priority() );
				return 0 !== $cmp ? $cmp : strcmp( $a->get_transport_key(), $b->get_transport_key() );
			}
		);

		return $instances;
	}

	/**
	 * Two-check gate: the server's master toggle is ON, and `$dto_slug`
	 * appears in the items blob under this transport's storage key. Memoized
	 * per request.
	 *
	 * Callers must identify both the category and the specific DTO, e.g.
	 * `is_enabled_for_server( 1, 'client', 'claude-desktop' )`. Pass the DTO's
	 * own `slug`, not a parent array key.
	 *
	 * @since 0.11.0
	 *
	 * @param int    $server_id     Target server's primary key.
	 * @param string $transport_key Category identifier (`npm`, `client`, `ai_connector`, …).
	 * @param string $dto_slug      Specific DTO slug.
	 */
	public static function is_enabled_for_server( int $server_id, string $transport_key, string $dto_slug ): bool {
		$cache_key = $server_id . ':' . $transport_key . ':' . $dto_slug;
		if ( isset( self::$enabled_cache[ $cache_key ] ) ) {
			return self::$enabled_cache[ $cache_key ];
		}

		// Gate 1 — master toggle. Absent or not exactly '1' means OFF, so a
		// site with no embed configuration renders nothing by default.
		$master_raw = self::get_meta( $server_id, self::META_KEY_MASTER );
		if ( null === $master_raw || '1' !== (string) $master_raw ) {
			self::$enabled_cache[ $cache_key ] = false;
			return false;
		}

		// Gate 2 — the DTO's presence inside the items blob.
		$meta   = self::meta_for( $transport_key );
		$items  = self::get_items_for_server( $server_id );
		$entry  = $items[ $meta['storage_key'] ] ?? null;
		$result = self::entry_enables_slug( $entry, $dto_slug, $meta['is_single'] );

		self::$enabled_cache[ $cache_key ] = $result;
		return $result;
	}

	/**
	 * Whether a decoded storage entry enables a DTO slug. Handles the
	 * single-item integer shape and the array-of-slugs shape uniformly.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed  $entry     Decoded value for this category: null, int or array.
	 * @param string $dto_slug  DTO slug to check.
	 * @param bool   $is_single Whether this transport uses the integer shape.
	 */
	public static function entry_enables_slug( $entry, string $dto_slug, bool $is_single ): bool {
		if ( $is_single ) {
			// One logical DTO per category, so the integer covers every slug.
			return null !== $entry && 1 === (int) $entry;
		}
		return is_array( $entry ) && in_array( $dto_slug, $entry, true );
	}

	/**
	 * Resolve a transport key to its storage key and single-item flag, built
	 * lazily so companion transports are honoured without knowing them up
	 * front. Unknown keys fall back to a sane default rather than fataling.
	 *
	 * @since 0.11.0
	 *
	 * @param string $transport_key Transport identifier.
	 * @return array{storage_key: string, is_single: bool}
	 */
	public static function meta_for( string $transport_key ): array {
		if ( null === self::$meta_map ) {
			$map = array();
			foreach ( self::get_all_registered_transports() as $transport ) {
				$map[ $transport->get_transport_key() ] = array(
					'storage_key' => $transport->get_storage_key(),
					'is_single'   => $transport->is_single_item(),
				);
			}
			self::$meta_map = $map;
		}

		return self::$meta_map[ $transport_key ] ?? array(
			'storage_key' => $transport_key,
			'is_single'   => false,
		);
	}

	/**
	 * Fetch and decode the items blob for a server. Returns an empty array
	 * when the row is missing or the payload will not decode, so a manual DB
	 * edit degrades to "nothing enabled" rather than an error.
	 *
	 * @since 0.11.0
	 *
	 * @param int $server_id Server primary key.
	 * @return array<string, mixed>
	 */
	public static function get_items_for_server( int $server_id ): array {
		$raw = self::get_meta( $server_id, self::META_KEY_ITEMS );
		if ( null === $raw || '' === (string) $raw ) {
			return array();
		}
		$decoded = json_decode( (string) $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Persist the items blob for a server, deleting the row when the array is
	 * empty — absence is the canonical "every category off" state.
	 *
	 * @since 0.11.0
	 *
	 * @param int                  $server_id Server primary key.
	 * @param array<string, mixed> $items     Assembled payload.
	 */
	public static function save_items_for_server( int $server_id, array $items ): void {
		$query = self::meta_query();
		if ( null === $query ) {
			return;
		}

		if ( empty( $items ) ) {
			$query::delete_meta( $server_id, self::META_KEY_ITEMS );
			self::flush_cache();
			return;
		}

		$encoded = wp_json_encode( $items );
		if ( false === $encoded ) {
			return; // Refuse to persist garbage.
		}

		$query::update_meta( $server_id, self::META_KEY_ITEMS, $encoded );
		self::flush_cache();
	}

	/**
	 * Persist the master toggle for a server.
	 *
	 * @since 0.11.0
	 *
	 * @param int  $server_id Server primary key.
	 * @param bool $enabled   Whether embeds are enabled for this server.
	 */
	public static function save_master_for_server( int $server_id, bool $enabled ): void {
		$query = self::meta_query();
		if ( null === $query ) {
			return;
		}

		if ( $enabled ) {
			$query::update_meta( $server_id, self::META_KEY_MASTER, '1' );
		} else {
			$query::delete_meta( $server_id, self::META_KEY_MASTER );
		}

		self::flush_cache();
	}

	/**
	 * Whether the master toggle is ON for a server.
	 *
	 * @since 0.11.0
	 *
	 * @param int $server_id Server primary key.
	 */
	public static function is_master_enabled( int $server_id ): bool {
		$raw = self::get_meta( $server_id, self::META_KEY_MASTER );
		return null !== $raw && '1' === (string) $raw;
	}

	/**
	 * Reset the per-request memoization. Production-shape name on purpose, so
	 * companion plugins mutating state mid-request can call it too.
	 *
	 * @since 0.11.0
	 */
	public static function flush_cache(): void {
		self::$enabled_cache = array();
		self::$meta_map      = null;
	}

	/**
	 * Read one meta value through mcp-manager's store, or null when the free
	 * plugin is absent. Every read goes through here so the host probe lives
	 * in exactly one place.
	 *
	 * @since 0.11.0
	 *
	 * @param int    $server_id Server primary key.
	 * @param string $meta_key  Meta key.
	 * @return string|null
	 */
	private static function get_meta( int $server_id, string $meta_key ): ?string {
		$query = self::meta_query();
		if ( null === $query ) {
			return null;
		}

		$value = $query::get_meta( $server_id, $meta_key );
		return null === $value ? null : (string) $value;
	}

	/**
	 * The host meta-store class name when it is usable, else null.
	 *
	 * @since 0.11.0
	 * @return class-string|null
	 */
	private static function meta_query(): ?string {
		$query = ltrim( self::HOST_META_QUERY, '\\' );

		if ( ! class_exists( $query )
			|| ! method_exists( $query, 'get_meta' )
			|| ! method_exists( $query, 'update_meta' )
			|| ! method_exists( $query, 'delete_meta' ) ) {
			return null;
		}

		return $query;
	}

	/**
	 * Fire an action with per-listener isolation, so one listener that throws
	 * cannot stop the others or mask their observation of the same event.
	 *
	 * WordPress's `do_action()` re-raises the first exception and silently
	 * skips every later listener, which is the wrong trade for audit-style
	 * hooks like the embed toggles.
	 *
	 * @since 0.11.0
	 *
	 * @param string $hook    Action hook name.
	 * @param mixed  ...$args Arguments passed to each listener.
	 */
	public static function fire_action_isolated( string $hook, ...$args ): void {
		global $wp_filter;

		if ( ! isset( $wp_filter[ $hook ] ) ) {
			return;
		}

		$callbacks = $wp_filter[ $hook ]->callbacks;
		if ( empty( $callbacks ) ) {
			return;
		}

		ksort( $callbacks, SORT_NUMERIC );
		foreach ( $callbacks as $callback_group ) {
			foreach ( $callback_group as $callback ) {
				if ( ! isset( $callback['function'] ) || ! is_callable( $callback['function'] ) ) {
					continue;
				}
				try {
					call_user_func_array( $callback['function'], $args );
				} catch ( \Throwable $e ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fail forward: a broken listener must not abort the others.
					error_log( sprintf( 'zoctech-pro embed %s listener threw: %s', $hook, $e->getMessage() ) );
				}
			}
		}
	}
}
