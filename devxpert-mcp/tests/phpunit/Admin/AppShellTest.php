<?php
/**
 * Tests for the app frame, the menu clean-up and the Home screen.
 *
 * @package Devxpert_MCP\Tests\Admin
 */

declare(strict_types=1);

namespace Devxpert_MCP\Tests\Admin;

use Devxpert_MCP\Admin\Partials\ActivityLogPage;
use Devxpert_MCP\Admin\Partials\AppShell;
use Devxpert_MCP\Admin\Partials\ClientsPage;
use Devxpert_MCP\Admin\Partials\HomePage;
use Devxpert_MCP\Admin\Partials\Menu;
use Devxpert_MCP\Admin\Partials\TroubleshootPage;
use Devxpert_MCP\Includes\Database\ActivityLog\Recorder as ActivityRecorder;
use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;
use Devxpert_Main_Menu\SettingsPage;
use WP_UnitTestCase;

final class AppShellTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		unset( $_GET['page'], $GLOBALS['submenu'][ SettingsPage::PARENT_SLUG ] );
		parent::tear_down();
	}

	private function capture( callable $render ): string {
		ob_start();
		$render();
		return (string) ob_get_clean();
	}

	/** @return string[] Submenu slugs under the shared parent. */
	private function submenu_slugs(): array {
		return array_values( wp_list_pluck( $GLOBALS['submenu'][ SettingsPage::PARENT_SLUG ] ?? array(), 2 ) );
	}

	/**
	 * Pages must be registered first and hidden later: a page missing at
	 * registration time is a page WordPress refuses to open.
	 */
	public function test_old_pages_register_and_are_then_hidden(): void {
		HomePage::instance()->register_menu();
		Menu::instance()->register_submenu();
		ActivityLogPage::instance()->register_menu();
		ClientsPage::instance()->register_menu();
		TroubleshootPage::instance()->register_menu();

		$this->assertEqualsCanonicalizing( AppShell::page_slugs(), $this->submenu_slugs() );

		AppShell::instance()->hide_framed_submenus();
		$this->assertSame( array( AdminPageSlugs::HOME ), $this->submenu_slugs() );
	}

	public function test_hiding_and_highlighting_are_wired_to_the_right_hooks(): void {
		$shell = AppShell::instance();
		$this->assertNotFalse( has_action( 'admin_head', array( $shell, 'hide_framed_submenus' ) ) );
		$this->assertFalse( has_action( 'admin_menu', array( $shell, 'hide_framed_submenus' ) ) );
		$this->assertNotFalse( has_filter( 'submenu_file', array( $shell, 'highlight_submenu' ) ) );
	}

	public function test_home_takes_the_server_list_place_in_the_shared_menu(): void {
		$this->assertSame(
			array( 'devxpert', AdminPageSlugs::HOME, AdminPageSlugs::PARENT, 'devxpert-settings' ),
			apply_filters( 'devxpert_menu_order', array( 'devxpert', AdminPageSlugs::PARENT, 'devxpert-settings' ) )
		);
	}

	public function test_only_framed_pages_highlight_the_mcp_entry(): void {
		$_GET['page'] = ActivityLogPage::PAGE_SLUG;
		$this->assertSame( AdminPageSlugs::HOME, AppShell::instance()->highlight_submenu( 'x' ) );

		$_GET['page'] = 'devxpert-settings';
		$this->assertSame( 'x', AppShell::instance()->highlight_submenu( 'x' ) );
	}

	public function test_frame_marks_one_current_page_and_balances_its_markup(): void {
		$html = $this->capture(
			static function (): void {
				AppShell::instance()->open( AppShell::ACTIVITY );
				AppShell::instance()->close();
			}
		);

		$this->assertSame( 1, substr_count( $html, 'aria-current="page"' ) );
		$this->assertMatchesRegularExpression( '/page=' . ActivityLogPage::PAGE_SLUG . '" aria-current="page"/', $html );
		$this->assertSame( substr_count( $html, '<div' ), substr_count( $html, '</div>' ) );
	}

	public function test_home_guides_a_new_site_and_invents_no_numbers(): void {
		$html = $this->capture( array( HomePage::instance(), 'render' ) );

		$this->assertStringContainsString( 'Turn on a server', $html );
		$this->assertStringContainsString( 'No requests recorded yet', $html );
		$this->assertStringNotContainsString( 'Last 24 hours', $html );
		$this->assertSame( substr_count( $html, '<div' ), substr_count( $html, '</div>' ) );
		$this->assertSame( substr_count( $html, '<section' ), substr_count( $html, '</section>' ) );
	}

	public function test_issuing_a_password_does_not_count_as_a_first_request(): void {
		ActivityRecorder::record_request(
			array(
				'method' => 'app-password/issue',
				'status' => 'success',
			)
		);
		$html = $this->capture( array( HomePage::instance(), 'render' ) );

		$this->assertStringContainsString( 'app-password/issue', $html );
		$this->assertStringNotContainsString( 'Connect another client', $html );
	}

	public function test_home_refuses_a_user_without_the_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( \WPDieException::class );
		HomePage::instance()->render();
	}
}
