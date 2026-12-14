<?php
/**
 * "Activate Pro" switch.
 *
 * The Pro module (pro/) ships inside this plugin but only loads once an
 * administrator switches it on here. The state is the `zoctech_pro_active`
 * option, read by the main plugin file before it loads the module.
 *
 * A password check can be added later through the
 * `zoctech_pro_activation_allowed` filter (see handle_activate()).
 *
 * @package Zoctech_MCP_Manager
 */

namespace Zoctech_MCP_Manager\Admin\Partials;

use Zoctech_Main_Menu\SettingsPage;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Renders the Pro card on the Zoctech dashboard and handles its buttons.
 */
final class ProActivation {

	/** Option holding whether Pro is switched on. */
	public const OPTION = 'zoctech_pro_active';

	/** admin-post action names. */
	public const ACTION_ACTIVATE   = 'zoctech_pro_activate';
	public const ACTION_DEACTIVATE = 'zoctech_pro_deactivate';

	/** @var self|null */
	private static $instance = null;

	/**
	 * Singleton accessor.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Whether Pro is switched on.
	 */
	public static function is_active(): bool {
		return (bool) get_option( self::OPTION, false );
	}

	/**
	 * Card on the Zoctech dashboard (hooked to `zoctech_dashboard_after_cards`).
	 *
	 * @return void
	 */
	public function render_card(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$active = self::is_active();
		$action = $active ? self::ACTION_DEACTIVATE : self::ACTION_ACTIVATE;
		?>
		<div class="zoctech-dashboard__card zoctech-dashboard__card--pro">
			<h2>
				<?php esc_html_e( 'Zoctech Pro', 'zoctech-mcp-manager' ); ?>
				<?php if ( $active ) : ?>
					<span class="zoctech-pro-badge"><?php esc_html_e( 'Active', 'zoctech-mcp-manager' ); ?></span>
				<?php endif; ?>
			</h2>
			<p>
				<?php
				echo $active
					? esc_html__( 'Fleet, n8n, MCP embeds, membership access rules and the extra integration abilities are switched on.', 'zoctech-mcp-manager' )
					: esc_html__( 'Switch on Fleet, n8n, MCP embeds, membership access rules and the extra integration abilities.', 'zoctech-mcp-manager' );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
				<?php wp_nonce_field( $action ); ?>
				<?php
				/**
				 * Prints extra fields inside the Activate Pro form, for example a
				 * password field. Only fires while Pro is off.
				 */
				if ( ! $active ) {
					do_action( 'zoctech_pro_activation_form_fields' );
				}
				?>
				<button type="submit" class="button <?php echo $active ? '' : 'button-primary'; ?>">
					<?php echo $active ? esc_html__( 'Deactivate Pro', 'zoctech-mcp-manager' ) : esc_html__( 'Activate Pro', 'zoctech-mcp-manager' ); ?>
				</button>
			</form>
		</div>
		<?php
	}

	/**
	 * admin-post handler: switch Pro on.
	 *
	 * @return void
	 */
	public function handle_activate(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'zoctech-mcp-manager' ), 403 );
		}
		check_admin_referer( self::ACTION_ACTIVATE );

		/**
		 * Whether this activation request may switch Pro on.
		 *
		 * Return true to allow, false or a WP_Error to refuse. This is where a
		 * password check goes: read the submitted field from $_POST (printed
		 * through `zoctech_pro_activation_form_fields`) and compare it.
		 *
		 * @param bool|\WP_Error $allowed Default true.
		 */
		$allowed = apply_filters( 'zoctech_pro_activation_allowed', true );

		if ( true !== $allowed ) {
			$this->redirect( is_wp_error( $allowed ) ? 'pro_denied:' . $allowed->get_error_message() : 'pro_denied' );
		}

		// Load the module for this request so its tables are created now.
		require_once \ZOCTECH_MCP_MANAGER_PLUGIN_PATH . 'pro/zoctech-pro.php';
		if ( function_exists( '\Zoctech_Pro\zoctech_pro_activate' ) ) {
			\Zoctech_Pro\zoctech_pro_activate();
		}

		update_option( self::OPTION, 1, true );

		/** Fires after Pro is switched on. */
		do_action( 'zoctech_pro_activated' );

		$this->redirect( 'pro_activated' );
	}

	/**
	 * admin-post handler: switch Pro off. Its data stays in the database.
	 *
	 * @return void
	 */
	public function handle_deactivate(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'zoctech-mcp-manager' ), 403 );
		}
		check_admin_referer( self::ACTION_DEACTIVATE );

		if ( function_exists( '\Zoctech_Pro\zoctech_pro_deactivate' ) ) {
			\Zoctech_Pro\zoctech_pro_deactivate();
		}

		update_option( self::OPTION, 0, true );

		/** Fires after Pro is switched off. */
		do_action( 'zoctech_pro_deactivated' );

		$this->redirect( 'pro_deactivated' );
	}

	/**
	 * Show the result of the last switch on the dashboard.
	 *
	 * @return void
	 */
	public function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notice = isset( $_GET['zoctech_pro'] ) ? sanitize_text_field( wp_unslash( $_GET['zoctech_pro'] ) ) : '';
		if ( '' === $notice ) {
			return;
		}

		if ( 'pro_activated' === $notice ) {
			$class = 'notice-success';
			$text  = __( 'Zoctech Pro is active.', 'zoctech-mcp-manager' );
		} elseif ( 'pro_deactivated' === $notice ) {
			$class = 'notice-info';
			$text  = __( 'Zoctech Pro is switched off. Its settings and data are kept.', 'zoctech-mcp-manager' );
		} else {
			$class  = 'notice-error';
			$reason = 0 === strpos( $notice, 'pro_denied:' ) ? substr( $notice, strlen( 'pro_denied:' ) ) : '';
			$text   = '' !== $reason ? $reason : __( 'Zoctech Pro could not be activated.', 'zoctech-mcp-manager' );
		}

		printf( '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $text ) );
	}

	/**
	 * Back to the dashboard with a result flag.
	 *
	 * @param string $result Result flag.
	 * @return void
	 */
	private function redirect( string $result ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => SettingsPage::PARENT_SLUG,
					'zoctech_pro' => rawurlencode( $result ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
