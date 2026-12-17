<?php
/**
 * BerlinDB Query for the fleet roster.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetSites
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetSites;

defined( 'ABSPATH' ) || exit;

/**
 * Queries `{prefix}devxpert_pro_fleet_sites`.
 *
 * Inherits `query()`, `get_item()`, `get_item_by()`, `add_item()`,
 * `update_item()` and `delete_item()` from BerlinDB. The one bespoke method
 * is {@see self::touch()}, and the reason it exists is the whole reason this
 * table exists — see its docblock.
 */
class Query extends \BerlinDB\Database\Kern\Query {

	/**
	 * Table name, without the wpdb prefix.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_name = 'devxpert_pro_fleet_sites';

	/**
	 * Table alias.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_alias = 'apfs';

	/**
	 * Schema class for this query.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_schema = Schema::class;

	/**
	 * Singular item name.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_name = 'fleet_site';

	/**
	 * Plural item name.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_name_plural = 'fleet_sites';

	/**
	 * Row class for results.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_shape = Row::class;

	/**
	 * Object-cache group.
	 *
	 * Named explicitly because BerlinDB defaults it to an empty string, which
	 * would leave the per-column group for `site_key` called `-by-site_key`
	 * and collide with any other table that did the same.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $cache_group = 'devxpert_pro_fleet_sites';

	/**
	 * Stamp the outcome of the most recent call to one site.
	 *
	 * ## Why one row per site is the fix
	 *
	 * This is the write that fires on every forwarded call, and the roadmap's
	 * parallel fan-out stage will have many in flight at once. The old
	 * single-option roster did a read-modify-write of the WHOLE roster here,
	 * so a hundred concurrent calls meant site 47's status silently
	 * overwriting site 12's — the rows were not independent, so there was no
	 * correct interleaving available.
	 *
	 * `update_item()` is also a read-modify-write, and that is fine: it reads
	 * from the database rather than cache and updates `WHERE` the primary key,
	 * so the modified set is this site's row alone. Two concurrent calls to
	 * the SAME site still resolve last-writer-wins, which is the right
	 * semantics for "the most recent outcome". What has gone is the ability of
	 * one site's write to touch another's — and that, not the write pattern,
	 * was the bug.
	 *
	 * Routed through `update_item()` rather than a hand-rolled `UPDATE`
	 * specifically for the cache invalidation: BerlinDB keeps every cache
	 * method private, so a subclass that writes directly cannot clear what it
	 * invalidated, and the admin screen would keep serving a status one call
	 * out of date.
	 *
	 * @since 0.11.0
	 *
	 * @param string $site_key Hub-side site key.
	 * @param string $status   One of ok|auth_failed|unreachable|blocked|error.
	 * @return bool Whether a row was updated.
	 */
	public function touch( string $site_key, string $status ): bool {
		$row = $this->get_item_by( 'site_key', $site_key );

		if ( ! $row instanceof Row || 0 === $row->id ) {
			return false;
		}

		return (bool) $this->update_item(
			$row->id,
			array(
				'last_status'  => $status,
				'last_call_at' => current_time( 'mysql' ),
			)
		);
	}
}
