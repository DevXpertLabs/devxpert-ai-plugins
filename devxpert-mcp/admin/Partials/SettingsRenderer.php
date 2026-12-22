<?php
/**
 * Settings renderer — small HTML helper shared by Settings tab/page methods.
 *
 * @package Devxpert_MCP
 * @subpackage Admin\Partials
 */

namespace Devxpert_MCP\Admin\Partials;

use Devxpert_MCP\Admin\Partials\ServerTabs\Sections;
use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless helpers for the four edit-page tabs.
 *
 * Constitution: singleton + private __construct + zero add_action/add_filter.
 */
class SettingsRenderer {

	/** @var SettingsRenderer|null */
	protected static $_instance = null;

	/**
	 * Return the singleton instance.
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
	 * Private constructor — use instance().
	 */
	private function __construct() {}

	/**
	 * Print a server's sections and, inside a section with more than one
	 * switchable tab, a second short row to choose between them.
	 *
	 * @since 0.5.0
	 * @param array<string, array{label: string, tabs: array<string, string>}> $sections  Output of Sections::group().
	 * @param string                                                           $current   Current tab slug.
	 * @param int                                                              $server_id Server row ID.
	 */
	public function render_section_nav( array $sections, string $current, int $server_id ): void {
		$active = Sections::key_for_tab( $sections, $current );

		printf( '<nav class="devxpert-sections" aria-label="%s"><ul>', esc_attr__( 'Server sections', 'devxpert-mcp' ) );
		foreach ( $sections as $key => $section ) {
			$this->render_link( $section['label'], (string) array_key_first( $section['tabs'] ), $server_id, $key === $active );
		}
		echo '</ul></nav>';

		$tabs = Sections::SETTINGS === $active ? array() : ( $sections[ $active ]['tabs'] ?? array() );
		if ( count( $tabs ) < 2 ) {
			return;
		}
		printf(
			'<nav class="devxpert-sections devxpert-sections--inner" aria-label="%s"><ul>',
			/* translators: %s: section name, such as Capabilities. */
			esc_attr( sprintf( __( 'Pages in %s', 'devxpert-mcp' ), $sections[ $active ]['label'] ) )
		);
		foreach ( $tabs as $slug => $label ) {
			$this->render_link( $label, (string) $slug, $server_id, $slug === $current );
		}
		echo '</ul></nav>';
	}

	/**
	 * Print one navigation link.
	 *
	 * @param string $label     Link text.
	 * @param string $tab       Tab slug it opens.
	 * @param int    $server_id Server row ID.
	 * @param bool   $is_active Whether it is the current page.
	 */
	private function render_link( string $label, string $tab, int $server_id, bool $is_active ): void {
		$url = add_query_arg(
			array(
				'page'   => AdminPageSlugs::PARENT,
				'action' => 'edit',
				'server' => $server_id,
				'tab'    => $tab,
			),
			admin_url( 'admin.php' )
		);
		printf(
			'<li><a class="devxpert-sections__link" href="%1$s"%2$s>%3$s</a></li>',
			esc_url( $url ),
			$is_active ? ' aria-current="page"' : '',
			esc_html( $label )
		);
	}
}
