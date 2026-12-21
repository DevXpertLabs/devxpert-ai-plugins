<?php
/**
 * Overview tab — read-only server info dashboard.
 *
 * TASK-33 enriches this to the full content shown in the reference plugin
 * screenshot: Server Name, Description, Source badge, Slug, Status toggle,
 * MCP API URL, Route Namespace, Route, Version, App Passwords notice, and
 * a Supported MCP Clients list.
 *
 * Adapted to F011 native shape per Clarifications Q1.
 *
 * @package    Devxpert_MCP
 * @subpackage Admin/Partials/ServerTabs
 * @since      0.0.6
 */

namespace Devxpert_MCP\Admin\Partials\ServerTabs;

use Devxpert_MCP\Admin\Partials\ServerTabs\Partials\TypeRequirementNotice;
use Devxpert_MCP\Includes\Database\MCPServer\Query;
use Devxpert_MCP\Includes\Database\MCPServer\ProtectedServers;
use Devxpert_MCP\Includes\Database\MCPServer\ServerTypes;
use Devxpert_MCP\Includes\Database\MCPServerMeta\Query as MCPServerMetaQuery;
use Devxpert_MCP\Includes\MCP\Controller as MCPController;
use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Overview tab — read-only server info dashboard + toggle-status button.
 *
 * @package    Devxpert_MCP
 * @subpackage Admin/Partials/ServerTabs
 * @since      0.0.6
 */
final class OverviewTab extends AbstractServerTab {


	/**
	 * Returns the tab slug.
	 *
	 * @since 0.0.6
	 * @return string
	 */
	public function slug(): string {
		return 'overview';
	}

	/**
	 * Returns the tab label.
	 *
	 * @since 0.0.6
	 * @return string
	 */
	public function label(): string {
		return __( 'Overview', 'devxpert-mcp' );
	}

	/**
	 * Priority slot — leftmost tab.
	 *
	 * @since 0.0.7
	 * @return int
	 */
	public function priority(): int {
		return 10;
	}

	/**
	 * Every server EXCEPT a Fleet one, where {@see FleetTab} stands in this
	 * slot instead and answers a different question — who may manage this
	 * site, rather than what this server is.
	 *
	 * The two tabs share the `overview` slug on purpose, so existing
	 * `&tab=overview` links and the first-tab fallback reach whichever one
	 * applies with no redirect and no special case. That only holds while
	 * exactly one of them is visible for a given server: keep this condition
	 * and `FleetTab::visible_for()` exact opposites.
	 *
	 * @since 0.4.6
	 * @param array<string, mixed> $server Server row data.
	 * @return bool
	 */
	public function visible_for( array $server ): bool {
		return ServerTypes::FLEET !== ( $server['server_type'] ?? '' );
	}

	/**
	 * Renders the read-only info dashboard.
	 *
	 * @since 0.0.6
	 * @param array $server Server row data.
	 * @return void
	 */
	protected function render_body( array $server ): void {
		echo '<div class="mcp-tab-panel">';
		TypeRequirementNotice::instance()->render( $server, 'overview' );
		$this->render_info_table( $server );
		$this->render_instructions_setting( $server );

		// The Application Passwords notice and the "Supported MCP Clients"
		// list that used to close this tab are gone. Both described the CONNECT
		// tab from a distance — one explained where credentials generated there
		// end up, the other listed the clients whose tabs are already on
		// screen — so the Overview tab ended on a summary of somewhere else,
		// below the settings it actually owns.
		echo '</div>';
	}

	/**
	 * Renders the server card: name and status, the MCP URL with a copy button,
	 * then the routing fields behind a disclosure.
	 *
	 * The URL is what an operator comes here to fetch and the status is what
	 * decides whether it works, so both lead. Source, slug, namespace, route
	 * and version are only needed when something is being debugged.
	 *
	 * @since 0.0.6
	 * @param array $server Server row data.
	 * @return void
	 */
	private function render_info_table( array $server ): void {
		$mcp_api_url = rest_url(
			trailingslashit( (string) $server['server_route_namespace'] ) . (string) $server['server_route']
		);

		$recommended = ProtectedServers::is_recommended( (string) $server['server_slug'] )
			? ' ' . ProtectedServers::recommended_badge()
			: '';

		echo '<div class="devxpert-overview">';

		printf(
			'<div class="devxpert-overview__row devxpert-overview__status"><h2 class="devxpert-overview__name">%1$s%2$s</h2>%3$s</div>',
			esc_html( (string) $server['server_name'] ),
			wp_kses_post( $recommended ),
			wp_kses_post( $this->render_status_control( $server ) )
		);

		if ( ! empty( $server['description'] ) ) {
			printf(
				'<div class="devxpert-overview__row"><p class="devxpert-overview__desc">%s</p></div>',
				esc_html( (string) $server['description'] )
			);
		}

		// `.copy-to-clipboard` + `data-field` is the shared handler in backend.js.
		printf(
			'<div class="devxpert-overview__row"><label class="devxpert-overview__label" for="devxpert-mcp-server-url">%1$s</label><div class="devxpert-overview__url"><input type="text" id="devxpert-mcp-server-url" value="%2$s" readonly /><button type="button" class="button copy-to-clipboard" data-field="devxpert-mcp-server-url">%3$s</button></div></div>',
			esc_html__( 'MCP API URL', 'devxpert-mcp' ),
			esc_url( $mcp_api_url ),
			esc_html__( 'Copy URL', 'devxpert-mcp' )
		);

		printf(
			'<details class="devxpert-overview__details"><summary>%s</summary><table class="form-table" role="presentation">',
			esc_html__( 'Technical details', 'devxpert-mcp' )
		);

		$this->render_row(
			__( 'Source', 'devxpert-mcp' ),
			$this->render_source_badge( (string) ( $server['registered_from'] ?? 'plugin' ) )
		);

		$this->render_row(
			__( 'Slug', 'devxpert-mcp' ),
			sprintf( '<code>%s</code>', esc_html( (string) $server['server_slug'] ) )
		);

		$this->render_row(
			__( 'Route Namespace', 'devxpert-mcp' ),
			sprintf( '<code>%s</code>', esc_html( (string) $server['server_route_namespace'] ) )
		);

		$this->render_row(
			__( 'Route', 'devxpert-mcp' ),
			sprintf( '<code>%s</code>', esc_html( (string) $server['server_route'] ) )
		);

		$this->render_row(
			__( 'Version', 'devxpert-mcp' ),
			sprintf( '<code>%s</code>', esc_html( (string) $server['server_version'] ) )
		);

		echo '</table></details></div>';
	}

	/**
	 * Renders a single info row (label + value). Value is expected to be
	 * pre-escaped HTML by the caller (badge/code/text).
	 *
	 * @since 0.0.6
	 * @param string $label Row label (i18n'd).
	 * @param string $value Row value (pre-escaped HTML).
	 * @return void
	 */
	private function render_row( string $label, string $value ): void {
		printf(
			'<tr><th scope="row">%1$s</th><td>%2$s</td></tr>',
			esc_html( $label ),
			wp_kses_post( $value )
		);
	}

	/**
	 * Renders the Source badge (Plugin | Database).
	 *
	 * @since 0.0.6
	 * @param string $registered_from Either 'plugin' or 'database'.
	 * @return string Pre-escaped HTML.
	 */
	private function render_source_badge( string $registered_from ): string {
		$is_database = 'database' === $registered_from;
		$label       = $is_database
			? __( 'Database', 'devxpert-mcp' )
			: __( 'Plugin', 'devxpert-mcp' );
		$css_class   = $is_database
			? 'devxpert-source-badge devxpert-source-database'
			: 'devxpert-source-badge devxpert-source-plugin';
		return sprintf(
			'<span class="%1$s">%2$s</span>',
			esc_attr( $css_class ),
			esc_html( $label )
		);
	}

	/**
	 * Renders the Status control — colored badge + Enable/Disable toggle link.
	 *
	 * @since 0.0.6
	 * @param array $server Server row data.
	 * @return string Pre-escaped HTML.
	 */
	private function render_status_control( array $server ): string {
		$is_enabled = ! empty( $server['is_enabled'] );

		$badge = sprintf(
			'<span class="devxpert-status-badge %1$s">%2$s</span>',
			$is_enabled ? 'devxpert-status-active' : 'devxpert-status-inactive',
			esc_html( $is_enabled ? __( 'Active', 'devxpert-mcp' ) : __( 'Inactive', 'devxpert-mcp' ) )
		);

		// redirect_to=edit tells Settings::handle_actions() to send the
		// user back to this edit page after the toggle, instead of the
		// server list — the toggle button is embedded on the edit page.
		$toggle_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'        => AdminPageSlugs::PARENT,
					'action'      => 'toggle_status',
					'server'      => (int) $server['id'],
					'redirect_to' => 'edit',
				),
				admin_url( 'admin.php' )
			),
			'devxpert_mcp_toggle_' . (int) $server['id']
		);

		$toggle_label = $is_enabled ? __( 'Disable', 'devxpert-mcp' ) : __( 'Enable', 'devxpert-mcp' );
		$button_class = $is_enabled ? 'button button-small' : 'button button-primary button-small';

		$toggle_link = sprintf(
			' <a href="%1$s" class="%2$s">%3$s</a>',
			esc_url( $toggle_url ),
			esc_attr( $button_class ),
			esc_html( $toggle_label )
		);

		return $badge . $toggle_link;
	}

	/**
	 * The per-server connect message: system default, or the operator's own.
	 *
	 * Two states on purpose. "System default" stores NOTHING — a saved copy of
	 * the default would freeze the wording as it read on the day it was saved
	 * and quietly stop tracking the plugin when that wording improves. Absence
	 * of the row IS the default, so there is nothing to go stale.
	 *
	 * The textarea is prefilled with what the server sends today, so "custom"
	 * starts from the real text rather than an empty box. It is
	 * `Controller::default_instructions_for()`, the same value the live path
	 * builds, so what an operator edits cannot differ from what they were
	 * getting.
	 *
	 * @since  0.3.6
	 * @param  array<string, mixed> $server Server row data.
	 * @return void
	 */
	private function render_instructions_setting( array $server ): void {
		$server_id = (int) ( $server['id'] ?? 0 );

		if ( $server_id <= 0 ) {
			return;
		}

		$row = Query::instance()->get_item( $server_id );

		if ( ! $row ) {
			return;
		}

		$default = MCPController::default_instructions_for( $row );
		$stored  = MCPServerMetaQuery::get_meta( $server_id, MCPController::INSTRUCTIONS_META_KEY );
		$custom  = null !== $stored && '' !== $stored;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag; the save itself verified its nonce.
		if ( ! empty( $_GET['devxpert_mcp_instructions_saved'] ) ) {
			printf(
				'<div class="notice notice-success inline"><p>%s</p></div>',
				esc_html__( 'Connect message saved. Already-connected AI clients keep the message they received; new connections get this one.', 'devxpert-mcp' )
			);
		}

		printf(
			'<form method="post" action="%s" class="devxpert-mcp-instructions">',
			esc_url(
				add_query_arg(
					array(
						'page'   => AdminPageSlugs::PARENT,
						'action' => 'save_instructions',
						'server' => $server_id,
					),
					admin_url( 'admin.php' )
				)
			)
		);
		wp_nonce_field(
			'devxpert_mcp_instructions_' . $server_id,
			'devxpert_mcp_instructions_nonce'
		);

		echo '<h3>' . esc_html__( 'Default server message', 'devxpert-mcp' ) . '</h3>';

		echo '<p class="description">';
		esc_html_e(
			'Sent to an AI client when it connects, after this server\'s description. It tells the client what kind of server this is and which tool to call first.',
			'devxpert-mcp'
		);
		echo '</p>';

		printf(
			'<p><label><input type="radio" name="instructions_mode" value="default" %1$s> <strong>%2$s</strong> %3$s</label></p>',
			checked( $custom, false, false ),
			esc_html__( 'System default', 'devxpert-mcp' ),
			esc_html__( '(recommended). Kept up to date by the plugin.', 'devxpert-mcp' )
		);

		printf(
			'<p><label><input type="radio" name="instructions_mode" value="custom" %1$s> <strong>%2$s</strong> %3$s</label></p>',
			checked( $custom, true, false ),
			esc_html__( 'Custom', 'devxpert-mcp' ),
			esc_html__( 'message of your own. It replaces the default, not your description.', 'devxpert-mcp' )
		);

		// Wrapped, and hidden server-side when System default is selected, so
		// the field is not there to read as "this is what will be sent" when it
		// is not. `backend.js` toggles it as the radios change; the `hidden`
		// attribute below is what makes the first paint correct without
		// waiting for script.
		//
		// With JavaScript off the field simply stays as rendered — and the save
		// handler reads the RADIO, never the textarea's visibility, so a
		// no-script operator can still switch to Custom and have it work.
		printf(
			'<div class="devxpert-mcp-instructions__custom"%s>',
			$custom ? '' : ' hidden'
		);

		printf(
			'<p><textarea name="instructions_custom" rows="7" class="large-text code" placeholder="%1$s">%2$s</textarea></p>',
			esc_attr__( 'Leave empty to use the system default.', 'devxpert-mcp' ),
			// Prefilled with the live default when nothing is stored, so
			// choosing Custom starts from what the server actually sends.
			esc_textarea( $custom ? (string) $stored : $default )
		);

		echo '<p class="description">';
		esc_html_e( 'Leaving this empty keeps the system default.', 'devxpert-mcp' );
		echo '</p>';

		echo '</div>';

		printf(
			'<p><button type="submit" class="button button-primary">%s</button></p>',
			esc_html__( 'Save connect message', 'devxpert-mcp' )
		);

		echo '</form>';
	}
}
