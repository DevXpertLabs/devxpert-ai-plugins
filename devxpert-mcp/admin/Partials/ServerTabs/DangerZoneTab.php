<?php
/**
 * Danger Zone tab — server deletion form.
 *
 * Feature 013 — visible only when $server['registered_from'] === 'database'.
 * Port from reference plugin lines 2524-2592.
 *
 * @package    Devxpert_MCP
 * @subpackage Admin/Partials/ServerTabs
 * @since      0.0.6
 */

namespace Devxpert_MCP\Admin\Partials\ServerTabs;

use Devxpert_MCP\Includes\Database\MCPServer\ProtectedServers;
use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * The Danger Zone tab. DB-only visibility.
 *
 * @package    Devxpert_MCP
 * @subpackage Admin/Partials/ServerTabs
 * @since      0.0.6
 */
final class DangerZoneTab extends AbstractServerTab {

	/**
	 * Returns the tab slug.
	 *
	 * @since 0.0.6
	 * @return string
	 */
	public function slug(): string {
		return 'danger-zone';
	}

	/**
	 * Returns the tab label.
	 *
	 * @since 0.0.6
	 * @return string
	 */
	public function label(): string {
		return __( 'Delete server', 'devxpert-mcp' );
	}

	/**
	 * Priority slot — rightmost tab.
	 *
	 * @since 0.0.7
	 * @return int
	 */
	public function priority(): int {
		return 100;
	}

	/**
	 * Visible only for operator-created, database-registered servers.
	 *
	 * F088 — plugin-managed rows (DefaultServerSeeder) are excluded even
	 * though the Devxpert one is `registered_from = 'database'`: the seeder
	 * re-asserts its managed columns on every admin request, so edits here
	 * would silently revert.
	 *
	 * @since 0.0.6
	 * @param array $server Server row data.
	 * @return bool
	 */
	public function visible_for( array $server ): bool {
		return 'database' === ( $server['registered_from'] ?? '' )
			&& ! ProtectedServers::is_protected_server( $server );
	}

	/**
	 * Renders the delete-with-confirmation form.
	 *
	 * @since 0.0.6
	 * @param array $server Server row data.
	 * @return void
	 */
	protected function render_body( array $server ): void {
		$post_url = add_query_arg(
			array(
				'page'   => AdminPageSlugs::PARENT,
				'action' => 'delete',
				'server' => (int) $server['id'],
			),
			admin_url( 'admin.php' )
		);

		printf(
			'<section class="devxpert-panel devxpert-panel--danger"><h2>%s</h2>',
			esc_html__( 'Delete this server', 'devxpert-mcp' )
		);
		printf(
			'<p><strong>%s</strong> %s</p>',
			esc_html__( 'This action cannot be undone.', 'devxpert-mcp' ),
			esc_html__( 'Deleting this server removes the server, its command-line login history and its Claude connector setup. Application passwords created for it keep working until you revoke them in your profile.', 'devxpert-mcp' )
		);

		$this->open_form( $server, 'delete', $post_url );
		$this->nonce_field( $server, 'devxpert_mcp_delete_' . (int) $server['id'] );

		// data-devxpert-confirm attribute is picked up by src/js/backend.js.
		printf(
			'<p><label><input type="checkbox" name="confirm_delete" value="1" required /> %s</label></p>',
			esc_html__( 'Yes, I understand this is permanent.', 'devxpert-mcp' )
		);
		printf(
			'<p><button type="submit" class="button button-primary devxpert-btn-danger" data-devxpert-confirm="%s">%s</button></p>',
			esc_attr__( 'Delete this server? This action cannot be undone.', 'devxpert-mcp' ),
			esc_html__( 'Delete server', 'devxpert-mcp' )
		);

		echo '</form></section>';
	}
}
