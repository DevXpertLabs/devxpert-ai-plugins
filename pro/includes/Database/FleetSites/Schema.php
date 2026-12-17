<?php
/**
 * BerlinDB Schema for the fleet roster.
 *
 * Ten columns. The comparison worth recording: MainWP's equivalent sites
 * table carries 53, because it also owns backups, client assignment, groups,
 * uptime monitoring and cost tracking. This table owns one thing — how to
 * reach a managed site and whether the last attempt worked — and everything
 * else about that site is asked of the site itself at call time.
 *
 * ## Why this is a table and not the option it replaced
 *
 * Measured, not assumed: one site's roster entry is ~2.7 KB, dominated by the
 * RSA-2048 private key PEM inside its sealed envelope. A hundred sites is
 * ~265 KB in a single `wp_options` row.
 *
 * Size alone would have been survivable — `longtext` holds 4 GB. The race was
 * not. `Roster::record_status()` fires on every call and previously did a
 * read-modify-write of the WHOLE option; the roadmap's parallel fan-out stage
 * would have had a hundred concurrent requests rewriting one row, so site 47's
 * status would silently overwrite site 12's. There is no option-level locking
 * to fix that with. One row per site makes the write touch only its own row,
 * which is the actual repair.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetSites
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetSites;

defined( 'ABSPATH' ) || exit;

/**
 * Column and index definitions for `{prefix}devxpert_pro_fleet_sites`.
 */
class Schema extends \BerlinDB\Database\Kern\Schema {

	/**
	 * Column definitions.
	 *
	 * @var array
	 */
	public $columns = array(
		array(
			'name'     => 'id',
			'type'     => 'bigint',
			'length'   => '20',
			'unsigned' => true,
			'extra'    => 'auto_increment',
			'sortable' => true,
		),
		// This hub's own handle for the row, and the value the AI passes back
		// as `site`. Separate from `host_key` on purpose: the child owns that
		// one, this site owns this one, and conflating them would let a child
		// rename rows in this hub's admin screen.
		// `cache_key` is what lets `get_item_by( 'site_key', ... )` use a cache
		// group instead of querying every time, and BerlinDB only infers it
		// for primary and UUID columns. Every forwarded call looks a site up
		// by this column, so declaring it is the difference between a cached
		// read and a query per call. 191 is the utf8mb4-safe length for an
		// indexed varchar.
		array(
			'name'      => 'site_key',
			'type'      => 'varchar',
			'length'    => '191',
			'default'   => '',
			'cache_key' => true,
			'sortable'  => true,
		),
		array(
			'name'     => 'label',
			'type'     => 'varchar',
			'length'   => '191',
			'default'  => '',
			'sortable' => true,
		),
		array(
			'name'    => 'url',
			'type'    => 'varchar',
			'length'  => '255',
			'default' => '',
		),
		// Where calls actually go. Stored rather than derived from `url`
		// because the child reports it at registration and is free to serve
		// the fleet route from somewhere this hub should not have to guess.
		array(
			'name'    => 'endpoint',
			'type'    => 'varchar',
			'length'  => '255',
			'default' => '',
		),
		// What the CHILD assigned at registration and expects back on every
		// call.
		array(
			'name'    => 'host_key',
			'type'    => 'varchar',
			'length'  => '191',
			'default' => '',
		),
		// A JSON-encoded Secret_Envelope wrapping the RSA private key. The one
		// genuinely large column, and the reason the old option grew at 2.7 KB
		// per site. `longtext` rather than `text` so a future larger key type
		// cannot silently truncate a credential into something unusable.
		array(
			'name'       => 'privkey',
			'type'       => 'longtext',
			'allow_null' => true,
		),
		// ok | auth_failed | unreachable | blocked | error, or '' before the
		// first call.
		array(
			'name'     => 'last_status',
			'type'     => 'varchar',
			'length'   => '32',
			'default'  => '',
			'sortable' => true,
		),
		// NULL means never called, which is why these allow null instead of
		// defaulting to the zero date: `0000-00-00` is rejected outright under
		// a strict sql_mode, and a real-looking 1970 timestamp in the admin
		// table would read as "called, a very long time ago".
		array(
			'name'       => 'last_call_at',
			'type'       => 'datetime',
			'allow_null' => true,
			'default'    => null,
			'date_query' => true,
			'sortable'   => true,
		),
		// Default left to the application layer, matching MCPServer's note:
		// BerlinDB quotes CURRENT_TIMESTAMP, which is invalid DDL.
		array(
			'name'       => 'added_at',
			'type'       => 'datetime',
			'created'    => true,
			'date_query' => true,
			'sortable'   => true,
		),
	);

	/**
	 * Index definitions.
	 *
	 * @var array
	 */
	public $indexes = array(
		array(
			'name'    => 'primary',
			'type'    => 'primary',
			'columns' => array( 'id' ),
		),
		// UNIQUE is the structural guarantee the option could never make: one
		// row per managed site. Re-pairing updates in place, and two rows for
		// one site — which would leave the operator unsure which Remove button
		// detaches it — becomes impossible rather than merely avoided in code.
		array(
			'name'    => 'site_key',
			'type'    => 'unique',
			'columns' => array( 'site_key' ),
		),
		// Serves the admin list's ordering and "which sites are failing".
		array(
			'name'    => 'status_called',
			'type'    => 'key',
			'columns' => array( 'last_status', 'last_call_at' ),
		),
	);
}
