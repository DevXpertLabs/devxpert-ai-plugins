<?php
/**
 * One-shot data migration for the Zoctech → Devxpert rebrand.
 *
 * Every name this plugin persists used to carry the Zoctech brand: database
 * tables, options, user meta, server meta keys, cron hooks, server slugs and
 * route namespaces, ability names and categories, and block/shortcode names
 * saved in post content. The code now uses Devxpert names, so an upgraded
 * site would otherwise start empty and leave its real data behind.
 *
 * Design notes:
 *
 *   1. ALLOWLIST, NEVER A WILDCARD. Only names this plugin's own code used
 *      are moved. A site may also run a Zoctech theme or other Zoctech
 *      plugins whose options share the `zoctech_` prefix; a `LIKE` sweep
 *      would steal them. The lists below were generated from the last
 *      Zoctech-branded release.
 *
 *   2. RUNS BEFORE ANY TABLE IS TOUCHED. Called from the bootstrap file before
 *      the plugin boots and from the activation hook, so BerlinDB never sees
 *      an install without its tables. If a request still races ahead and
 *      creates an empty Devxpert table, the empty table is dropped and the
 *      legacy one renamed over it; a non-empty target is never dropped.
 *
 *   3. RETRIES UNTIL CLEAN. The done flag is written only when every step
 *      succeeded; a failure is logged (names only, never row values) and the
 *      next request tries again.
 *
 *   4. NAME MAPPING MATCHES THE CODE RENAME. `map_name()` applies the same
 *      ordered replacements the source rename used, so a migrated value is
 *      exactly the identifier the code now looks for.
 *
 * The Zoctech names in this file are intentional: they are the legacy data
 * being read.
 *
 * @package    Devxpert_MCP
 * @subpackage Includes\Database
 * @since      0.5.0
 */

declare( strict_types = 1 );

namespace Devxpert_MCP\Includes\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Moves Zoctech-named data to its Devxpert name.
 */
final class RebrandMigration {

	/**
	 * Option set once the migration has completed without failures.
	 *
	 * @var string
	 */
	public const DONE_OPTION = 'devxpert_mcp_rebrand_migration_done';

	/**
	 * Option used as a short-lived lock so two requests never migrate at once.
	 *
	 * @var string
	 */
	private const LOCK_OPTION = 'devxpert_mcp_rebrand_migration_lock';

	/**
	 * Seconds after which a stale lock is ignored.
	 *
	 * @var int
	 */
	private const LOCK_TTL = 300;

	/**
	 * Plugin basename of the Zoctech-branded build this release replaces.
	 *
	 * @var string
	 */
	private const LEGACY_BASENAME = 'zoctech-mcp-manager/zoctech-mcp-manager.php';

	/**
	 * Legacy table stems (without `$wpdb->prefix`).
	 *
	 * @var string[]
	 */
	private const TABLES = array(
		'zoctech_mcp_activity_log',
		'zoctech_mcp_cli_auth_logs',
		'zoctech_mcp_clients',
		'zoctech_mcp_connector_approved_users',
		'zoctech_mcp_oauth_auth_codes',
		'zoctech_mcp_oauth_clients',
		'zoctech_mcp_oauth_tokens',
		'zoctech_mcp_server_abilities',
		'zoctech_mcp_server_embed_transports',
		'zoctech_mcp_server_tools',
		'zoctech_mcp_servers',
		'zoctech_mcp_servers_meta',
		'zoctech_pro_fleet_job_sites',
		'zoctech_pro_fleet_jobs',
		'zoctech_pro_fleet_sites',
		'zoctech_pro_mcp_connector_approved_users',
		'zoctech_pro_mcp_oauth_auth_codes',
		'zoctech_pro_mcp_oauth_clients',
		'zoctech_pro_mcp_oauth_tokens',
	);

	/**
	 * Legacy option and meta-key names.
	 *
	 * @var string[]
	 */
	private const OPTIONS = array(
		'_zoctech_mcp_pending_users',
		'_zoctech_mcp_server_settings',
		'_zoctech_notices_summary_fp',
		'zoctech_disable_ability_suggestions',
		'zoctech_mcp_access_control_providers',
		'zoctech_mcp_activity_ability_logging',
		'zoctech_mcp_activity_db_version',
		'zoctech_mcp_activity_input_preview',
		'zoctech_mcp_activity_log_db_version',
		'zoctech_mcp_activity_max_events',
		'zoctech_mcp_activity_recording',
		'zoctech_mcp_activity_request_logging',
		'zoctech_mcp_activity_retention_ability_days',
		'zoctech_mcp_activity_retention_request_days',
		'zoctech_mcp_activity_write_failures',
		'zoctech_mcp_auth',
		'zoctech_mcp_bytes_per_token',
		'zoctech_mcp_cli_auth_logs_db_version',
		'zoctech_mcp_clients_backfill_done',
		'zoctech_mcp_clients_db_version',
		'zoctech_mcp_clients_write_failures',
		'zoctech_mcp_connector_approved_users_db_version',
		'zoctech_mcp_discover_per_page',
		'zoctech_mcp_embed',
		'zoctech_mcp_embed_render_html',
		'zoctech_mcp_embed_transports',
		'zoctech_mcp_estimated_tokens',
		'zoctech_mcp_export_servers',
		'zoctech_mcp_export_snapshots',
		'zoctech_mcp_import_servers',
		'zoctech_mcp_logs',
		'zoctech_mcp_manager',
		'zoctech_mcp_manager_activity_cleanup',
		'zoctech_mcp_manager_connect_methods',
		'zoctech_mcp_manager_oauth_authorize',
		'zoctech_mcp_manager_oauth_cleanup',
		'zoctech_mcp_manager_quick_connect_do_redirect',
		'zoctech_mcp_manager_server_tabs',
		'zoctech_mcp_manager_wellknown_discovery',
		'zoctech_mcp_manager_wellknown_health',
		'zoctech_mcp_non_connectable_servers',
		'zoctech_mcp_npm_login_enabled',
		'zoctech_mcp_oauth',
		'zoctech_mcp_oauth_auth_codes_db_version',
		'zoctech_mcp_oauth_clients_db_version',
		'zoctech_mcp_oauth_migration_cursor',
		'zoctech_mcp_oauth_migration_done',
		'zoctech_mcp_oauth_migration_failures',
		'zoctech_mcp_oauth_resource',
		'zoctech_mcp_oauth_rewrite_version',
		'zoctech_mcp_oauth_token_validated',
		'zoctech_mcp_oauth_tokens_db_version',
		'zoctech_mcp_php_default_timezone',
		'zoctech_mcp_restore_snapshot',
		'zoctech_mcp_schema_fingerprint',
		'zoctech_mcp_schema_reconcile_lock',
		'zoctech_mcp_schema_upgrade_failures',
		'zoctech_mcp_schema_upgrades',
		'zoctech_mcp_seeded_tools_backfilled',
		'zoctech_mcp_server_abilities_db_version',
		'zoctech_mcp_server_embed_transports_db_version',
		'zoctech_mcp_server_guide_backfilled',
		'zoctech_mcp_server_tools_db_version',
		'zoctech_mcp_server_type_tools',
		'zoctech_mcp_server_types',
		'zoctech_mcp_servers_db_version',
		'zoctech_mcp_servers_meta_db_version',
		'zoctech_mcp_servers_shortcode_html',
		'zoctech_mcp_troubleshoot',
		'zoctech_mcp_uninstall_delete_data',
		'zoctech_mcp_user_accessible_servers',
		'zoctech_n8n_enabled',
		'zoctech_notices',
		'zoctech_pro_activate',
		'zoctech_pro_active',
		'zoctech_pro_deactivate',
		'zoctech_pro_fleet_can_dispatch',
		'zoctech_pro_fleet_enabled',
		'zoctech_pro_fleet_job_sites_db_version',
		'zoctech_pro_fleet_jobs_db_version',
		'zoctech_pro_fleet_roster',
		'zoctech_pro_fleet_roster_migrated',
		'zoctech_pro_fleet_sites_db_version',
		'zoctech_pro_fleet_tool_backfilled',
		'zoctech_pro_mcp_connector_approved_users_db_version',
		'zoctech_pro_mcp_embeds_enabled',
		'zoctech_pro_mcp_oauth_auth_codes_db_version',
		'zoctech_pro_mcp_oauth_clients_db_version',
		'zoctech_pro_mcp_oauth_tokens_db_version',
		'zoctech_pro_setup_wizard_attempts',
		'zoctech_pro_setup_wizard_dismissed',
		'zoctech_pro_setup_wizard_shown',
		'zoctech_pro_uninstall_delete_data',
	);

	/**
	 * Columns whose values are identifiers that carried the brand, keyed by
	 * legacy table stem.
	 *
	 * @var array<string, string[]>
	 */
	private const VALUE_COLUMNS = array(
		'zoctech_mcp_servers'          => array( 'server_type', 'server_slug', 'server_route_namespace', 'server_name' ),
		'zoctech_mcp_server_abilities' => array( 'ability_slug' ),
		'zoctech_mcp_server_tools'     => array( 'ability_slug' ),
		'zoctech_mcp_servers_meta'     => array( 'meta_key' ),
		'mcp_access_control'           => array( 'key', 'namespace' ),
	);

	/**
	 * Literal substrings to rewrite in post content (block and shortcode names).
	 *
	 * @var array<string, string>
	 */
	private const POST_CONTENT = array(
		'wp:zoctech-pro/'      => 'wp:devxpert-pro/',
		'[zoctech_mcp_embed'   => '[devxpert_mcp_embed',
		'[/zoctech_mcp_embed'  => '[/devxpert_mcp_embed',
		'[zoctech_mcp_servers' => '[devxpert_mcp_servers',
	);

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	protected static $_instance = null; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore

	/**
	 * Names of the steps that failed during this run.
	 *
	 * @var string[]
	 */
	private $failures = array();

	/**
	 * Returns the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Private constructor: use instance().
	 */
	private function __construct() {}

	/**
	 * Maps a Zoctech-branded identifier to its Devxpert equivalent.
	 *
	 * @param string $name Legacy identifier.
	 * @return string
	 */
	public static function map_name( string $name ): string {
		return str_replace(
			array( 'zoctech-mcp-manager', 'Zoctech_MCP_Manager', 'ZOCTECH_MCP_MANAGER', 'zoctech_mcp_manager', 'zoctechMcpManager', 'ZoctechMcpManager', 'Zoctech MCP Manager', 'zoctech mcp manager', 'ZocTech', 'Zoctech', 'ZOCTECH', 'zoctech' ),
			array( 'devxpert-mcp', 'Devxpert_MCP', 'DEVXPERT_MCP', 'devxpert_mcp', 'devxpertMcp', 'DevxpertMcp', 'Devxpert MCP', 'devxpert mcp', 'Devxpert', 'Devxpert', 'DEVXPERT', 'devxpert' ),
			$name
		);
	}

	/**
	 * Runs the migration once per site; cheap no-op afterwards.
	 *
	 * @return void
	 */
	public function maybe_run(): void {
		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}
		if ( ! $this->acquire_lock() ) {
			return;
		}

		$this->failures = array();

		try {
			$this->deactivate_legacy_plugin();
			$this->migrate_tables();
			$this->migrate_options();
			$this->migrate_user_meta();
			$this->migrate_values();
			$this->migrate_post_content();
			$this->migrate_cron();
		} finally {
			delete_option( self::LOCK_OPTION );
		}

		// Stored rewrite rules still point at the legacy query vars (for example the
		// OAuth `.well-known` documents). Deleting the option is WordPress's soft
		// flush: the rules are rebuilt on the next request, after `init` has added
		// this plugin's rules.
		delete_option( 'rewrite_rules' );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		if ( empty( $this->failures ) ) {
			update_option( self::DONE_OPTION, time(), true );
			return;
		}

		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operator-facing diagnostic; names only, never row values.
			sprintf( '[%s] rebrand migration incomplete, will retry: %s', self::class, implode( ', ', $this->failures ) )
		);
	}

	/**
	 * Takes the migration lock, breaking it if it is older than LOCK_TTL.
	 *
	 * @return bool True when this request owns the lock.
	 */
	private function acquire_lock(): bool {
		if ( add_option( self::LOCK_OPTION, (string) time(), '', false ) ) {
			return true;
		}
		$since = (int) get_option( self::LOCK_OPTION, 0 );
		if ( time() - $since < self::LOCK_TTL ) {
			return false;
		}
		delete_option( self::LOCK_OPTION );
		return add_option( self::LOCK_OPTION, (string) time(), '', false );
	}

	/**
	 * Drops the Zoctech-branded build from the active plugins list so it does not
	 * run beside this one and recreate the legacy tables.
	 *
	 * @return void
	 */
	private function deactivate_legacy_plugin(): void {
		$active = get_option( 'active_plugins', array() );
		if ( ! is_array( $active ) || ! in_array( self::LEGACY_BASENAME, $active, true ) ) {
			return;
		}
		update_option( 'active_plugins', array_values( array_diff( $active, array( self::LEGACY_BASENAME ) ) ) );
	}

	/**
	 * Renames each legacy table to its Devxpert name.
	 *
	 * @return void
	 */
	private function migrate_tables(): void {
		global $wpdb;

		foreach ( self::TABLES as $stem ) {
			$old = $wpdb->prefix . $stem;
			$new = $wpdb->prefix . self::map_name( $stem );

			if ( ! $this->table_exists( $old ) ) {
				continue;
			}

			if ( $this->table_exists( $new ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifier from a constant allowlist; one-shot migration.
				$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$new}`" );
				if ( $rows > 0 ) {
					$this->failures[] = 'table ' . $stem . ' (both names hold rows)';
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Drops an empty table created before the migration ran.
				$wpdb->query( "DROP TABLE `{$new}`" );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifier from a constant allowlist; one-shot migration.
			if ( false === $wpdb->query( "RENAME TABLE `{$old}` TO `{$new}`" ) ) {
				$this->failures[] = 'table ' . $stem;
			}
		}
	}

	/**
	 * Renames allowlisted options, keeping value and autoload untouched.
	 * Legacy transients are deleted: they are caches and rebuild themselves.
	 *
	 * @return void
	 */
	private function migrate_options(): void {
		global $wpdb;

		foreach ( self::OPTIONS as $old ) {
			$new = self::map_name( $old );

			delete_option( '_transient_' . $old );
			delete_option( '_transient_timeout_' . $old );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence probe for a one-shot rename.
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $old ) );
			if ( null === $exists ) {
				continue;
			}

			// The legacy value is the site's real data; a Devxpert copy can only
			// be a default written before this migration ran.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-shot rename.
			$wpdb->delete( $wpdb->options, array( 'option_name' => $new ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-shot rename.
			if ( false === $wpdb->update( $wpdb->options, array( 'option_name' => $new ), array( 'option_name' => $old ) ) ) {
				$this->failures[] = 'option ' . $old;
			}
			wp_cache_delete( $old, 'options' );
			wp_cache_delete( $new, 'options' );
		}
	}

	/**
	 * Renames allowlisted user meta keys.
	 *
	 * @return void
	 */
	private function migrate_user_meta(): void {
		global $wpdb;

		foreach ( self::OPTIONS as $old ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-shot rename of plugin-owned meta keys.
			$result = $wpdb->update( $wpdb->usermeta, array( 'meta_key' => self::map_name( $old ) ), array( 'meta_key' => $old ) );
			if ( false === $result ) {
				$this->failures[] = 'usermeta ' . $old;
			} elseif ( $result > 0 ) {
				wp_cache_flush_group( 'user_meta' );
			}
		}
	}

	/**
	 * Rewrites branded identifier values (slugs, namespaces, ability names,
	 * meta keys) in this plugin's own tables.
	 *
	 * @return void
	 */
	private function migrate_values(): void {
		global $wpdb;

		foreach ( self::VALUE_COLUMNS as $stem => $columns ) {
			$table = $wpdb->prefix . self::map_name( $stem );
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			foreach ( $columns as $column ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers from a constant allowlist; value bound.
				$values = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT `{$column}` FROM `{$table}` WHERE `{$column}` LIKE %s", '%zoctech%' ) );
				foreach ( (array) $values as $value ) {
					$value = (string) $value;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers from a constant allowlist; values bound.
					$done = $wpdb->query( $wpdb->prepare( "UPDATE IGNORE `{$table}` SET `{$column}` = %s WHERE `{$column}` = %s", self::map_name( $value ), $value ) );
					if ( false === $done ) {
						$this->failures[] = 'values ' . $stem . '.' . $column;
					}
				}
			}
		}
	}

	/**
	 * Rewrites block and shortcode names saved in post content.
	 *
	 * @return void
	 */
	private function migrate_post_content(): void {
		global $wpdb;

		foreach ( self::POST_CONTENT as $old => $new ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-shot content rewrite; values bound.
			$done = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->posts} SET post_content = REPLACE( post_content, %s, %s ) WHERE post_content LIKE %s",
					$old,
					$new,
					'%' . $wpdb->esc_like( $old ) . '%'
				)
			);
			if ( false === $done ) {
				$this->failures[] = 'post_content ' . $old;
			} elseif ( $done > 0 ) {
				wp_cache_flush_group( 'posts' );
			}
		}
	}

	/**
	 * Moves scheduled events from legacy hook names to the new ones, keeping
	 * their timestamp, recurrence and arguments.
	 *
	 * @return void
	 */
	private function migrate_cron(): void {
		foreach ( _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks as $hook => $events ) {
				if ( 0 !== strpos( $hook, 'zoctech' ) || self::map_name( $hook ) === $hook || ! $this->is_own_hook( $hook ) ) {
					continue;
				}
				$new = self::map_name( $hook );
				foreach ( $events as $event ) {
					// WordPress stores event arguments as a positional list.
					$args = array_values( $event['args'] );
					wp_unschedule_event( $timestamp, $hook, $args );
					if ( false !== wp_next_scheduled( $new, $args ) ) {
						continue;
					}
					if ( false !== $event['schedule'] ) {
						wp_schedule_event( $timestamp, $event['schedule'], $new, $args );
					} else {
						wp_schedule_single_event( $timestamp, $new, $args );
					}
				}
			}
		}
	}

	/**
	 * Whether a legacy cron hook belonged to this plugin (as opposed to a
	 * theme or another Zoctech plugin sharing the prefix).
	 *
	 * @param string $hook Legacy hook name.
	 * @return bool
	 */
	private function is_own_hook( string $hook ): bool {
		foreach ( self::TABLES as $stem ) {
			if ( 0 === strpos( $hook, $stem ) ) {
				return true;
			}
		}
		foreach ( array( 'zoctech_mcp_', 'zoctech_pro_', 'zoctech_abilities_', 'zoctech_ability_', 'zoctech_core_abilities_', 'zoctech_file_manager_', 'zoctech_integration' ) as $prefix ) {
			if ( 0 === strpos( $hook, $prefix ) ) {
				return $this->hook_prefix_is_ours( $prefix );
			}
		}
		return false;
	}

	/**
	 * Whether any allowlisted name of this plugin starts with the prefix.
	 *
	 * @param string $prefix Hook prefix.
	 * @return bool
	 */
	private function hook_prefix_is_ours( string $prefix ): bool {
		foreach ( array_merge( self::TABLES, self::OPTIONS ) as $name ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a table exists in the current database.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	private function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence probe; no caching layer applies.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}
}
