<?php
/**
 * BerlinDB Table for the fleet roster.
 *
 * ## This is Pro's first table
 *
 * Until now this plugin bundled BerlinDB and declared nothing with it —
 * `Activator::activate()` said so in as many words, because mcp-manager owns
 * every table the two plugins share. That stays true for everything except
 * this: the roster is hub-side state with no child-side meaning, so there is
 * no mcp-manager table it belongs in.
 *
 * The four `devxpert_pro_mcp_*` tables named in `uninstall.php` are NOT
 * precedent for this one. They are abandoned rows kept as a rollback path for
 * mcp-manager's data migration, and nothing creates them any more.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetSites
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetSites;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades `{prefix}devxpert_pro_fleet_sites`.
 */
class Table extends \BerlinDB\Database\Kern\Table {

	/**
	 * Physical table name, without the wpdb prefix.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $name = 'devxpert_pro_fleet_sites';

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
	protected $db_version_key = 'devxpert_pro_fleet_sites_db_version';

	/**
	 * Schema class for this table.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $schema = Schema::class;

	/**
	 * Per-site prefix, not the network base prefix.
	 *
	 * A fleet belongs to the site whose operator paired it. On multisite each
	 * site keeps its own roster, because the private keys in it authorise
	 * calls that one network site's administrator consented to and another's
	 * did not.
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
	 * If the version option survives but the physical table was dropped — a
	 * hand-edited database, a partial restore — BerlinDB's `needs_upgrade()`
	 * returns false and install is skipped, leaving every roster write failing
	 * against a table that is not there. Clearing the option first forces a
	 * fresh install on the next run.
	 *
	 * Silent, matching every other table in these two plugins.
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
