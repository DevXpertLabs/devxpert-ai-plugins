<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Drops custom database tables and removes
 * plugin options when the delete-data setting is enabled. Data is preserved by default.
 *
 * @package    Zoctech_Abilities_Manager
 * @since      0.0.1
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Respect the user's "delete data on uninstall" setting.
$zoctech_delete_data = (bool) get_option( 'zoctech_abilities_uninstall_delete_data', 0 );

if ( $zoctech_delete_data ) {
	$zoctech_abilities_table = $wpdb->prefix . 'zoctech_abilities';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query(
		$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $zoctech_abilities_table )
	);
	\delete_option( 'zoctech_abilities_db_version' );

	// Per-consumer access-control table (wpb-access-control v2+, Feature 039).
	// Slug 'abilities' matches Zoctech_Abilities_Access_Control::TABLE_SLUG — hardcoded here
	// because uninstall.php runs before the plugin autoloader and cannot reference the constant.
	// The legacy {prefix}wpb_access_control table and wpb_access_control_db_version option are
	// intentionally left orphaned on existing installs (no backward-compat migration).
	$zoctech_access_control_table = $wpdb->prefix . 'abilities_access_control';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query(
		$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $zoctech_access_control_table )
	);
	\delete_option( 'wpb_ac_abilities_db_version' );

	// Legacy Logger table (Feature 006 → removed in Feature 040).
	// The plugin no longer creates this table on activation, but existing installs
	// may still have it and its schema-version option. Drop both on opt-in uninstall.
	$zoctech_logs_table = $wpdb->prefix . 'zoctech_ability_logs';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query(
		$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $zoctech_logs_table )
	);
	\delete_option( 'zoctech_ability_logs_db_version' );

	// Action Scheduler cleanup — the Logger scheduled recurring cleanup actions
	// on the zoctech_ability_logger_cleanup hook (removed in Feature 040).
	// Drain any pending queue entries. Guarded — safe when AS is inactive.
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'zoctech_ability_logger_cleanup' );
	}

	// Remove plugin settings options on uninstall.
	\delete_option( 'zoctech_abilities_log_retention_days' );
	\delete_option( 'zoctech_abilities_uninstall_delete_data' );
	\delete_option( 'zoctech_abilities_per_page' );

	// Remove Library config on uninstall (Feature 027).
	\delete_site_option( 'zoctech_library_config' );

	// Feature 046 — Absorbed Core Settings option (extra MIME types).
	// Sits inside the existing $zoctech_delete_data gate per
	// PATTERN-UNINSTALL-DATA-GATE / BUG-UNINSTALL-OPTIONS-OUTSIDE-GATE.
	\delete_option( 'zoctech_abilities_manager_extra_mimes' );

	// Feature 088 — Ability-level suggested-plugins kill-switch.
	\delete_option( 'zoctech_disable_plugin_suggestions' );

	// Feature 095 — Ability-level suggested-abilities kill-switch.
	\delete_option( 'zoctech_disable_ability_suggestions' );

	// Feature 092 — File Manager path allowlists + secret redactor options.
	\delete_option( 'zoctech_file_manager_write_allowlist' );
	\delete_option( 'zoctech_file_manager_read_allowlist' );
	\delete_option( 'zoctech_file_manager_redaction_config' );

	// Feature 093 — Content Filters options.
	\delete_option( 'zoctech_file_manager_dangerous_extensions' );
	\delete_option( 'zoctech_file_manager_block_double_extensions' );
	\delete_option( 'zoctech_file_manager_htaccess_directive_scan' );
	\delete_option( 'zoctech_file_manager_sanitize_filename_check' );
	\delete_option( 'zoctech_file_manager_write_max_bytes' );
	\delete_option( 'zoctech_file_manager_sensitive_read_denylist' );
	\delete_option( 'zoctech_file_manager_strict_filename_filter' );
	\delete_option( 'zoctech_file_manager_mime_type_check' );

	// Feature 094 — Backup & Audit toggle options.
	\delete_option( 'zoctech_file_manager_backup_enabled' );
	\delete_option( 'zoctech_file_manager_backup_retention_days' );
	\delete_option( 'zoctech_file_manager_audit_log_enabled' );
	\delete_option( 'zoctech_file_manager_audit_log_retention_days' );

	// Feature 094 — recursively delete on-disk backup + log dirs. The dirs
	// live under wp-content/ with Deny-from-all .htaccess guards inside.
	// Uses native PHP filesystem here because uninstall.php runs BEFORE the
	// plugin autoloader — WP_Filesystem_Init isn't reachable.
	$zoctech_dirs_to_purge = array(
		WP_CONTENT_DIR . '/zoctech-file-manager-backups',
		WP_CONTENT_DIR . '/zoctech-file-manager-logs',
	);
	foreach ( $zoctech_dirs_to_purge as $zoctech_dir ) {
		if ( ! is_dir( $zoctech_dir ) ) {
			continue;
		}
		$zoctech_iter = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $zoctech_dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $zoctech_iter as $zoctech_path ) {
			if ( $zoctech_path->isDir() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- WP_Filesystem is not available during uninstall; @ suppresses expected "not empty" races.
				@rmdir( $zoctech_path->getPathname() );
			} else {
				\wp_delete_file( $zoctech_path->getPathname() );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- WP_Filesystem is not available during uninstall; @ suppresses expected "not empty" races.
		@rmdir( $zoctech_dir );
	}
}
