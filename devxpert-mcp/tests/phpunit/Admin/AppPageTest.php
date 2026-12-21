<?php
/**
 * The Devxpert AI role and the app outside wp-admin.
 *
 * @package Devxpert_MCP
 */

namespace Devxpert_MCP\Tests\Admin;

use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;
use Devxpert_MCP\Includes\Utilities\AppRole;
use Devxpert_MCP\Public\Partials\AppPage;
use WP_UnitTestCase;

/**
 * Role lifecycle, routing and who is sent where.
 */
class AppPageTest extends WP_UnitTestCase {

	/** @var string */
	private $uri = '';

	public function set_up(): void {
		parent::set_up();
		$this->uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$_GET      = array();
		$this->set_permalink_structure( '/%postname%/' );
		AppRole::ensure();
	}

	public function tear_down(): void {
		$_SERVER['REQUEST_URI'] = $this->uri;
		$_GET                   = array();
		parent::tear_down();
	}

	private function log_in( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_role_has_the_administrator_capabilities(): void {
		$this->assertSame( get_role( 'administrator' )->capabilities, get_role( AppRole::ROLE )->capabilities );
	}

	public function test_removed_capabilities_survive_ensure_and_reactivation(): void {
		get_role( AppRole::ROLE )->remove_cap( 'edit_plugins' );
		AppRole::ensure();
		$this->assertFalse( get_role( AppRole::ROLE )->has_cap( 'edit_plugins' ) );

		AppRole::remove();
		$this->assertNull( get_role( AppRole::ROLE ) );

		AppRole::ensure();
		$this->assertFalse( get_role( AppRole::ROLE )->has_cap( 'edit_plugins' ) );
		$this->assertTrue( get_role( AppRole::ROLE )->has_cap( 'manage_options' ) );
	}

	public function test_an_administrator_who_also_has_the_role_keeps_wp_admin(): void {
		$user = self::factory()->user->create_and_get( array( 'role' => AppRole::ROLE ) );
		$this->assertTrue( AppRole::is_app_only( $user ) );
		$user->add_role( 'administrator' );
		$this->assertFalse( AppRole::is_app_only( $user ) );
	}

	public function test_only_the_app_address_is_an_app_request(): void {
		foreach ( array( '/devxpert-ai/', '/devxpert-ai', '/devxpert-ai/?page=devxpert_mcp' ) as $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$this->assertTrue( AppPage::is_app_request(), $uri );
		}
		foreach ( array( '/', '/devxpert-ai-guide/', '/blog/devxpert-ai/', '/?x=/devxpert-ai/' ) as $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$this->assertFalse( AppPage::is_app_request(), $uri );
		}
	}

	public function test_plain_permalinks_use_a_query_argument(): void {
		$this->set_permalink_structure( '' );
		$this->assertSame( home_url( '/?devxpert-app=1&page=devxpert_mcp' ), AppPage::url( 'page=devxpert_mcp' ) );
		$_SERVER['REQUEST_URI'] = '/?devxpert-app=1';
		$_GET['devxpert-app']   = '1';
		$this->assertTrue( AppPage::is_app_request() );
	}

	public function test_admin_links_point_at_the_app_only_inside_the_app(): void {
		$_SERVER['REQUEST_URI'] = '/';
		$this->assertStringContainsString( 'wp-admin/admin.php?page=devxpert_mcp', admin_url( 'admin.php?page=devxpert_mcp' ) );

		$_SERVER['REQUEST_URI'] = '/devxpert-ai/';
		$this->assertSame( home_url( '/devxpert-ai/?page=devxpert_mcp&action=edit' ), admin_url( 'admin.php?page=devxpert_mcp&action=edit' ) );
		$this->assertSame( home_url( '/devxpert-ai/' ), admin_url( 'admin.php' ) );
		$this->assertStringContainsString( 'wp-admin/admin.php?page=other', admin_url( 'admin.php?page=other' ) );
		$this->assertStringContainsString( 'wp-admin/admin-ajax.php', admin_url( 'admin-ajax.php' ) );
	}

	public function test_the_role_is_sent_out_of_wp_admin(): void {
		$this->log_in( AppRole::ROLE );
		$app = AppPage::instance();
		foreach ( array( 'index.php', 'plugins.php', 'users.php', 'options-general.php', 'options.php', 'site-editor.php' ) as $script ) {
			$this->assertSame( AppPage::url(), $app->wp_admin_target( $script, false ), $script );
		}
		$this->assertSame( AppPage::url(), $app->wp_admin_target( 'users.php', true ) );
		foreach ( array( 'profile.php', 'authorize-application.php', 'admin-post.php' ) as $script ) {
			$this->assertNull( $app->wp_admin_target( $script, false ), $script );
		}
		$this->assertNull( $app->wp_admin_target( 'options.php', true ) );
	}

	public function test_administrators_only_leave_the_pages_that_moved(): void {
		$this->log_in( 'administrator' );
		$app = AppPage::instance();
		$this->assertNull( $app->wp_admin_target( 'index.php', false ) );

		$_GET = array(
			'page'   => AdminPageSlugs::PARENT,
			'action' => 'edit',
			'server' => '3',
		);
		$this->assertSame( AppPage::url( 'page=devxpert_mcp&action=edit&server=3' ), $app->wp_admin_target( 'admin.php', false ) );
		$this->assertNull( $app->wp_admin_target( 'admin.php', true ) );

		$_GET = array( 'page' => 'devxpert-settings' );
		$this->assertNull( $app->wp_admin_target( 'admin.php', false ) );
	}
}
