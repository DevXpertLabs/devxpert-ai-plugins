<?php
/**
 * BerlinDB Table for fan-out jobs.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetJobs
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades `{prefix}devxpert_pro_fleet_jobs`.
 */
class Table extends \BerlinDB\Database\Kern\Table {

	/**
	 * Physical table name, without the wpdb prefix.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $name = 'devxpert_pro_fleet_jobs';

	/**
	 * Schema version driving maybe_upgrade().
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $version = '1.1.0';

	/**
	 * Per-version upgrade callbacks.
	 *
	 * @since 0.11.0
	 * @var   array<string, string>
	 */
	protected $upgrades = array(
		'1.1.0' => 'upgrade_to_1_1_0',
	);

	/**
	 * Option tracking the installed schema version.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $db_version_key = 'devxpert_pro_fleet_jobs_db_version';

	/**
	 * Schema class for this table.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $schema = Schema::class;

	/**
	 * Per-site prefix, matching the roster: a job targets sites one network
	 * site's administrator paired, and is no other network site's business.
	 *
	 * @since 0.11.0
	 * @var   bool
	 */
	protected $global = false;

	/**
	 * Singleton instance.
	 *
	 * @since 0.11.0
	 * @var   Table|null
	 */
	protected static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @since 0.11.0
	 * @return Table
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Create or upgrade, with the phantom-version guard.
	 *
	 * Same reasoning as the roster's: if the version option survives a table
	 * that was dropped by hand or lost in a partial restore, BerlinDB skips
	 * the install and every write fails silently against a table that is not
	 * there.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function maybe_upgrade(): void {
		if ( ! $this->exists() ) {
			delete_option( $this->db_version_key );
		} elseif ( '' === (string) get_option( $this->db_version_key, '' ) ) {
			// The mirror of the guard above, and the more dangerous one.
			//
			// BerlinDB's `get_pending_upgrades()` returns nothing when the
			// stored version is empty, and `upgrade()` then stamps the CURRENT
			// version and reports success — so a table that exists with an old
			// shape is marked up to date without a single upgrade running.
			// Every later insert fails against the missing column, and nothing
			// says why.
			//
			// Caught in the WordPress test harness, which reinstalls core
			// tables — wiping `wp_options`, and the version with it — while
			// leaving this plugin-owned table standing at its old shape. The
			// same hole opens in production whenever options are lost but
			// tables survive: a partial restore, or a migration that copies
			// tables and not options.
			//
			// Assume the earliest shipped version, so every upgrade is
			// pending. Replaying them is safe: each one checks for its own
			// column and index before touching anything.
			update_option( $this->db_version_key, '1.0.0', false );
		}

		parent::maybe_upgrade();
	}

	/**
	 * 1.1.0 — the idempotency key, so a retried `ask` cannot open a second job.
	 *
	 * An upgrade and not just a schema edit: the table shipped at 1.0.0, and
	 * `dbDelta` does not revisit a table that already exists. A site that
	 * installed 0.11.0 has the old shape.
	 *
	 * Both steps are guarded, so a half-applied upgrade — column added, index
	 * not — finishes on the next run rather than failing for ever on the
	 * duplicate column.
	 *
	 * @since 0.11.2
	 * @return bool
	 */
	protected function upgrade_to_1_1_0(): bool {
		global $wpdb;

		$table = $wpdb->prefix . $this->name;

		if ( ! $this->column_exists( 'idempotency_key' ) ) {
			// Placed after `status` to match Schema.php, so a human reading
			// `DESCRIBE` sees the declared order. Width and default are the
			// Schema's, not invented here.
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL over a plugin-owned table with hardcoded identifiers; prepare() does not support DDL identifiers.
			$added = $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `idempotency_key` varchar(64) NOT NULL DEFAULT '' AFTER `status`" );

			if ( false === $added ) {
				return false;
			}
		}

		if ( ! $this->index_exists( 'idem_owner_status' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- As above.
			$indexed = $wpdb->query( "ALTER TABLE `{$table}` ADD INDEX `idem_owner_status` (`idempotency_key`, `created_by`, `status`)" );

			if ( false === $indexed ) {
				return false;
			}
		}

		return true;
	}
}
