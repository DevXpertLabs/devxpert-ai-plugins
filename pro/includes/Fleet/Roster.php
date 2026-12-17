<?php
/**
 * The sites this hub manages.
 *
 * ## Why a table, after starting as one option
 *
 * This began as a single non-autoloaded option holding every site, and the
 * reasoning for that was sound right up to the point it was measured. One
 * site's entry is ~2.7 KB — the RSA-2048 private key PEM inside its sealed
 * envelope dominates — so a hundred-site fleet is ~265 KB in one row.
 *
 * The size was survivable. The concurrency was not: `record_status()` fires
 * on every forwarded call and had to read, modify and rewrite the entire
 * roster to do it. Under the parallel fan-out this feature exists to enable,
 * a hundred simultaneous calls would each rewrite that one row and site 47's
 * status would silently overwrite site 12's. Options have no row-level
 * locking to fix that with; separate rows do, structurally.
 *
 * See {@see \Devxpert_Pro\Includes\Database\FleetSites\Schema} for the columns
 * and {@see \Devxpert_Pro\Includes\Database\FleetSites\Query::touch()} for what
 * replaced the read-modify-write.
 *
 * ## Shape returned to callers
 *
 * Unchanged by the move, deliberately: key, label, url, endpoint, host_key,
 * privkey (a {@see Secret_Envelope}), added_at, last_call_at, last_status.
 * `Row::to_array()` does the translating — the column is `site_key` because
 * `key` is reserved in MySQL, and the datetimes come back as Unix integers
 * because that is what the admin screen reads.
 *
 * `host_key` is what the CHILD assigned at registration and expects back on
 * every call; `key` is this hub's own handle for the row. They are separate on
 * purpose — the child owns one, this site owns the other, and conflating them
 * would mean a child could rename rows in this hub's admin screen.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use Devxpert_Pro\Includes\Database\FleetSites\Query;
use Devxpert_Pro\Includes\Database\FleetSites\Row;
use Devxpert_Pro\Includes\Database\FleetSites\Table;

defined( 'ABSPATH' ) || exit;

final class Roster {

	/**
	 * The option this table replaced.
	 *
	 * Pre-release housekeeping. Fleet has never shipped — no tagged release
	 * contains it — so the only installs holding this option are development
	 * sites that ran the feature branch. It is read once by
	 * {@see self::maybe_migrate()} and then deleted, and both may be removed
	 * outright once 0.11.0 is out.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const LEGACY_OPTION = 'devxpert_pro_fleet_roster';

	/**
	 * Flag recording that the legacy option was drained.
	 *
	 * Separate from "the option is absent" because an empty roster and a
	 * migrated roster are indistinguishable otherwise, and re-running the
	 * migration against a populated table would be the one way to lose data.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const MIGRATED_FLAG = 'devxpert_pro_fleet_roster_migrated';

	/**
	 * Every managed site.
	 *
	 * `number => 0` is BerlinDB's "no limit". The default is 100, which a
	 * hundred-site fleet — the size this feature is built for — would have
	 * hit exactly, truncating the last site silently.
	 *
	 * @since 0.11.0
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$query = new Query(
			array(
				'number'  => 0,
				'orderby' => 'label',
				'order'   => 'ASC',
			)
		);

		$sites = array();

		foreach ( (array) $query->items as $row ) {
			if ( $row instanceof Row ) {
				$sites[] = $row->to_array();
			}
		}

		return $sites;
	}

	/**
	 * One site by this hub's own key, or null.
	 *
	 * A single indexed lookup rather than a scan of `all()`, which is what
	 * the unique index on `site_key` is for.
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Hub-side site key.
	 * @return array<string, mixed>|null
	 */
	public static function find( string $key ): ?array {
		$row = ( new Query() )->get_item_by( 'site_key', $key );

		return $row instanceof Row && 0 !== $row->id ? $row->to_array() : null;
	}

	/**
	 * Add a site, replacing any row already under the same key.
	 *
	 * Re-pairing replaces rather than appends: a second row for one site
	 * would leave the operator unsure which Remove button detaches it, and
	 * the stale row's key would keep being offered to the AI. The unique
	 * index on `site_key` now enforces that rather than trusting this method
	 * to — an INSERT of a duplicate fails at the database instead of
	 * producing the ambiguous pair.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $site Site record.
	 */
	public static function add( array $site ): bool {
		$normalized = self::normalize( $site );
		if ( null === $normalized ) {
			return false;
		}

		$query    = new Query();
		$existing = $query->get_item_by( 'site_key', $normalized['site_key'] );

		if ( $existing instanceof Row && 0 !== $existing->id ) {
			// `added_at` is left out on purpose: re-pairing a site does not
			// make it newly managed, and resetting the date would erase how
			// long the relationship has stood.
			unset( $normalized['added_at'] );

			return (bool) $query->update_item( $existing->id, $normalized );
		}

		return (bool) $query->add_item( $normalized );
	}

	/**
	 * Forget a site.
	 *
	 * Local only. The managed site keeps its copy of the public key until its
	 * owner removes the host there, so this stops the hub calling rather than
	 * severing from both ends. Saying otherwise on screen would be a lie —
	 * only the child can truly revoke.
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Hub-side site key.
	 */
	public static function remove( string $key ): bool {
		$query = new Query();
		$row   = $query->get_item_by( 'site_key', $key );

		if ( ! $row instanceof Row || 0 === $row->id ) {
			return false;
		}

		return (bool) $query->delete_item( $row->id );
	}

	/**
	 * Record the outcome of the most recent call to a site.
	 *
	 * What the admin screen's status column reads. Written on every call
	 * rather than rate-limited like the child's equivalent: there are far
	 * fewer of these, and a stale "OK" against a site that has been failing
	 * for an hour is worse than an extra write.
	 *
	 * @since 0.11.0
	 *
	 * @param string $key    Hub-side site key.
	 * @param string $status One of ok|auth_failed|unreachable|blocked|error.
	 */
	public static function record_status( string $key, string $status ): void {
		( new Query() )->touch( $key, $status );
	}

	/**
	 * Move a pre-release roster out of its option and into the table.
	 *
	 * Runs from `Activator::activate()` and from the `admin_init` schema
	 * reconcile, because WordPress skips activation hooks on a plugin update
	 * and only one of those two paths fires on any given install.
	 *
	 * Ordering matters on both counts. The table is ensured first, since the
	 * inserts have nowhere to go otherwise. The flag is set and the option
	 * deleted only after every row has been written, so a fatal part-way
	 * through leaves the option intact and the migration retries rather than
	 * dropping the remainder on the floor. A row that fails `normalize()`
	 * could never have produced a working call, so it is dropped with the
	 * option rather than blocking the flag.
	 *
	 * @since 0.11.0
	 * @return int How many sites were migrated.
	 */
	public static function maybe_migrate(): int {
		if ( get_option( self::MIGRATED_FLAG ) ) {
			return 0;
		}

		$stored = get_option( self::LEGACY_OPTION, null );

		if ( ! is_array( $stored ) ) {
			// Nothing to move — a fresh install, or already drained. Flag it
			// so this stops costing an option read on every admin request.
			update_option( self::MIGRATED_FLAG, 1, false );

			return 0;
		}

		Table::instance()->maybe_upgrade();

		$migrated = 0;

		foreach ( $stored as $entry ) {
			if ( is_array( $entry ) && self::add( $entry ) ) {
				++$migrated;
			}
		}

		update_option( self::MIGRATED_FLAG, 1, false );
		delete_option( self::LEGACY_OPTION );

		return $migrated;
	}

	/**
	 * Coerce an incoming record into column shape, or reject it.
	 *
	 * `key`, `url`, `endpoint` and `host_key` cannot be defaulted — without
	 * any one of them the row could never produce a working call, and a row
	 * that looks connected but cannot be used is worse than an absent one.
	 *
	 * Returns column names, not the caller-facing shape: `key` becomes
	 * `site_key`, the envelope is JSON-encoded, and the timestamps become
	 * site-local MySQL datetimes. `Row::to_array()` is the inverse.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $entry Candidate record.
	 * @return array<string, mixed>|null
	 */
	private static function normalize( $entry ): ?array {
		if ( ! is_array( $entry ) ) {
			return null;
		}

		$key      = isset( $entry['key'] ) && is_string( $entry['key'] ) ? sanitize_key( $entry['key'] ) : '';
		$url      = isset( $entry['url'] ) && is_string( $entry['url'] ) ? esc_url_raw( $entry['url'] ) : '';
		$endpoint = isset( $entry['endpoint'] ) && is_string( $entry['endpoint'] ) ? esc_url_raw( $entry['endpoint'] ) : '';
		$host_key = isset( $entry['host_key'] ) && is_string( $entry['host_key'] ) ? $entry['host_key'] : '';

		if ( '' === $key || '' === $url || '' === $endpoint || '' === $host_key ) {
			return null;
		}

		$label = isset( $entry['label'] ) && is_string( $entry['label'] ) ? $entry['label'] : '';
		if ( '' === $label ) {
			$label = (string) wp_parse_url( $url, PHP_URL_HOST );
		}

		$envelope = isset( $entry['privkey'] ) && is_array( $entry['privkey'] ) ? $entry['privkey'] : array();

		return array(
			'site_key'     => $key,
			'label'        => $label,
			'url'          => $url,
			'endpoint'     => $endpoint,
			'host_key'     => $host_key,
			'privkey'      => '' === $envelope || array() === $envelope ? null : (string) wp_json_encode( $envelope ),
			'added_at'     => self::to_mysql( isset( $entry['added_at'] ) ? absint( $entry['added_at'] ) : 0, true ),
			'last_call_at' => self::to_mysql( isset( $entry['last_call_at'] ) ? absint( $entry['last_call_at'] ) : 0, false ),
			'last_status'  => isset( $entry['last_status'] ) && is_string( $entry['last_status'] ) ? $entry['last_status'] : '',
		);
	}

	/**
	 * Render a Unix timestamp as a site-local MySQL datetime.
	 *
	 * Site-local rather than UTC to match every other datetime column in
	 * these two plugins, which are all written from `current_time( 'mysql' )`.
	 * `Row::to_timestamp()` reads them back with `get_gmt_from_date()`, which
	 * is the function that pairs with that choice.
	 *
	 * @since 0.11.0
	 *
	 * @param int  $timestamp Unix timestamp; 0 for absent.
	 * @param bool $now_if_absent Whether an absent value means "now" (true,
	 *                            for `added_at`) or "never" (false, which
	 *                            stores NULL).
	 * @return string|null
	 */
	private static function to_mysql( int $timestamp, bool $now_if_absent ): ?string {
		if ( 0 === $timestamp ) {
			return $now_if_absent ? current_time( 'mysql' ) : null;
		}

		return get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $timestamp ) );
	}
}
