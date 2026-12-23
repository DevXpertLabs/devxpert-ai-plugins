<?php
/**
 * Data-only base for the user-accessible MCP servers primitive.
 *
 * @package      Devxpert_Pro
 * @subpackage   Includes\McpEmbeds\UserServers
 * @since        0.11.0
 * @experimental May change without notice before 1.0.0.
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\McpEmbeds\UserServers;

use Devxpert_Pro\Includes\McpEmbeds\Dto_Source;
use Devxpert_Pro\Includes\McpEmbeds\Transports\Abstract_Embed_Transport;

defined( 'ABSPATH' ) || exit;

/**
 * Data-only base for the user-accessible MCP servers primitive.
 *
 * Answers one question: which MCP servers can this user actually reach, and
 * which connection methods are published on each? It enumerates every server
 * the user passes mcp-manager's access-control gate for, whose Embeds master
 * toggle is ON, and which has at least one enabled DTO across any registered
 * transport — and returns that as a structured array. Companion plugins
 * (BuddyBoss add-on, WooCommerce My Account, WPUM, MemberPress) subclass this
 * to build their own contexts without re-implementing the gate cascade.
 *
 * ## Composition contract
 *
 * Every gate here is delegated, never re-implemented:
 *
 *  - `Dto_Source::enabled_servers()` — server enumeration through the host's
 *    canonical query.
 *  - `Dto_Source::user_has_server_access()` — the per-server access gate.
 *    Fails OPEN when the host's access-control wrapper is absent, which is the
 *    host's own documented behaviour; inherited here rather than second-guessed.
 *  - `Abstract_Embed_Transport::get_all_registered_transports()` — canonical
 *    transport enumeration, so a transport contributed through
 *    `devxpert_mcp_embed_transports` is surfaced here automatically.
 *  - `Abstract_Embed_Transport::is_enabled_for_server()` — the two-check gate
 *    (master `_embeds_enabled` toggle + per-DTO membership in the
 *    `_embeds_clients` JSON) with its per-request memoization.
 *
 * This class MUST NOT re-fire any of those filters, and MUST NOT read
 * `_embeds_enabled` or `_embeds_clients` directly. Reading the meta keys here
 * would bypass the memoization and fork the enumeration path in two — the
 * exact drift this rule exists to prevent. Inherited from mcp-manager's D40,
 * which travelled with this code.
 *
 * ## Caller-authority responsibility (SEC-001)
 *
 * When a consumer calls `get_accessible_servers( $target_user_id )` with an id
 * other than `get_current_user_id()`, the consumer MUST independently verify
 * that the **current viewer** is allowed to see the target user's information.
 * This class does not gate the caller — it evaluates the access-control gate
 * FOR the target user, not against the calling user's authority.
 *
 * The allowed set per user is meta-information about access-control policy.
 * Leaking it to an unauthorized viewer lets an attacker map out the rules
 * without admin capabilities.
 *
 * Typical caller-side guards:
 *
 *  - Admin views showing another user's list for support or audit:
 *    `current_user_can( 'edit_user', $target_user_id )`.
 *  - BuddyPress profile tabs: `bp_is_my_profile()`, or a group-membership
 *    check for moderator-visible summaries.
 *  - WooCommerce "My Account" endpoints: already gated to the account owner by
 *    WC core.
 *
 * A consumer that lets any logged-in visitor pass an arbitrary
 * `$target_user_id` has built a cross-user policy-enumeration surface. That is
 * a consumer defect rather than one here — documented so implementers are
 * forewarned.
 *
 * Deliberately `abstract`, not `final`: this IS the extension surface, and
 * `final abstract` is a contradiction. The `final class` guidance for public
 * `@experimental` classes targets consumed renderers, not extension bases —
 * same precedent the host used for its own abstract renderer base.
 */
abstract class Abstract_User_Servers_Renderer {

	/**
	 * Filter fired on the assembled list before it is returned.
	 *
	 * Frozen public string — companion plugins hook it by name, and it is
	 * byte-identical to the one mcp-manager fired before this code moved here,
	 * so an existing listener keeps working. Do not rename it.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const SERVERS_FILTER = 'devxpert_mcp_user_accessible_servers';

	/**
	 * Enumerate every MCP server the given user can reach whose Embeds master
	 * toggle is ON and which has at least one enabled DTO across any
	 * registered transport.
	 *
	 * @since 0.11.0
	 *
	 * @param int|null $user_id Target user's WP user id. NULL defaults to
	 *                          `get_current_user_id()`; 0 or negative returns
	 *                          an empty array.
	 * @return array<int, array<string, mixed>> Accessible-server projections,
	 *         sorted by `server_name` (case-insensitive natural order). Each
	 *         entry carries `server_id` (int), `server_slug` (string),
	 *         `server_name` (string), `description` (string) and `transports`
	 *         (array). Each transport carries `key` (string), `label`
	 *         (string), `priority` (int) and `dtos` (array). Each DTO carries
	 *         `slug`, `name`, `icon`, `description` (all string) and `meta`
	 *         (array).
	 */
	public function get_accessible_servers( ?int $user_id = null ): array {
		if ( null === $user_id ) {
			$user_id = get_current_user_id();
		}

		// Anonymous short-circuit. Also the reason this never reaches
		// `Dto_Source::user_has_server_access()` with 0, which the host reads
		// as "no context, defer to downstream gates" — there is no downstream
		// gate here.
		if ( $user_id <= 0 ) {
			return array();
		}

		$servers = Dto_Source::enabled_servers();
		if ( empty( $servers ) ) {
			return array();
		}

		// Enumerated once per call rather than per server row: the filter loop
		// behind this is not free, and the set cannot change mid-call.
		$transports = Abstract_Embed_Transport::get_all_registered_transports();
		if ( empty( $transports ) ) {
			return array();
		}

		$data = array();

		foreach ( $servers as $server ) {
			$server_id = (int) $server['id'];

			if ( ! Dto_Source::user_has_server_access( $user_id, $server_id ) ) {
				continue;
			}

			$server_transports = $this->collect_transports( $server_id, $transports );
			if ( empty( $server_transports ) ) {
				continue; // Nothing published on this server → drop it entirely.
			}

			$data[] = array(
				'server_id'   => $server_id,
				'server_slug' => $server['server_slug'],
				'server_name' => $server['server_name'],
				'description' => $server['description'],
				'transports'  => $server_transports,
			);
		}

		usort(
			$data,
			static function ( array $a, array $b ): int {
				return strnatcasecmp( (string) $a['server_name'], (string) $b['server_name'] );
			}
		);

		/**
		 * Filter the assembled list of accessible servers before it returns.
		 *
		 * Listeners may remove, reorder or reshape entries. The concrete
		 * renderer coerces a non-array return to `[]` at its own HTML
		 * boundary; this base returns whatever the filter yields.
		 *
		 * ### Not a gate-bypass surface (SEC-004)
		 *
		 * This fires AFTER the access-control and per-DTO gates. A listener
		 * that APPENDS entries effectively grants unmediated access, because
		 * nothing re-verifies what a filter added. A listener that adds
		 * entries MUST replay the cascade itself — call
		 * `Dto_Source::user_has_server_access()` and
		 * `Abstract_Embed_Transport::is_enabled_for_server()` for each — or
		 * confine itself to removing and reshaping what the cascade already
		 * allowed, which is the intended use.
		 *
		 * @since 0.11.0
		 *
		 * @param array<int, array<string, mixed>> $data    Assembled list.
		 * @param int                              $user_id User the
		 *        enumeration was evaluated for.
		 */
		$data = apply_filters( self::SERVERS_FILTER, $data, $user_id );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Per-transport, per-DTO gate application for one server.
	 *
	 * Split out of `get_accessible_servers()` so the gate cascade reads as one
	 * thing rather than four nested loops.
	 *
	 * @since 0.11.0
	 *
	 * @param int                                  $server_id  Server primary key.
	 * @param array<int, Abstract_Embed_Transport> $transports Registered transports, priority order.
	 * @return array<int, array<string, mixed>> Transport projections carrying at
	 *         least one enabled DTO. Empty when the server publishes nothing.
	 */
	private function collect_transports( int $server_id, array $transports ): array {
		$collected = array();

		foreach ( $transports as $transport ) {
			$transport_key = $transport->get_transport_key();
			$enabled_dtos  = array();

			foreach ( $transport->get_dtos() as $dto ) {
				if ( ! is_array( $dto ) ) {
					continue;
				}

				$dto_slug = $dto['slug'] ?? null;
				if ( ! is_string( $dto_slug ) || '' === $dto_slug ) {
					continue;
				}

				// Subsumes the master-toggle check as its own first gate, and
				// is memoized per request — so there is no separate
				// server-level short-circuit to add here.
				if ( ! Abstract_Embed_Transport::is_enabled_for_server( $server_id, $transport_key, $dto_slug ) ) {
					continue;
				}

				$enabled_dtos[] = array(
					'slug'        => $dto_slug,
					'name'        => isset( $dto['name'] ) && is_string( $dto['name'] ) ? $dto['name'] : '',
					'icon'        => isset( $dto['icon'] ) && is_string( $dto['icon'] ) ? $dto['icon'] : '',
					'description' => isset( $dto['description'] ) && is_string( $dto['description'] ) ? $dto['description'] : '',
					'meta'        => isset( $dto['meta'] ) && is_array( $dto['meta'] ) ? $dto['meta'] : array(),
				);
			}

			if ( empty( $enabled_dtos ) ) {
				continue;
			}

			$collected[] = array(
				'key'      => $transport_key,
				'label'    => $transport->get_checkbox_label(),
				'priority' => (int) $transport->get_priority(),
				'dtos'     => $enabled_dtos,
			);
		}

		return $collected;
	}
}
