<?php
/**
 * Grouping of server tabs into sections.
 *
 * @package Devxpert_MCP
 */

namespace Devxpert_MCP\Tests\Admin\ServerTabs;

use Devxpert_MCP\Admin\Partials\ServerTabs\Registry;
use Devxpert_MCP\Admin\Partials\ServerTabs\Sections;
use WP_UnitTestCase;

/**
 * Every tab must stay reachable, whoever registered it.
 */
class SectionsTest extends WP_UnitTestCase {

	private function tabs( array $server ): array {
		$tabs = array();
		foreach ( Registry::instance()->visible_tabs( $server ) as $tab ) {
			$tabs[ $tab->slug() ] = $tab->label();
		}
		return $tabs;
	}

	private function server( array $extra = array() ): array {
		return array_merge(
			array(
				'id'              => 9,
				'server_slug'     => 'mine',
				'server_type'     => 'mcp-adapter',
				'registered_from' => 'database',
			),
			$extra
		);
	}

	public function test_a_server_of_your_own_has_six_sections_and_loses_no_tab(): void {
		$tabs     = $this->tabs( $this->server() );
		$sections = Sections::group( $tabs );

		$this->assertSame( array( 'overview', 'connect', 'capabilities', 'access', 'activity', 'settings' ), array_keys( $sections ) );
		$this->assertEqualsCanonicalizing( array_keys( $tabs ), array_merge( ...array_values( array_map( 'array_keys', array_column( $sections, 'tabs' ) ) ) ) );
	}

	public function test_a_managed_server_has_no_settings(): void {
		$this->assertArrayNotHasKey( 'settings', Sections::group( $this->tabs( $this->server( array( 'registered_from' => 'plugin' ) ) ) ) );
	}

	public function test_a_tab_from_another_plugin_follows_the_built_in_sections(): void {
		$sections = Sections::group(
			array(
				'embeds'   => 'Embeds',
				'overview' => 'Overview',
				'tools'    => 'Tools',
			)
		);
		$this->assertSame( array( 'overview', 'capabilities', 'tab-embeds' ), array_keys( $sections ) );
		$this->assertSame( 'tab-embeds', Sections::key_for_tab( $sections, 'embeds' ) );
		$this->assertSame( 'capabilities', Sections::key_for_tab( $sections, 'tools' ) );
	}
}
