<?php
/**
 * Feature 088 — predicates that decide which server rows the admin UI and
 * action handlers refuse to update or delete.
 *
 * @package Devxpert_MCP\Tests\Database\MCPServer
 */

namespace Devxpert_MCP\Tests\Database\MCPServer;

use Devxpert_MCP\Includes\Database\MCPServer\DefaultServerSeeder;
use Devxpert_MCP\Includes\Database\MCPServer\ProtectedServers;
use Devxpert_MCP\Includes\Database\MCPServer\Query as MCPServerQuery;
use WP_UnitTestCase;

// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- descriptive names.

class ProtectedServersTest extends WP_UnitTestCase {

	/**
	 * Seed the managed rows for this test rather than inheriting them.
	 *
	 * Other classes in this suite TRUNCATE devxpert_mcp_servers. Their teardowns
	 * call DefaultServerSeeder::seed() to restore it, but that does not survive:
	 * WP_UnitTestCase runs with autocommit=0, so the INSERT after TRUNCATE's
	 * implicit COMMIT opens a fresh transaction that parent::tearDown() rolls
	 * back. Establishing the precondition here is what actually makes it true.
	 */
	public function set_up(): void {
		parent::set_up();
		DefaultServerSeeder::seed();
	}

	public function test_the_seeded_slug_is_protected(): void {
		$this->assertTrue( ProtectedServers::is_protected( DefaultServerSeeder::SLUG ) );
	}

	/**
	 * Protection follows OWNERSHIP, not history — which is why this inverted.
	 *
	 * F090 withdrew the Devxpert row and dropped its protection in the same
	 * move: a lock with nothing behind it would have left a site unable to
	 * delete a row the plugin no longer maintained. 0.3.6 seeds the row again,
	 * so the plugin owns it again and the lock has something behind it again.
	 * Without this, deleting the row would appear to work and the next
	 * `admin_init` would silently put it back.
	 */
	public function test_the_reseeded_devxpert_slug_is_protected_again(): void {
		$this->assertTrue( ProtectedServers::is_protected( DefaultServerSeeder::DEVXPERT_SLUG ) );
	}

	public function test_operator_created_and_empty_slugs_are_not_protected(): void {
		$this->assertFalse( ProtectedServers::is_protected( 'my-own-server' ) );
		$this->assertFalse( ProtectedServers::is_protected( '' ) );
	}

	/**
	 * Two key shapes are in circulation: Row::to_array() emits `server_slug`
	 * (server-edit screen + tab Registry) while MCPServerListTable remaps to
	 * `slug`. Both must resolve.
	 */
	public function test_is_protected_server_accepts_both_key_shapes(): void {
		$this->assertTrue(
			ProtectedServers::is_protected_server( array( 'server_slug' => DefaultServerSeeder::SLUG ) )
		);
		$this->assertTrue(
			ProtectedServers::is_protected_server( array( 'slug' => DefaultServerSeeder::SLUG ) )
		);
		$this->assertFalse(
			ProtectedServers::is_protected_server( array( 'slug' => 'my-own-server' ) )
		);
		$this->assertFalse( ProtectedServers::is_protected_server( array() ) );
	}

	public function test_is_protected_id_resolves_seeded_and_operator_rows(): void {
		$query = MCPServerQuery::instance();

		$seeded = $query->query(
			array(
				'server_slug' => DefaultServerSeeder::SLUG,
				'number'      => 1,
			)
		);
		$this->assertNotEmpty( $seeded, 'Activation must seed the default row.' );
		$this->assertTrue( ProtectedServers::is_protected_id( (int) $seeded[0]->id ) );

		$own_id = (int) $query->add_item(
			array(
				'server_name'            => 'Operator Server',
				'server_slug'            => 'operator-server',
				'description'            => '',
				'is_enabled'             => 0,
				'registered_from'        => 'database',
				'server_route_namespace' => 'mcp',
				'server_route'           => 'operator-server',
				'server_version'         => 'v1.0.0',
			)
		);
		$this->assertGreaterThan( 0, $own_id );
		$this->assertFalse( ProtectedServers::is_protected_id( $own_id ) );
	}

	public function test_is_protected_id_is_false_for_missing_and_invalid_ids(): void {
		$this->assertFalse( ProtectedServers::is_protected_id( 0 ) );
		$this->assertFalse( ProtectedServers::is_protected_id( -1 ) );
		$this->assertFalse( ProtectedServers::is_protected_id( 999999 ) );
	}

	/**
	 * Exactly one row is surfaced as "Recommended" — the Devxpert one. This
	 * drives both the list-table pin and the badge.
	 */
	public function test_only_the_devxpert_row_is_recommended(): void {
		$this->assertTrue( ProtectedServers::is_recommended( DefaultServerSeeder::DEVXPERT_SLUG ) );
		$this->assertFalse( ProtectedServers::is_recommended( DefaultServerSeeder::SLUG ) );
		$this->assertFalse( ProtectedServers::is_recommended( 'my-own-server' ) );
	}

	/**
	 * Recommendation is NOT protection.
	 *
	 * Both seeded rows are equally protected — only one is promoted — so the
	 * two predicates must stay distinct rather than one drifting into the
	 * other.
	 */
	public function test_protection_covers_both_seeded_rows(): void {
		$this->assertTrue( ProtectedServers::is_protected( DefaultServerSeeder::DEVXPERT_SLUG ) );
		$this->assertTrue( ProtectedServers::is_protected( DefaultServerSeeder::SLUG ) );
	}

	public function test_recommended_badge_markup(): void {
		$this->assertStringContainsString(
			'devxpert-recommended-badge',
			ProtectedServers::recommended_badge()
		);
	}
}
