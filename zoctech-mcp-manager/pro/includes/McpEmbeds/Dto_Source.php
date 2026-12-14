<?php
/**
 * Guarded reader for mcp-manager's connection-method DTOs.
 *
 * The embed surfaces render connection methods that `zoctech-mcp-manager`
 * discovers and assembles — NPM methods, MCP clients and AI connectors. That
 * registry lives in the free plugin, so every call must be probed first: this
 * plugin has to load and run cleanly when the free plugin is absent, and a
 * missing host degrades to an empty category rather than a fatal.
 *
 * The host class is referenced as a string and never imported, for the same
 * reason `HostCapabilities` does it — see that class for the precedent. All
 * probing is concentrated here so the transports and the renderer stay free of
 * `class_exists()` noise, and so there is exactly one place to update if the
 * host ever renames the registry.
 *
 * DTO shape (host contract): an associative array carrying at least `slug`,
 * `name` and `icon`, optionally `description`. Host DTO strings are NOT
 * pre-escaped — escaping happens at the render boundary in
 * {@see \Zoctech_Pro\Includes\McpEmbeds\Mcp_Embed_Renderer}.
 *
 * @package    Zoctech_Pro
 * @subpackage Includes\McpEmbeds
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Zoctech_Pro\Includes\McpEmbeds;

defined( 'ABSPATH' ) || exit;

final class Dto_Source {

	/**
	 * The host's discovery registry. A string, never imported.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const HOST_REGISTRY = '\\Zoctech_MCP_Manager\\Public\\Discovery\\ConnectionMethodRegistry';

	/**
	 * The host's server-table query, used to resolve a slug to an id.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const HOST_SERVER_QUERY = '\\Zoctech_MCP_Manager\\Includes\\Database\\MCPServer\\Query';

	/**
	 * The host's access-control wrapper.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const HOST_ACCESS_CONTROL = '\\Zoctech_MCP_Manager\\Includes\\AccessControl\\Zoctech_MCP_Access_Control';

	/**
	 * Is the host DTO registry callable right now?
	 *
	 * @since 0.11.0
	 */
	public static function is_available(): bool {
		return null !== self::registry();
	}

	/**
	 * NPM connection methods.
	 *
	 * @since 0.11.0
	 * @return array<int, array<string, mixed>>
	 */
	public static function npm_methods(): array {
		return self::call( 'get_npm_methods' );
	}

	/**
	 * MCP client methods.
	 *
	 * @since 0.11.0
	 * @return array<int, array<string, mixed>>
	 */
	public static function clients(): array {
		return self::call( 'get_clients' );
	}

	/**
	 * AI connector methods.
	 *
	 * @since 0.11.0
	 * @return array<int, array<string, mixed>>
	 */
	public static function ai_connectors(): array {
		return self::call( 'get_ai_connectors' );
	}

	/**
	 * Every DTO in a category, by transport key. Returns an empty array for a
	 * companion-plugin category the host registry knows nothing about — that
	 * transport's own `get_dtos()` is the place to supply those.
	 *
	 * @since 0.11.0
	 *
	 * @param string $category Transport key.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_category( string $category ): array {
		switch ( $category ) {
			case 'npm':
				return self::npm_methods();
			case 'client':
				return self::clients();
			case 'ai_connector':
				return self::ai_connectors();
			default:
				return array();
		}
	}

	/**
	 * One DTO by category and slug, or null when it does not exist.
	 *
	 * @since 0.11.0
	 *
	 * @param string $category Transport key.
	 * @param string $slug     DTO slug.
	 * @return array<string, mixed>|null
	 */
	public static function find( string $category, string $slug ): ?array {
		$registry = self::registry();
		if ( null === $registry || ! method_exists( $registry, 'find' ) ) {
			return null;
		}

		$found = $registry::instance()->find( $category, $slug );
		return is_array( $found ) ? $found : null;
	}

	/**
	 * Resolve a server slug to its primary key, or 0 when unknown.
	 *
	 * @since 0.11.0
	 *
	 * @param string $server_slug The server's slug.
	 */
	public static function server_id_for_slug( string $server_slug ): int {
		$query = ltrim( self::HOST_SERVER_QUERY, '\\' );
		if ( '' === $server_slug || ! class_exists( $query ) || ! method_exists( $query, 'instance' ) ) {
			return 0;
		}

		$rows = $query::instance()->query(
			array(
				'server_slug' => $server_slug,
				'number'      => 1,
			)
		);

		if ( empty( $rows ) || ! isset( $rows[0]->id ) ) {
			return 0;
		}

		return (int) $rows[0]->id;
	}

	/**
	 * Every enabled server on the site, normalized to plain arrays.
	 *
	 * Enumeration only — this applies NO access-control and NO embed gate. It
	 * is the raw input to those gates, which is why it is deliberately not
	 * named `accessible_servers()`: the caller composes
	 * {@see self::user_has_server_access()} and
	 * {@see \Zoctech_Pro\Includes\McpEmbeds\Transports\Abstract_Embed_Transport::is_enabled_for_server()}
	 * on top of it. Returning pre-gated rows from here would put the gate
	 * cascade in two places at once.
	 *
	 * BerlinDB row objects are flattened to arrays so the host's row shape
	 * stops at this class, like every other host detail here.
	 *
	 * @since 0.11.0
	 *
	 * @return array<int, array{id: int, server_slug: string, server_name: string, description: string}>
	 */
	public static function enabled_servers(): array {
		$query = ltrim( self::HOST_SERVER_QUERY, '\\' );
		if ( ! class_exists( $query ) || ! method_exists( $query, 'instance' ) ) {
			return array();
		}

		$rows = $query::instance()->query(
			array(
				'is_enabled' => 1,
				// BerlinDB's "no limit" is 0, not -1: parse_limits() runs
				// absint( $number ), so -1 becomes LIMIT 1 and only a single
				// server — whichever the default ordering puts first — comes
				// back no matter how many exist. Carried over from the host's
				// own fix; do not "tidy" it to -1.
				'number'     => 0,
			)
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$servers = array();
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) ) {
				continue;
			}

			$id = isset( $row->id ) ? (int) $row->id : 0;
			if ( $id <= 0 ) {
				continue; // Defensive — the host query should never yield id <= 0.
			}

			$servers[] = array(
				'id'          => $id,
				'server_slug' => isset( $row->server_slug ) ? (string) $row->server_slug : '',
				'server_name' => isset( $row->server_name ) ? (string) $row->server_name : '',
				'description' => isset( $row->description ) ? (string) $row->description : '',
			);
		}

		return $servers;
	}

	/**
	 * Whether a user may reach a server, per mcp-manager's Access Control.
	 *
	 * Fails OPEN when the host wrapper is absent, matching how the host's own
	 * renderers treat a missing wrapper — the embed is useless without the
	 * host anyway, so the surrounding gates have already returned by then.
	 *
	 * Note this calls `instance()->user_has_server_access()`. The host's embed
	 * renderer probed the *global* class name `\Zoctech_MCP_Access_Control`
	 * and called the method statically; no such global alias exists, so that
	 * check was always false and the gate never ran. This is the corrected
	 * form, matching the host's `AbstractUserServersRenderer`.
	 *
	 * @since 0.11.0
	 *
	 * CALLERS MUST NOT PASS 0. The host returns true for user id 0 — "no
	 * context, defer to downstream gates" — which is correct for the MCP
	 * connection path and wrong for anything without a downstream gate. Resolve
	 * the visitor first and refuse when they are not signed in.
	 *
	 * @param int $user_id   Signed-in user to test. Never 0; see above.
	 * @param int $server_id Server primary key.
	 */
	public static function user_has_server_access( int $user_id, int $server_id ): bool {
		$access_control = ltrim( self::HOST_ACCESS_CONTROL, '\\' );

		if ( ! class_exists( $access_control ) || ! method_exists( $access_control, 'instance' ) ) {
			return true;
		}

		$instance = $access_control::instance();
		if ( ! is_object( $instance ) || ! method_exists( $instance, 'user_has_server_access' ) ) {
			return true;
		}

		return (bool) $instance->user_has_server_access( $user_id, $server_id );
	}

	/**
	 * Call a no-argument getter on the host registry, or return empty.
	 *
	 * @since 0.11.0
	 *
	 * @param string $method Registry method name.
	 * @return array<int, array<string, mixed>>
	 */
	private static function call( string $method ): array {
		$registry = self::registry();
		if ( null === $registry || ! method_exists( $registry, $method ) ) {
			return array();
		}

		$result = $registry::instance()->{$method}();
		return is_array( $result ) ? $result : array();
	}

	/**
	 * The host registry class name when usable, else null.
	 *
	 * @since 0.11.0
	 * @return class-string|null
	 */
	private static function registry(): ?string {
		$registry = ltrim( self::HOST_REGISTRY, '\\' );

		if ( ! class_exists( $registry ) || ! method_exists( $registry, 'instance' ) ) {
			return null;
		}

		return $registry;
	}
}
