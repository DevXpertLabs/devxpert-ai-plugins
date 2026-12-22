<?php
/**
 * Groups the server tabs into the six sections shown on a server's page.
 *
 * Sections are presentation only. Every tab keeps its slug and its `?tab=`
 * address, because scripts here, in Devxpert Abilities Manager and in Pro
 * decide what to load from that value.
 *
 * @package Devxpert_MCP
 * @subpackage Devxpert_MCP/admin/Partials/ServerTabs
 * @since   0.5.0
 */

namespace Devxpert_MCP\Admin\Partials\ServerTabs;

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers: no state, nothing to hook.
 */
final class Sections {

	/** Section whose tabs are printed one under the other instead of switched. */
	public const SETTINGS = 'settings';

	/**
	 * Group visible tabs into sections.
	 *
	 * A tab this plugin does not know, added through the
	 * `devxpert_mcp_server_tabs` filter, becomes its own section at the end.
	 *
	 * @since  0.5.0
	 * @param  array<string, string> $tabs Tab slug => label, in display order.
	 * @return array<string, array{label: string, tabs: array<string, string>}>
	 */
	public static function group( array $tabs ): array {
		$sections = array();
		foreach ( self::map() as $key => $section ) {
			$members = array_intersect_key( $tabs, array_flip( $section['tabs'] ) );
			if ( array() !== $members ) {
				$sections[ $key ] = array(
					'label' => $section['label'],
					'tabs'  => $members,
				);
				$tabs             = array_diff_key( $tabs, $members );
			}
		}
		foreach ( $tabs as $slug => $label ) {
			$sections[ 'tab-' . $slug ] = array(
				'label' => $label,
				'tabs'  => array( $slug => $label ),
			);
		}
		return $sections;
	}

	/**
	 * Section that holds a tab, or an empty string.
	 *
	 * @since  0.5.0
	 * @param  array<string, array{label: string, tabs: array<string, string>}> $sections Output of group().
	 * @param  string                                                           $tab      Tab slug.
	 * @return string
	 */
	public static function key_for_tab( array $sections, string $tab ): string {
		foreach ( $sections as $key => $section ) {
			if ( isset( $section['tabs'][ $tab ] ) ) {
				return $key;
			}
		}
		return '';
	}

	/**
	 * The built-in sections, in display order.
	 *
	 * @return array<string, array{label: string, tabs: string[]}>
	 */
	private static function map(): array {
		return array(
			'overview'     => array(
				'label' => __( 'Overview', 'devxpert-mcp' ),
				// A server shows one of these two, never both.
				'tabs'  => array( 'overview', 'fleet' ),
			),
			'connect'      => array(
				'label' => __( 'Connect', 'devxpert-mcp' ),
				'tabs'  => array( 'connect' ),
			),
			'capabilities' => array(
				'label' => __( 'Capabilities', 'devxpert-mcp' ),
				'tabs'  => array( 'tools', 'abilities' ),
			),
			'access'       => array(
				'label' => __( 'Access', 'devxpert-mcp' ),
				'tabs'  => array( 'access-control' ),
			),
			'activity'     => array(
				'label' => __( 'Activity', 'devxpert-mcp' ),
				'tabs'  => array( 'clients-seen', 'mcp-log' ),
			),
			self::SETTINGS => array(
				'label' => __( 'Settings', 'devxpert-mcp' ),
				'tabs'  => array( 'update-server', 'danger-zone' ),
			),
		);
	}
}
