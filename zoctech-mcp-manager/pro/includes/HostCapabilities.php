<?php
/**
 * Capability probe for the zoctech-mcp-manager host plugin.
 *
 * Feature 020 (companion half of the host's Feature 084). The host collapsed
 * five per-server connection tabs into a single "Connect" tab whose level-2
 * navigation is driven by a `?method=` query parameter. This plugin supplies
 * two of those five — Connectors/Integrations and n8n — so it has to register
 * them one level down on the new host, and the old way on an older host.
 *
 * Everything here is a CAPABILITY PROBE, never a version-string comparison
 * (the F040 self-disable pattern). Version strings break the moment a release
 * is backported or a pre-release is installed; asking whether the API actually
 * exists cannot.
 *
 * ## Which pairings are supported
 *
 * - **New host + this release** — the intended pairing. Methods register on
 *   `zoctech_mcp_manager_connect_methods` and render inside Connect.
 * - **Old host + this release** — supported, and the reason this class exists:
 *   `has_connect_tab()` returns false, the plugin registers top-level tabs
 *   exactly as it did before, and the screen behaves as it does today.
 * - **New host + an older release of this plugin** — NOT supported. The host
 *   ships no compatibility layer, so that pairing renders two orphan top-level
 *   tabs. The two plugins are a matched pair; the operator updates both.
 *
 * @package    Zoctech_Pro
 * @subpackage Includes
 * @since      0.11.0
 */

namespace Zoctech_Pro\Includes;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * HostCapabilities — what the installed zoctech-mcp-manager can do.
 *
 * @package    Zoctech_Pro
 * @subpackage Includes
 * @since      0.11.0
 */
final class HostCapabilities {

	/**
	 * Fully-qualified name of the host's Connect container tab.
	 *
	 * Referenced as a string, never imported: this plugin must load and run
	 * cleanly when the host class does not exist at all.
	 *
	 * @since 0.9.10
	 * @var string
	 */
	private const HOST_CONNECT_TAB = '\\Zoctech_MCP_Manager\\Admin\\Partials\\ServerTabs\\ConnectTab';

	/**
	 * The host's level-2 method filter.
	 *
	 * @since 0.9.10
	 * @var string
	 */
	public const CONNECT_METHODS_FILTER = 'zoctech_mcp_manager_connect_methods';

	/**
	 * The host's level-1 tab filter, used on older hosts.
	 *
	 * @since 0.9.10
	 * @var string
	 */
	public const SERVER_TABS_FILTER = 'zoctech_mcp_manager_server_tabs';

	/**
	 * True when the installed host exposes the Connect tab's level-2 API.
	 *
	 * Probes for the class AND the specific static this plugin calls, so a
	 * partially-present host (class exists, builder does not) is treated as an
	 * old host rather than fataling at render time.
	 *
	 * @since 0.9.10
	 * @return bool
	 */
	public static function has_connect_tab(): bool {
		return class_exists( self::HOST_CONNECT_TAB )
			&& method_exists( self::HOST_CONNECT_TAB, 'method_url' );
	}

	/**
	 * Builds the URL for one of this plugin's connection methods.
	 *
	 * On a new host this delegates to `ConnectTab::method_url()`, which returns
	 * a RAW, unescaped URL by contract so callers can chain `add_query_arg()`
	 * onto it — this plugin chains `&panel=` for its own level-3 navigation.
	 * On an older host it builds the equivalent legacy `?tab=<method>` address.
	 *
	 * RETURNS RAW. Callers MUST `esc_url()` at their own output site. Do not
	 * "fix" a missing escape by adding one here: pre-escaping turns the
	 * separator into `&#038;` and breaks every level-3 panel link.
	 *
	 * @since 0.9.10
	 * @param array<string, mixed> $server Server row (uses `id`).
	 * @param string               $method Method slug — 'ai-connectors' or 'n8n'.
	 * @return string Raw URL; call esc_url() at the output boundary.
	 */
	public static function method_url( array $server, string $method ): string {
		$method    = sanitize_key( $method );
		$server_id = (int) ( $server['id'] ?? 0 );

		if ( self::has_connect_tab() ) {
			/** @var callable $builder */
			$builder = array( self::HOST_CONNECT_TAB, 'method_url' );
			return (string) call_user_func( $builder, $server, $method );
		}

		return add_query_arg(
			array(
				'page'   => 'zoctech_mcp_manager',
				'action' => 'edit',
				'server' => $server_id,
				'tab'    => $method,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * True when the CURRENT REQUEST is asking for one of this plugin's methods.
	 *
	 * Matches both address shapes, because asset-enqueue gates run against the
	 * address the browser actually requested and the host resolves its legacy
	 * addresses IN PLACE rather than redirecting:
	 *
	 *   new     ?tab=connect&method=<method>
	 *   legacy  ?tab=<method>
	 *
	 * This is only the method half of an enqueue predicate. Callers MUST keep
	 * their page, action and capability checks — widening the address match is
	 * not licence to narrow anything else.
	 *
	 * @since 0.9.10
	 * @param string $method Method slug — 'ai-connectors' or 'n8n'.
	 * @return bool
	 */
	public static function is_connect_method_request( string $method ): bool {
		$method = sanitize_key( $method );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing check; no state is mutated.
		$tab       = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
		$requested = isset( $_GET['method'] ) ? sanitize_key( wp_unslash( (string) $_GET['method'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'connect' === $tab ) {
			return $method === $requested;
		}

		return $method === $tab;
	}

	/**
	 * True when the request is the Connect tab showing its DEFAULT method —
	 * `?tab=connect` with no `method` named.
	 *
	 * Deliberately separate from `is_connect_method_request()`, which answers
	 * "did the address name this method?" and must keep answering false here:
	 * the address named nothing, so there is nothing to match.
	 *
	 * This exists because the host renders a default method for that address
	 * while naming none of them in the URL, which left the default view's
	 * assets unenqueued and the panel unstyled. The host's resolution order
	 * (ConnectTab::resolve_active_method) is: explicit `method`, then a legacy
	 * `tab`, then `clients` on local installs needing a TLS bypass, then the
	 * first visible method by priority — which is this plugin's `ai-connectors`
	 * at priority 10. So on a production host the default view IS ours, while
	 * on a local install it is usually `clients`, which is exactly why the gap
	 * did not show up in local testing.
	 *
	 * Reproducing that resolution here would mean duplicating host internals
	 * (capability filtering, the server row, the local-environment probe) in an
	 * asset gate, and drifting from them silently the moment the host changes.
	 * The accepted trade is narrower: on installs where the default resolves to
	 * some other method, one small stylesheet and script load unused. That is a
	 * bounded cost paid on one admin screen, against a visibly broken panel for
	 * every operator who lands on the Connect tab without a method in the URL.
	 *
	 * Callers MUST still apply their page, action and capability checks.
	 *
	 * @since 0.9.11
	 * @return bool
	 */
	public static function is_connect_tab_default_view(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing check; no state is mutated.
		$tab       = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
		$requested = isset( $_GET['method'] ) ? sanitize_key( wp_unslash( (string) $_GET['method'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return 'connect' === $tab && '' === $requested;
	}
}
