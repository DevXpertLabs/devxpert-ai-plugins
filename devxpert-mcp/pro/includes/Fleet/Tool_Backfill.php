<?php
/**
 * Put the Fleet tool on servers that existed before Fleet did.
 *
 * ## The gap this closes
 *
 * A client's tool list comes from a server's CURATED rows, not from its type.
 * The type is consulted twice only: when a server is created, and when an
 * operator presses "Reset to Type Defaults". Nothing re-reads it afterwards.
 *
 * So declaring the Fleet tool in the Devxpert type's defaults reaches new
 * servers and nothing else. An agency that set up MCP Manager months ago,
 * connected an assistant, and then bought Pro would get a working hub whose
 * Fleet tool is invisible — reconnecting the assistant re-reads the same
 * fourteen curated rows — and the only clue would be a Reset button they have
 * no reason to press. Measured on a real install: fourteen rows stamped the
 * day the server was made, and nothing since.
 *
 * ## Why this shape
 *
 * Copied deliberately from `ServerGuideBackfill` in the host, which solved
 * this exact problem when the server guide shipped. Its docblock records four
 * reasons not to do it as a BerlinDB migration, all of which apply here:
 * `tools_for()` filters out slugs whose ability is not registered yet and
 * registration is lazy; it runs third-party filter code inside a migration;
 * `replace_set()` deletes everything absent from its list and issues its own
 * COMMIT, which collapses the test rollback; and an uncaught throwable during
 * `maybe_upgrade()` is a white screen.
 *
 * An activation hook is wrong for a different reason: it does not fire on
 * UPDATE, only on activation, so every customer who already has Pro and
 * updates into this version would be missed — which is most of them.
 *
 * ## Once, and only once
 *
 * The done-flag means an operator who removes the Fleet tool on purpose keeps
 * it removed. A backfill that re-added it on every admin request would be
 * arguing with them. Writing into a curated set at all is a judgement call;
 * doing it once on upgrade is the same trade the host made for the guide.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.12.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

defined( 'ABSPATH' ) || exit;

final class Tool_Backfill {

	/**
	 * Set once the backfill has run.
	 *
	 * Deleting it re-runs the backfill, which is the documented way to put the
	 * row back on a server where it is wanted again.
	 *
	 * @since 0.12.0
	 * @var   string
	 */
	public const DONE_OPTION = 'devxpert_pro_fleet_tool_backfilled';

	/**
	 * The host class that writes a curated row and flushes the gate cache.
	 *
	 * Named rather than imported: this plugin must load on a site where the
	 * host is absent, and a `use` of a missing class is only safe because it
	 * is never resolved — which is a subtlety the next reader should not have
	 * to re-derive. Checked with `class_exists()` before any call.
	 *
	 * @since 0.12.0
	 * @var   string
	 */
	private const WRITER = '\\Devxpert_MCP\\Includes\\Database\\MCPServer\\CuratedToolWriter';

	/**
	 * Add the Fleet tool to every Devxpert server that lacks it, once.
	 *
	 * The done-flag is written LAST. A fatal midway therefore leaves it unset
	 * and the next admin request retries, rather than recording a run that
	 * only half happened.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public static function maybe_backfill(): void {
		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}

		// Nothing to write into, and nothing to remember: leaving the flag
		// unset means this retries once the host is actually there.
		if ( ! class_exists( self::WRITER ) || ! Fleet::host_is_present() ) {
			return;
		}

		foreach ( self::servers_missing_the_tool() as $server_id ) {
			// Additive, never `replace_set()`: this adds ONE row and leaves
			// every other curated pick alone. The writer also owns the
			// exposure-gate cache flush, which is easy to forget here.
			call_user_func(
				array( self::WRITER, 'add_missing' ),
				$server_id,
				array( Toolset_Fleet_Ability::SLUG )
			);
		}

		update_option( self::DONE_OPTION, 1, false );
	}

	/**
	 * IDs of Devxpert servers with no Fleet row.
	 *
	 * Scoped to the host's own type on purpose, and the exclusion matters more
	 * than the inclusion: `devxpert-fleet` is the server type a site being
	 * MANAGED runs, and this tool manages others. Putting it there would place
	 * a tool in a client's list that answers every call with "Fleet is
	 * switched off on this site".
	 *
	 * Read straight from the tables rather than through the host's query
	 * layer, matching `ServerGuideBackfill`: this is a one-shot upgrade path
	 * spanning two plugins' tables, and no cache layer covers both.
	 *
	 * @since 0.12.0
	 * @return int[]
	 */
	private static function servers_missing_the_tool(): array {
		global $wpdb;

		$servers = $wpdb->prefix . 'devxpert_mcp_servers';
		$tools   = $wpdb->prefix . 'devxpert_mcp_server_tools';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-shot upgrade path; no cache layer spans two plugins' tables.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT s.id FROM %i AS s
				 LEFT JOIN %i AS t ON t.server_id = s.id AND t.ability_slug = %s
				 WHERE s.server_type = %s AND t.id IS NULL',
				$servers,
				$tools,
				Toolset_Fleet_Ability::SLUG,
				Ability_Support::HOST_SERVER_TYPE
			)
		);

		return array_map( 'intval', (array) $ids );
	}
}
