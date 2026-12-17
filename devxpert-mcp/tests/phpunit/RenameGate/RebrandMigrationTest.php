<?php
/**
 * The Zoctech → Devxpert data migration must agree with the code rename.
 *
 * The migration moves legacy data to `map_name( $legacy )`. If that mapping
 * ever drifts from the identifiers the code actually reads, a site upgrades
 * "successfully" and then starts empty, with its real data stranded under a
 * name nothing looks for. These tests pin the mapping to the source.
 *
 * @package    Devxpert_MCP
 * @subpackage Tests\PHPUnit\RenameGate
 */

declare( strict_types = 1 );

// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- descriptive names.

namespace Devxpert_MCP\Tests\PHPUnit\RenameGate;

use Devxpert_MCP\Includes\Database\RebrandMigration;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

final class RebrandMigrationTest extends TestCase {

	private const PLUGIN_ROOT = __DIR__ . '/../../..';

	private const SCAN_DIRS = array( 'includes', 'admin', 'public', 'pro', 'templates', 'lib' );

	/**
	 * Concatenated PHP source of the plugin, minus the migration itself.
	 *
	 * @var string|null
	 */
	private static $source = null;

	public static function setUpBeforeClass(): void {
		require_once self::PLUGIN_ROOT . '/includes/Database/RebrandMigration.php';
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function known_names(): array {
		return array(
			'table'              => array( 'zoctech_mcp_servers', 'devxpert_mcp_servers' ),
			'pro table'          => array( 'zoctech_pro_fleet_jobs', 'devxpert_pro_fleet_jobs' ),
			'manager option'     => array( 'zoctech_mcp_manager_oauth_cleanup', 'devxpert_mcp_oauth_cleanup' ),
			'plain option'       => array( 'zoctech_mcp_npm_login_enabled', 'devxpert_mcp_npm_login_enabled' ),
			'meta key'           => array( '_zoctech_mcp_server_settings', '_devxpert_mcp_server_settings' ),
			'server slug'        => array( 'zoctech-mcp-server', 'devxpert-mcp-server' ),
			'server type'        => array( 'zoctech-fleet', 'devxpert-fleet' ),
			'route namespace'    => array( 'zoctech', 'devxpert' ),
			'ability name'       => array( 'zoctech/conflict-test-list-plugins', 'devxpert/conflict-test-list-plugins' ),
			'server name'        => array( 'Zoctech', 'Devxpert' ),
			'plugin rest prefix' => array( 'zoctech-mcp-manager/v1', 'devxpert-mcp/v1' ),
			'unbranded'          => array( 'mcp-adapter-default-server', 'mcp-adapter-default-server' ),
		);
	}

	/**
	 * @dataProvider known_names
	 */
	public function test_map_name_matches_the_code_rename( string $legacy, string $expected ): void {
		$this->assertSame( $expected, RebrandMigration::map_name( $legacy ) );
	}

	public function test_every_table_maps_to_a_table_the_code_creates(): void {
		foreach ( self::constant( 'TABLES' ) as $stem ) {
			$new = RebrandMigration::map_name( $stem );
			$this->assertStringNotContainsStringIgnoringCase( 'zoctech', $new );
			// Retired companion tables are only read by the OAuth copy migration.
			$this->assertStringContainsString( "'" . $new . "'", self::source(), "No code references table {$new}." );
		}
	}

	public function test_every_option_maps_to_a_name_the_code_reads(): void {
		$derived = array_map(
			static function ( string $stem ): string {
				return $stem . '_db_version';
			},
			self::constant( 'TABLES' )
		);

		foreach ( self::constant( 'OPTIONS' ) as $legacy ) {
			if ( in_array( $legacy, $derived, true ) ) {
				continue; // Built at runtime by BerlinDB from the table name.
			}
			$new = RebrandMigration::map_name( $legacy );
			$this->assertStringContainsString( $new, self::source(), "No code references {$new} (from {$legacy})." );
		}
	}

	public function test_names_owned_by_other_zoctech_code_are_never_touched(): void {
		$options = self::constant( 'OPTIONS' );
		foreach ( array( 'theme_mods_zoctech', 'zoctech_synced_sections', 'zoctech_menus_seeded', 'zoctech_testimonials_split' ) as $foreign ) {
			$this->assertNotContains( $foreign, $options );
		}
	}

	/**
	 * Reads a private list constant of the migration.
	 *
	 * @param string $name Constant name.
	 * @return string[]
	 */
	private static function constant( string $name ): array {
		$value = ( new ReflectionClass( RebrandMigration::class ) )->getConstant( $name );
		self::assertIsArray( $value );
		self::assertNotEmpty( $value );
		return $value;
	}

	private static function source(): string {
		if ( null !== self::$source ) {
			return self::$source;
		}
		$migration    = realpath( self::PLUGIN_ROOT . '/includes/Database/RebrandMigration.php' );
		self::$source = '';
		foreach ( self::SCAN_DIRS as $dir ) {
			$path = self::PLUGIN_ROOT . '/' . $dir;
			if ( ! is_dir( $path ) ) {
				continue;
			}
			$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, RecursiveDirectoryIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( 'php' !== $file->getExtension() || $file->getRealPath() === $migration ) {
					continue;
				}
				self::$source .= (string) file_get_contents( $file->getPathname() );
			}
		}
		// Legacy cleanup lives at the plugin root.
		self::$source .= (string) file_get_contents( self::PLUGIN_ROOT . '/uninstall.php' );
		return self::$source;
	}
}
