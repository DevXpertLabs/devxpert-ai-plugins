<?php

namespace Zoctech_Main_Menu;

/**
 * Renders the Zoctech parent menu landing page: a short introduction and
 * shortcuts to the screens people use most. Uses WordPress's own admin
 * styles only, with no external fonts or images.
 */
class DashboardRenderer {

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$cards = array(
			array(
				'title' => __( 'Connect an AI assistant', 'zoctech' ),
				'text'  => __( 'A guided setup that links Claude, ChatGPT, Gemini, Grok or Cursor to this site in a few steps.', 'zoctech' ),
				'url'   => admin_url( 'admin.php?page=zoctech_mcp_manager&quick-connect=1&step=1' ),
				'label' => __( 'Start setup', 'zoctech' ),
			),
			array(
				'title' => __( 'MCP servers', 'zoctech' ),
				'text'  => __( 'Create servers, choose which abilities each one exposes, and control who can use them.', 'zoctech' ),
				'url'   => admin_url( 'admin.php?page=zoctech_mcp_manager' ),
				'label' => __( 'Manage servers', 'zoctech' ),
			),
			array(
				'title' => __( 'Settings', 'zoctech' ),
				'text'  => __( 'Site-wide options for MCP access, logging and data retention.', 'zoctech' ),
				'url'   => admin_url( 'admin.php?page=' . SettingsPage::SETTINGS_SLUG ),
				'label' => __( 'Open settings', 'zoctech' ),
			),
		);
		?>
		<div class="wrap zoctech-dashboard">
			<style>
				.zoctech-dashboard__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-top: 20px; max-width: 1100px; }
				.zoctech-dashboard__card { background: #fff; border: 1px solid #dcdcde; border-radius: 4px; padding: 20px; display: flex; flex-direction: column; }
				.zoctech-dashboard__card h2 { margin: 0 0 8px; font-size: 16px; }
				.zoctech-dashboard__card p { margin: 0 0 16px; color: #50575e; flex: 1; }
				.zoctech-dashboard__card .button { align-self: flex-start; }
				.zoctech-dashboard__card--pro { border-color: #2271b1; }
				.zoctech-pro-badge { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 10px; background: #00a32a; color: #fff; font-size: 11px; font-weight: 600; vertical-align: middle; }
			</style>
			<h1><?php esc_html_e( 'Zoctech', 'zoctech' ); ?></h1>
			<p><?php esc_html_e( 'Connect AI assistants to this WordPress site over MCP, and decide exactly what they can see and do.', 'zoctech' ); ?></p>
			<div class="zoctech-dashboard__grid">
				<?php foreach ( $cards as $card ) : ?>
					<div class="zoctech-dashboard__card">
						<h2><?php echo esc_html( $card['title'] ); ?></h2>
						<p><?php echo esc_html( $card['text'] ); ?></p>
						<a class="button button-primary" href="<?php echo esc_url( $card['url'] ); ?>"><?php echo esc_html( $card['label'] ); ?></a>
					</div>
				<?php endforeach; ?>
				<?php
				/**
				 * Prints extra cards at the end of the dashboard grid.
				 */
				do_action( 'zoctech_dashboard_after_cards' );
				?>
			</div>
		</div>
		<?php
	}
}
