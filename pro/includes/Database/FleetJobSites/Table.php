<?php
/**
 * BerlinDB Table for one site's place in a fan-out job.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetJobSites
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetJobSites;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades `{prefix}devxpert_pro_fleet_job_sites`.
 */
class Table extends \BerlinDB\Database\Kern\Table {

	/**
	 * Physical table name, without the wpdb prefix.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $name = 'devxpert_pro_fleet_job_sites';

	/**
	 * Schema version driving maybe_upgrade().
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $version = '1.0.0';

	/**
	 * Per-version upgrade callbacks. None yet — 1.0.0 is the initial install.
	 *
	 * @since 0.11.0
	 * @var   array<string, string>
	 */
	protected $upgrades = array();

	/**
	 * Option tracking the installed schema version.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $db_version_key = 'devxpert_pro_fleet_job_sites_db_version';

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
		}

		parent::maybe_upgrade();
	}
}
