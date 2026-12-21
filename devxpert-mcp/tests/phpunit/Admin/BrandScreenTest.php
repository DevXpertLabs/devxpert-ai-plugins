<?php
/**
 * Tests for the brand layer: which screens get the body class and stylesheet.
 *
 * The layer recolours core buttons and links, so the cases that matter most
 * are the screens it must NOT reach.
 *
 * @package Devxpert_MCP\Tests\Admin
 */

declare(strict_types=1);

namespace Devxpert_MCP\Tests\Admin;

use Devxpert_MCP\Admin\Main;
use WP_UnitTestCase;

final class BrandScreenTest extends WP_UnitTestCase {

	private const HANDLE = DEVXPERT_MCP_PLUGIN_NAME_SLUG . '-admin-theme';

	public function tear_down(): void {
		unset( $_GET['page'], $_GET['tab'] );
		wp_dequeue_style( self::HANDLE );
		wp_deregister_style( self::HANDLE );
		parent::tear_down();
	}

	/**
	 * @dataProvider screen_provider
	 *
	 * @param array<string, mixed> $query   Request query args.
	 * @param bool                 $branded Whether the layer applies.
	 */
	public function test_brand_layer_follows_the_screen( array $query, bool $branded ): void {
		foreach ( $query as $key => $value ) {
			$_GET[ $key ] = $value;
		}

		$classes = explode( ' ', Main::instance()->brand_body_class( 'existing' ) );
		$this->assertContains( 'existing', $classes );
		$this->assertSame( $branded, in_array( 'devxpert-mcp-admin', $classes, true ) );

		Main::instance()->enqueue_styles();
		$this->assertSame( $branded, wp_style_is( self::HANDLE, 'enqueued' ) );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function screen_provider(): array {
		return array(
			'home'                   => array( array( 'page' => 'devxpert_mcp_home' ), true ),
			'server list'            => array( array( 'page' => 'devxpert_mcp' ), true ),
			'clients'                => array( array( 'page' => 'devxpert_mcp_clients' ), true ),
			'logs'                   => array( array( 'page' => 'devxpert_mcp_logs' ), true ),
			'troubleshoot'           => array( array( 'page' => 'devxpert_mcp_troubleshoot' ), true ),
			'our settings tab'       => array( array( 'page' => 'devxpert-settings', 'tab' => 'mcp' ), true ),
			'import and export tab'  => array( array( 'page' => 'devxpert-settings', 'tab' => 'import-export' ), true ),
			'a sibling settings tab' => array( array( 'page' => 'devxpert-settings', 'tab' => 'general' ), false ),
			'settings with no tab'   => array( array( 'page' => 'devxpert-settings' ), false ),
			'another plugin'         => array( array( 'page' => 'woocommerce' ), false ),
			'no page'                => array( array(), false ),
			'array page value'       => array( array( 'page' => array( 'devxpert_mcp' ) ), false ),
		);
	}

	public function test_body_class_is_wired(): void {
		$this->assertNotFalse( has_filter( 'admin_body_class', array( Main::instance(), 'brand_body_class' ) ) );
	}
}
