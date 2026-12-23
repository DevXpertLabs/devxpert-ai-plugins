<?php
/**
 * AI Connectors tab on the shared Devxpert Settings page.
 *
 * Registers the "AI Connectors" tab via the `devxpert_settings_tabs`
 * filter provided by `devxpert-co/main-menu` (vendored inside
 * `devxpert-mcp`), and wires ONE setting — the destructive
 * uninstall opt-in — onto the per-tab page slug returned by the
 * vendor's `SettingsPageRenderer::tab_page_slug()`. Vendor 0.0.13
 * scopes each tab's form to that same per-tab slug, so
 * `register_setting()`'s option_group MUST match. See mcp-manager's
 * `admin/Partials/SettingsMenu.php` for the reference implementation
 * of this pattern.
 *
 * Feature 003: this tab is NOT probe-guarded — the setting must be
 * visible + editable at all times regardless of who currently owns
 * the OAuth code (Q4 clarification, FR-013).
 *
 * @package    Devxpert_Pro
 * @subpackage Admin/Partials
 * @since      0.5.0
 */

namespace Devxpert_Pro\Admin\Partials;

defined( 'ABSPATH' ) || exit;

/**
 * The AI Connectors tab on the shared Devxpert Settings page.
 *
 * @since 0.5.0
 */
class SettingsMenu {

	/**
	 * Tab slug this plugin owns on the shared host Settings page.
	 * sanitize_key()-compliant.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const TAB_SLUG = 'pro';

	/**
	 * Registers the "AI Connectors" tab on the shared Devxpert Settings
	 * page. Hooked to the `devxpert_settings_tabs` filter provided by
	 * devxpert-co/main-menu.
	 *
	 * Priority 30 places this tab AFTER mcp-manager's MCP tab (priority
	 * 20) — natural order (MCP framework first, then per-plugin settings).
	 *
	 * @param array $tabs Tabs collected from previous filter calls.
	 * @return array
	 * @since 0.5.0
	 */
	public function register_tab( $tabs ): array {
		if ( ! is_array( $tabs ) ) {
			$tabs = array();
		}

		$tabs[] = array(
			'slug'     => self::TAB_SLUG,
			'label'    => __( 'Advanced features', 'devxpert-mcp' ),
			'priority' => 30,
		);

		return $tabs;
	}

	/**
	 * Registers settings sections + fields via the WordPress Settings
	 * API. Hooked to `admin_init`. Both `option_group` and `page` are
	 * the per-tab page slug that vendor 0.0.13's `TabbedPageRenderer`
	 * emits — options.php whitelists only registrations against that
	 * exact slug on save.
	 *
	 * The vendor package `devxpert-co/main-menu` is a hard-require of
	 * mcp-manager (which is `Requires Plugins:` of this plugin), so
	 * `SettingsPage` is guaranteed present at admin_init. A fall-through
	 * mirrors mcp-manager's pattern for the edge case where the
	 * vendor's `get_settings_renderer()` returns null.
	 *
	 * @return void
	 * @since 0.5.0
	 */
	public function register_settings(): void {
		if ( ! class_exists( '\\Devxpert_Main_Menu\\SettingsPage' ) ) {
			return; // Vendor absent — mcp-manager likely inactive; NOT a fatal.
		}

		$renderer  = \Devxpert_Main_Menu\SettingsPage::get_settings_renderer();
		$page_slug = $renderer
			? $renderer->tab_page_slug( self::TAB_SLUG )
			: \Devxpert_Main_Menu\SettingsPage::SETTINGS_SLUG . '-' . sanitize_key( self::TAB_SLUG );

		$option_group = $page_slug;

		// Feature 024: site-wide integration toggles, one settings section each,
		// driven by GlobalIntegrationRegistry rather than hardcoded here. Adding
		// the next globally-toggled integration is one `new GlobalIntegration()`
		// on the `devxpert_pro_global_integrations` filter and nothing in this
		// file (FR-009).
		//
		// n8n (Feature 013) is the only member today. Its option name is passed
		// through from the descriptor verbatim — `devxpert_n8n_enabled` is a
		// frozen public string per memory A3, so it is never derived from the
		// slug (FR-010). Effective visibility is still resolved through
		// N8nTab::is_enabled(), which now delegates to the registry and keeps
		// the D6 hybrid semantics (operator UI + developer override filter).
		//
		// Registered FIRST so integration sections render above "Uninstall
		// Settings" on the Pro tab — additive toggles before the destructive one.
		foreach ( \Devxpert_Pro\Includes\Integrations\GlobalIntegrationRegistry::instance()->get_integrations() as $integration ) {
			$slug       = $integration->get_slug();
			$section_id = 'devxpert_pro_' . str_replace( '-', '_', $slug ) . '_section';

			register_setting(
				$option_group,
				$integration->get_option(),
				array(
					'type'              => 'boolean',
					'sanitize_callback' => 'rest_sanitize_boolean',
					'default'           => $integration->get_default(),
				)
			);

			// The Beta badge is appended here rather than being baked into each
			// descriptor's title, so the badge markup lives in exactly one place.
			// WP's `do_settings_sections()` echoes the section title unescaped,
			// which is what lets the span through — the title itself is escaped
			// before concatenation.
			$section_title = esc_html( $integration->get_section_title() );
			if ( $integration->is_beta() ) {
				$section_title .= ' <span class="devxpert-pro-beta-badge" style="display: inline-block; padding: 2px 8px; margin-left: 8px; font-size: 11px; font-weight: 600; line-height: 1.4; color: #fff; background: #2271b1; border-radius: 10px; text-transform: uppercase; letter-spacing: 0.04em; vertical-align: middle;">' . esc_html__( 'Beta', 'devxpert-mcp' ) . '</span>';
			}

			add_settings_section(
				$section_id,
				$section_title,
				function () use ( $integration ): void {
					$this->render_section_intro( $integration );
				},
				$page_slug
			);

			add_settings_field(
				$integration->get_option(),
				$integration->get_field_label(),
				function () use ( $integration ): void {
					$this->render_toggle( $integration );
				},
				$page_slug,
				$section_id
			);
		}

		// Uninstall opt-in flag (FR-013). Rendered SECOND — destructive
		// setting, kept below the additive feature toggles.
		register_setting(
			$option_group,
			'devxpert_pro_uninstall_delete_data',
			array(
				'sanitize_callback' => array( $this, 'sanitize_uninstall_flag' ),
				'default'           => 0,
			)
		);

		add_settings_section(
			'devxpert_pro_uninstall_section',
			__( 'Uninstall Settings', 'devxpert-mcp' ),
			'__return_false',
			$page_slug
		);

		add_settings_field(
			'devxpert_pro_uninstall_delete_data',
			__( 'Delete all data on uninstall', 'devxpert-mcp' ),
			array( $this, 'render_uninstall_field' ),
			$page_slug,
			'devxpert_pro_uninstall_section'
		);
	}

	/**
	 * Sanitizes the uninstall opt-in checkbox. Returns 1 when checked,
	 * 0 when unchecked or absent (browsers don't send unchecked boxes).
	 *
	 * @param mixed $value Raw submitted value.
	 * @return int
	 * @since 0.5.0
	 */
	public function sanitize_uninstall_flag( $value ): int {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * Renders the "Delete all data on uninstall" checkbox field. Warning
	 * copy per FR-013.
	 *
	 * @return void
	 * @since 0.5.0
	 */
	public function render_uninstall_field(): void {
		$checked = (bool) get_option( 'devxpert_pro_uninstall_delete_data', 0 );
		printf(
			'<label><input type="checkbox" id="devxpert_pro_uninstall_delete_data" name="devxpert_pro_uninstall_delete_data" value="1" %s /> %s</label><p class="description"><span style="color: #d63638;">%s</span></p>',
			checked( $checked, true, false ),
			esc_html__( 'Delete all data on uninstall', 'devxpert-mcp' ),
			esc_html__( '⚠ Warning: When checked, uninstalling this plugin will permanently delete all custom database tables and plugin options. This cannot be undone.', 'devxpert-mcp' )
		);
	}

	/**
	 * Renders a global integration's section intro paragraph (Feature 024).
	 *
	 * Description-callback signature is `void ()` — WP calls it right after
	 * the section title and before the first settings field. For n8n this
	 * carries the Beta caveat, so operators know the feature is safe to try
	 * but not yet SLA-covered.
	 *
	 * @param \Devxpert_Pro\Includes\Integrations\GlobalIntegration $integration Descriptor.
	 * @return void
	 * @since 0.9.14
	 */
	public function render_section_intro( \Devxpert_Pro\Includes\Integrations\GlobalIntegration $integration ): void {
		$intro = $integration->get_section_intro();
		if ( '' === $intro ) {
			return;
		}

		printf(
			'<p class="description" style="max-width: 720px;">%s</p>',
			esc_html( $intro )
		);
	}

	/**
	 * Renders a global integration's enable checkbox (Feature 024).
	 *
	 * The description text is supplied by the descriptor rather than written
	 * here, because for n8n it is load-bearing rather than decorative
	 * (C8 / SEC-002): flipping the toggle off HIDES the tab and BLOCKS new
	 * token issuance but does NOT revoke previously-minted tokens. Without
	 * that sentence a rushed operator responding to an incident may leave up
	 * to 90 days of live tokens in the field believing "toggle off = feature
	 * off = tokens dead."
	 *
	 * Reads the option directly rather than through
	 * `GlobalIntegrationRegistry::is_enabled()` — this checkbox must show the
	 * operator's STORED choice, not the filtered result. A developer override
	 * via the integration's filter would otherwise render as a ticked box the
	 * operator cannot untick.
	 *
	 * @param \Devxpert_Pro\Includes\Integrations\GlobalIntegration $integration Descriptor.
	 * @return void
	 * @since 0.9.14
	 */
	public function render_toggle( \Devxpert_Pro\Includes\Integrations\GlobalIntegration $integration ): void {
		$option  = $integration->get_option();
		$checked = (bool) get_option( $option, $integration->get_default() );

		printf(
			'<label><input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s /> %3$s</label>',
			esc_attr( $option ),
			checked( $checked, true, false ),
			esc_html( $integration->get_toggle_label() )
		);

		$description = $integration->get_toggle_description();
		if ( '' !== $description ) {
			printf( '<p class="description">%s</p>', esc_html( $description ) );
		}
	}
}
