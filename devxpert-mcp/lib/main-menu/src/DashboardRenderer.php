<?php

namespace Devxpert_Main_Menu;

/**
 * Renders the Devxpert parent menu landing page: a short introduction and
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
				'title' => __( 'Connect an AI assistant', 'devxpert-mcp' ),
				'text'  => __( 'A guided setup that links Claude, ChatGPT, Gemini, Grok or Cursor to this site in a few steps.', 'devxpert-mcp' ),
				'url'   => admin_url( 'admin.php?page=devxpert_mcp&quick-connect=1&step=1' ),
				'label' => __( 'Start setup', 'devxpert-mcp' ),
			),
			array(
				'title' => __( 'MCP servers', 'devxpert-mcp' ),
				'text'  => __( 'Create servers, choose which abilities each one exposes, and control who can use them.', 'devxpert-mcp' ),
				'url'   => admin_url( 'admin.php?page=devxpert_mcp' ),
				'label' => __( 'Manage servers', 'devxpert-mcp' ),
			),
			array(
				'title' => __( 'Settings', 'devxpert-mcp' ),
				'text'  => __( 'Site-wide options for MCP access, logging and data retention.', 'devxpert-mcp' ),
				'url'   => admin_url( 'admin.php?page=' . SettingsPage::SETTINGS_SLUG ),
				'label' => __( 'Open settings', 'devxpert-mcp' ),
			),
		);
		?>
		<div class="wrap devxpert-dashboard">
			<style>
				.devxpert-dashboard__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-top: 20px; max-width: 1100px; }
				.devxpert-dashboard__card { background: #fff; border: 1px solid #dcdcde; border-radius: 4px; padding: 20px; display: flex; flex-direction: column; }
				.devxpert-dashboard__card h2 { margin: 0 0 8px; font-size: 16px; }
				.devxpert-dashboard__card p { margin: 0 0 16px; color: #50575e; flex: 1; }
				.devxpert-dashboard__card .button { align-self: flex-start; }
				.devxpert-dashboard__card--pro { border-color: #2271b1; }
				.devxpert-pro-badge { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 10px; background: #00a32a; color: #fff; font-size: 11px; font-weight: 600; vertical-align: middle; }
			</style>
			<h1><?php esc_html_e( 'Devxpert', 'devxpert-mcp' ); ?></h1>
			<p><?php esc_html_e( 'Connect AI assistants to this WordPress site over MCP, and decide exactly what they can see and do.', 'devxpert-mcp' ); ?></p>
			<div class="devxpert-dashboard__grid">
				<?php foreach ( $cards as $card ) : ?>
					<div class="devxpert-dashboard__card">
						<h2><?php echo esc_html( $card['title'] ); ?></h2>
						<p><?php echo esc_html( $card['text'] ); ?></p>
						<a class="button button-primary" href="<?php echo esc_url( $card['url'] ); ?>"><?php echo esc_html( $card['label'] ); ?></a>
					</div>
				<?php endforeach; ?>
				<?php
				/**
				 * Prints extra cards at the end of the dashboard grid.
				 */
				do_action( 'devxpert_dashboard_after_cards' );
				?>
			</div>
		</div>
		<?php
	}
}
