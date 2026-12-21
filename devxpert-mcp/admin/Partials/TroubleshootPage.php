<?php
/**
 * Feature 101 — connection troubleshooter admin page.
 *
 * Registers a submenu under the shared Devxpert parent and renders a shell
 * the bundle fills in. Nothing runs on page load: the checks make outbound
 * HTTP requests, so the operator presses a button.
 *
 * @package    Devxpert_MCP
 * @subpackage Admin\Partials
 */

declare( strict_types = 1 );

namespace Devxpert_MCP\Admin\Partials;

use Devxpert_Main_Menu\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * The Troubleshoot screen. Hook wiring lives in Main.php per A1.
 */
final class TroubleshootPage {

	/** `?page=` slug for this screen. */
	public const PAGE_SLUG = 'devxpert_mcp_troubleshoot';

	/** Script handle and localized object name stem. */
	private const HANDLE = 'devxpert-mcp-troubleshoot';

	/** DOM id the results render into. */
	private const ROOT_ID = 'devxpert-mcp-troubleshoot-root';

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Private — wiring lives in Main::define_admin_hooks() per A1. */
	private function __construct() {}

	/**
	 * Register the submenu.
	 *
	 * Position 10, after Logs (8) and Clients (9): an operator reaches for
	 * diagnostics next to the record of what happened, and both are things you
	 * open when something is already wrong.
	 *
	 * Was 9 until F104 took that slot. Moved rather than left to collide:
	 * `add_submenu_page()` resolves a duplicate position by splicing, so the
	 * resulting order would have depended on which screen happened to register
	 * first — stable today and silently reversible by any later change to hook
	 * ordering.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_submenu_page(
			SettingsPage::PARENT_SLUG,
			__( 'Troubleshoot', 'devxpert-mcp' ),
			__( 'Troubleshoot', 'devxpert-mcp' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' ),
			10
		);
	}

	/**
	 * Enqueue the bundle on this screen only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ): void {
		if ( false === strpos( (string) $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}

		// Boot constants, never a path guessed from __DIR__. Guessing is how
		// the activity-log screen shipped broken in 0.4.4 — see the note on
		// ActivityLogPage::enqueue_bundle(). Absent constants mean the plugin
		// is not booted, in which case there is nothing to enqueue.
		if ( ! defined( 'DEVXPERT_MCP_PLUGIN_PATH' ) || ! defined( 'DEVXPERT_MCP_PLUGIN_URL' ) ) {
			return;
		}

		$base     = \DEVXPERT_MCP_PLUGIN_URL;
		$dir      = \DEVXPERT_MCP_PLUGIN_PATH;
		$manifest = $dir . 'build/js/troubleshoot.asset.php';

		// No hand-written dependency fallback: webpack decides this bundle's
		// externals at build time, so any array written here is wrong the
		// moment the bundle changes (B77). A missing manifest means an
		// incomplete install — bail rather than enqueue with guesses.
		if ( ! file_exists( $manifest ) ) {
			return;
		}

		$asset = include $manifest;

		if ( ! is_array( $asset ) || ! isset( $asset['dependencies'], $asset['version'] ) || ! is_array( $asset['dependencies'] ) ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			$base . 'build/js/troubleshoot.js',
			$asset['dependencies'],
			(string) $asset['version'],
			true
		);

		if ( file_exists( $dir . 'build/js/troubleshoot.css' ) ) {
			wp_enqueue_style( self::HANDLE, $base . 'build/js/troubleshoot.css', array(), (string) $asset['version'] );
		}

		wp_set_script_translations( self::HANDLE, 'devxpert-mcp' );

		wp_localize_script(
			self::HANDLE,
			'devxpertMcpTroubleshoot',
			array(
				'root'   => esc_url_raw( rest_url( 'devxpert-mcp/v1/troubleshoot/run' ) ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'rootId' => self::ROOT_ID,
			)
		);
	}

	/**
	 * Render the page shell.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		AppShell::instance()->open( AppShell::TROUBLESHOOT );
		?>
		<div class="wrap devxpert-mcp-troubleshoot">
			<h1><?php esc_html_e( 'Troubleshoot the connection', 'devxpert-mcp' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Run these when an AI client cannot connect. They probe this site the way a client does and point at what to fix.', 'devxpert-mcp' ); ?>
			</p>

			<p>
				<button type="button" class="button button-primary" id="devxpert-mcp-troubleshoot-run">
					<?php esc_html_e( 'Run checks', 'devxpert-mcp' ); ?>
				</button>
			</p>

			<div id="<?php echo esc_attr( self::ROOT_ID ); ?>"></div>

			<noscript>
				<p class="description">
					<?php esc_html_e( 'These checks need JavaScript — they run on demand rather than on page load, because each one makes an outbound HTTP request.', 'devxpert-mcp' ); ?>
				</p>
			</noscript>
		</div>
		<?php
		AppShell::instance()->close();
	}
}
