<?php
/**
 * Access Control tab — three-section renderer.
 *
 * F015 shipped as a thin delegate to `public/Renderers/AccessControlBlock.php`
 * (the vendor wpb-access-control React panel).
 *
 * F030 extends the tab with two ADDITIONAL sections below the vendor panel,
 * separated by <hr>:
 *
 *   1. Permission override form — a single checkbox that toggles
 *      `override_abilities_permission` on the server row. When ON, every
 *      ability exposed to this server via `wp_devxpert_mcp_server_abilities`
 *      has its `permission_callback` swapped for `__return_true` at
 *      ability-call time by `PermissionOverrideProcessor`. Gated by 6
 *      defensive layers documented in DEC-F030-PERMISSION-CALLBACK-OPERATOR-
 *      OPT-IN-BYPASS.
 *   2. AbilitiesManagerPromoCard — recommends the sibling
 *      `devxpert-abilities-manager` plugin for fine-grained per-ability
 *      access-control rules; includes a "Prefer to use code?" <details>
 *      block documenting the WP core filter (`wp_register_ability_args`,
 *      P999999) for developers who don't want the sibling plugin.
 *
 * @package    Devxpert_MCP
 * @subpackage Admin/Partials/ServerTabs
 * @since      0.0.6
 */

namespace Devxpert_MCP\Admin\Partials\ServerTabs;

use Devxpert_MCP\Admin\Partials\ServerTabs\Partials\AbilitiesManagerPromoCard;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Access Control tab — vendor React panel + F030 override form + promo card.
 *
 * @package    Devxpert_MCP
 * @subpackage Admin/Partials/ServerTabs
 * @since      0.0.6
 */
final class AccessControlTab extends AbstractServerTab {

	/**
	 * The tab's URL slug.
	 *
	 * @since 0.0.6
	 * @return string
	 */
	public function slug(): string {
		return 'access-control';
	}

	/**
	 * The tab's operator-visible label.
	 *
	 * @since 0.0.6
	 * @return string
	 */
	public function label(): string {
		return __( 'Access Control', 'devxpert-mcp' );
	}

	/**
	 * Priority slot.
	 *
	 * @since 0.0.7
	 * @return int
	 */
	public function priority(): int {
		return 70;
	}

	/**
	 * Renders the three sections: vendor React panel, F030 permission-override
	 * form, F030 abilities-manager promo card.
	 *
	 * @since 0.0.6
	 * @param array $server Server row data (from Row::to_array()).
	 * @return void
	 */
	protected function render_body( array $server ): void {
		// F042 — Explain the default admin-only policy above the vendor panel.
		$this->render_default_policy_notice();

		// Section 1 — vendor wpb-access-control React panel (unchanged).
		\Devxpert_MCP\Public\Renderers\AccessControlBlock::instance()->render(
			(int) $server['id'],
			array(
				'context'           => 'admin',
				'cap'               => 'manage_options',
				'submit_target_url' => $this->server_edit_url( $server, 'access-control' ),
				'nonce_action'      => 'devxpert_mcp_server_' . (int) $server['id'],
			)
		);

		// F030 — save notice.
		$this->render_save_notice();

		// F030 — Permission Override section: one header + one form (toggle +
		// nested promo callout + footer) + a sibling <details> code block.
		echo '<hr class="devxpert-mcp-pom__sep">';
		echo '<div class="devxpert-mcp-pom">';
		$this->render_pom_header();
		$this->render_permission_override_form( $server );
		AbilitiesManagerPromoCard::instance()->render_code_details();
		echo '</div>';
	}

	/**
	 * F042 — Info banner explaining the runtime-filter default policy.
	 *
	 * Enforced by {@see TransportPermissionDefault::filter_default_capability}
	 * on `mcp_adapter_default_transport_permission_user_capability` — no DB
	 * rules are seeded, and this banner describes the plugin's plugin-wide
	 * policy, not per-server state.
	 *
	 * @return void
	 */
	private function render_default_policy_notice(): void {
		echo '<div class="notice notice-info inline"><p>';
		esc_html_e( 'Only administrators can reach this server until you add an access rule below.', 'devxpert-mcp' );
		echo '</p></div>';
	}

	/**
	 * Render the shared header (icon + H2 + intro paragraph) that sits
	 * outside the main card.
	 *
	 * @return void
	 */
	private function render_pom_header(): void {
		echo '<div class="devxpert-mcp-pom__header">';
		echo '<h2 class="devxpert-mcp-pom__title">' . esc_html__( 'Permission Override', 'devxpert-mcp' ) . '</h2>';
		echo '</div>';
		echo '<p class="devxpert-mcp-pom__intro">';
		printf(
			/* translators: 1: <code>permission_callback</code>, 2: <code>permission_callback</code>. */
			esc_html__( 'Control how MCP requests to this server evaluate each ability’s %1$s — either flip the coarse per-server override below, or install the Devxpert Abilities Manager for a UI that edits every ability’s %2$s individually.', 'devxpert-mcp' ),
			'<code>permission_callback</code>',
			'<code>permission_callback</code>'
		);
		echo '</p>';
	}

	/**
	 * Render the success notice when the operator has just saved the override
	 * toggle. The `devxpert_mcp_permission_saved=1` query flag is set
	 * by the redirect in `Settings::handle_save_permission_override()`.
	 *
	 * The flag only gates a static translated string — no user-supplied text
	 * is echoed from the GET param, so no XSS concern.
	 *
	 * @return void
	 */
	private function render_save_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag, no state mutation.
		if ( empty( $_GET['devxpert_mcp_permission_saved'] ) ) {
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>';
		esc_html_e( 'Permission override setting saved.', 'devxpert-mcp' );
		echo '</p></div>';
	}

	/**
	 * Render the F030 permission-override form section.
	 *
	 * Structure per spec FR-003 / FR-005 / FR-016 / FR-017:
	 * - Optional warning banner when the flag is currently ON (FR-016).
	 * - Explanatory paragraph.
	 * - Form with per-server nonce + hidden action + hidden server_id +
	 *   labelled checkbox + submit button.
	 * - Inline <script> firing native confirm() when the form is submitted
	 *   with the checkbox checked (FR-017). CRITICAL: dynamic values (server
	 *   name) are interpolated via `wp_json_encode()` — never `esc_html()`
	 *   / `esc_attr()` for JS string context (SEC-030-001 remediation).
	 *
	 * @param array $server Server row data.
	 * @return void
	 */
	private function render_permission_override_form( array $server ): void {
		$server_id    = (int) $server['id'];
		$server_name  = (string) ( $server['server_name'] ?? '' );
		$is_on        = 1 === (int) ( $server['override_abilities_permission'] ?? 0 );
		$nonce_action = 'devxpert_mcp_permission_override_' . $server_id;
		$nonce_field  = 'devxpert_mcp_permission_override_nonce';
		$form_action  = add_query_arg(
			array(
				'page'   => \Devxpert_MCP\Includes\Utilities\AdminPageSlugs::PARENT,
				'action' => 'save_permission_override',
				'server' => $server_id,
			),
			admin_url( 'admin.php' )
		);
		$form_id      = 'devxpert-mcp-permission-override-form-' . $server_id;
		$checkbox_id  = 'devxpert-mcp-permission-override-checkbox-' . $server_id;
		$confirm_msg  = sprintf(
			/* translators: %s: MCP server name. */
			__( 'Enable Ability Permission Override for the MCP server "%s"? Every ability exposed to this server will bypass its own permission_callback for MCP requests to this server.', 'devxpert-mcp' ),
			$server_name
		);

		printf(
			'<form method="post" id="%1$s" action="%2$s" class="devxpert-mcp-pom__card">',
			esc_attr( $form_id ),
			esc_url( $form_action )
		);
		wp_nonce_field( $nonce_action, $nonce_field );

		// Section head — H3 + priority badge, matching reference layout.
		echo '<div class="devxpert-mcp-pom__section-head">';
		echo '<h3>' . esc_html__( 'Per-server override toggle', 'devxpert-mcp' ) . '</h3>';
		echo '<span class="devxpert-mcp-pom__badge">' . esc_html__( 'priority 999999', 'devxpert-mcp' ) . '</span>';
		echo '</div>';

		// Description paragraph, with inline <code> for keywords.
		echo '<p>';
		printf(
			/* translators: 1: <code>true</code>, 2: <code>permission_callback</code>. */
			esc_html__( 'When checked, every ability exposed to this MCP server (via the Abilities tab) will always return %1$s from its %2$s for MCP requests routed to this server. Site-wide callers (WP admin, other REST namespaces, WP-CLI) are unaffected. Overrides any prior per-ability access-control decision.', 'devxpert-mcp' ),
			'<code>true</code>',
			'<code>permission_callback</code>'
		);
		echo '</p>';

		// Persistent warning banner when the flag is currently ON (FR-016).
		if ( $is_on ) {
			echo '<div class="notice notice-warning inline"><p>';
			printf(
				/* translators: %s: MCP server name. */
				esc_html__( 'Permission override is currently ON for "%s". Every ability exposed to this server bypasses its own permission_callback for MCP requests to this server. This SUPERSEDES access-control rules configured above and any per-ability access rules configured by other plugins.', 'devxpert-mcp' ),
				esc_html( $server_name )
			);
			echo '</p></div>';
		}

		// Toggle row — checkbox inset with title + secondary status text.
		$subtitle = $is_on
			? __( 'Enabled — ALL exposed abilities allowed for MCP requests to this server.', 'devxpert-mcp' )
			: __( 'Disabled — per-ability access control applies.', 'devxpert-mcp' );

		echo '<div class="devxpert-mcp-pom__toggle-row">';
		printf(
			'<input type="checkbox" id="%1$s" name="override_abilities_permission" value="1"%2$s>',
			esc_attr( $checkbox_id ),
			checked( $is_on, true, false )
		);
		printf( '<label for="%s" class="devxpert-mcp-pom__toggle-label">', esc_attr( $checkbox_id ) );
		echo '<span class="devxpert-mcp-pom__toggle-title">' . esc_html__( 'Override abilities permission_callback for this MCP server', 'devxpert-mcp' ) . '</span>';
		echo '<span class="devxpert-mcp-pom__toggle-sub">' . esc_html( $subtitle ) . '</span>';
		echo '</label>';
		echo '</div>';


		// Footer — Save button LEFT, helper text RIGHT (aligned per reference).
		echo '<div class="devxpert-mcp-pom__footer">';
		submit_button( __( 'Save Permission Override', 'devxpert-mcp' ), 'primary', 'submit', false );
		echo '<span class="devxpert-mcp-pom__footer-help">' . esc_html__( 'Changes apply only to this server’s MCP route.', 'devxpert-mcp' ) . '</span>';
		echo '</div>';

		echo '</form>';

		// FR-017 + SEC-030-001 remediation — inline confirm() prompt. Dynamic
		// values MUST be JSON-encoded (NOT esc_html / esc_attr) for JS-string
		// context; esc_html would leave `'`/`"` un-escaped for JS parsers,
		// producing broken JS or stored XSS by an admin who set a hostile
		// server_name.
		printf(
			'<script>document.getElementById(%1$s).addEventListener("submit", function (event) { if (this.elements["override_abilities_permission"] && this.elements["override_abilities_permission"].checked) { if (!window.confirm(%2$s)) { event.preventDefault(); } } });</script>',
			wp_json_encode( $form_id ),
			wp_json_encode( $confirm_msg )
		);
	}
}
