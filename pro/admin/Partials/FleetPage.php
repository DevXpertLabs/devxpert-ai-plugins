<?php
/**
 * Devxpert → Fleet — the sites this one manages.
 *
 * A menu rather than a per-server tab: the roster belongs to the hub, not to
 * any one MCP server row, and it has to be reachable whether or not the
 * operator is looking at a server.
 *
 * Plain Settings-API markup, no React. The screen is a table and two fields;
 * a bundle would add a build entry, an asset manifest and a mount point to
 * something that does not need any of them.
 *
 * @package    Devxpert_Pro
 * @subpackage Admin\Partials
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Admin\Partials;

use Devxpert_Pro\Includes\Fleet\Fleet;
use Devxpert_Pro\Includes\Fleet\Job;
use Devxpert_Pro\Includes\Fleet\Pairing;
use Devxpert_Pro\Includes\Fleet\Risk;
use Devxpert_Pro\Includes\Fleet\Roster;
use Devxpert_Pro\Includes\Fleet\Secret_Envelope;

defined( 'ABSPATH' ) || exit;

final class FleetPage {

	/**
	 * Singleton instance.
	 *
	 * @since 0.11.0
	 * @var   self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @since 0.11.0
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor — plugin-wide singleton convention.
	 */
	private function __construct() {}

	/**
	 * Add the submenu under the shared Devxpert parent.
	 *
	 * @since 0.11.0
	 */
	public function register_menu(): void {
		if ( ! Fleet::is_enabled() || ! function_exists( 'add_submenu_page' ) ) {
			return;
		}

		add_submenu_page(
			'devxpert',
			__( 'Fleet', 'devxpert-pro' ),
			__( 'Fleet', 'devxpert-pro' ),
			'manage_options',
			Fleet::PAGE_SLUG,
			array( $this, 'render' ),
			4
		);
	}

	/**
	 * Handle the connect and remove actions. Hooked on `admin_init`.
	 *
	 * Connect is POST because the security ID is secret-bearing until it is
	 * redeemed, and a GET would write it into browser history and the access
	 * log.
	 *
	 * @since 0.11.0
	 */
	public function handle_actions(): void {
		if ( ! isset( $_GET['page'] ) || Fleet::PAGE_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$action = isset( $_REQUEST['fleet_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['fleet_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $action ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'devxpert-pro' ) );
		}

		if ( 'connect' === $action ) {
			check_admin_referer( 'devxpert_pro_fleet_connect' );

			$result = Pairing::connect(
				isset( $_POST['site_url'] ) ? sanitize_text_field( wp_unslash( $_POST['site_url'] ) ) : '',
				isset( $_POST['security_id'] ) ? sanitize_text_field( wp_unslash( $_POST['security_id'] ) ) : ''
			);

			$this->redirect(
				is_wp_error( $result ) ? 'error' : 'connected',
				is_wp_error( $result ) ? $result->get_error_message() : ''
			);
		}

		if ( 'cancel_job' === $action ) {
			$key = isset( $_GET['job'] ) ? sanitize_key( wp_unslash( $_GET['job'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'devxpert_pro_fleet_cancel_job_' . $key );

			$job = Job::find( $key );

			if ( is_wp_error( $job ) ) {
				$this->redirect( 'error', $job->get_error_message() );
			}

			$job->cancel();
			$this->redirect( 'job_cancelled', '' );
		}

		if ( 'remove' === $action ) {
			$key = isset( $_GET['site'] ) ? sanitize_key( wp_unslash( $_GET['site'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'devxpert_pro_fleet_remove_' . $key );

			Roster::remove( $key );
			$this->redirect( 'removed', '' );
		}
	}

	/**
	 * Render the page.
	 *
	 * @since 0.11.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div class="wrap">';
		printf( '<h1>%s</h1>', esc_html__( 'Fleet', 'devxpert-pro' ) );

		$this->render_notice();
		$this->render_key_warning();
		$this->render_connect_form();
		$this->render_sites();
		$this->render_jobs();

		echo '</div>';
	}

	/**
	 * The result of the last action.
	 *
	 * Failures carry their own reason: connecting fails differently every
	 * time — a wrong ID, a site that is unreachable, Fleet access switched
	 * off there — and the useful half is always the specific part.
	 *
	 * @since 0.11.0
	 */
	private function render_notice(): void {
		$notice = isset( $_GET['fleet_notice'] ) ? sanitize_key( wp_unslash( $_GET['fleet_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $notice ) {
			return;
		}

		$detail = isset( $_GET['fleet_detail'] ) ? sanitize_text_field( wp_unslash( $_GET['fleet_detail'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$map = array(
			'connected'     => array( 'success', __( 'Site connected. It can now be managed from here.', 'devxpert-pro' ) ),
			'removed'       => array( 'success', __( 'Site removed from this fleet. Its owner can also remove this hub on their own Fleet screen.', 'devxpert-pro' ) ),
			'error'         => array( 'error', __( 'Could not connect that site.', 'devxpert-pro' ) ),
			'job_cancelled' => array( 'success', __( 'Request cancelled. Nothing further will be sent — sites it had already finished keep the change.', 'devxpert-pro' ) ),
		);

		if ( ! isset( $map[ $notice ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $map[ $notice ][0] ),
			esc_html( trim( $map[ $notice ][1] . ' ' . $detail ) )
		);
	}

	/**
	 * Say plainly when private keys are stored unencrypted.
	 *
	 * This hub holds live authority over other people's websites. An
	 * operator should learn that it is sitting in the database in the clear
	 * from this screen, not from an incident.
	 *
	 * @since 0.11.0
	 */
	private function render_key_warning(): void {
		if ( Secret_Envelope::has_key() || empty( Roster::all() ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p><code>%3$s</code></p></div>',
			esc_html__( 'Connection keys are stored unencrypted.', 'devxpert-pro' ),
			esc_html__( 'Add this line to wp-config.php and reconnect each site. Until you do, anyone who obtains a copy of this database can manage every site below.', 'devxpert-pro' ),
			esc_html( "define( '" . Secret_Envelope::KEY_CONSTANT . "', '" . base64_encode( random_bytes( 32 ) ) . "' ); // phpcs:ignore" ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Generating a key for the operator to copy.
		);
	}

	/**
	 * The connect form.
	 *
	 * @since 0.11.0
	 */
	private function render_connect_form(): void {
		printf( '<h2>%s</h2>', esc_html__( 'Connect a site', 'devxpert-pro' ) );
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'On the site you want to manage, go to MCP → Servers → Fleet, switch Fleet access on, and copy its security ID.', 'devxpert-pro' )
		);

		echo '<form method="post">';
		wp_nonce_field( 'devxpert_pro_fleet_connect' );
		echo '<input type="hidden" name="fleet_action" value="connect" />';
		echo '<table class="form-table" role="presentation"><tbody>';

		printf(
			'<tr><th scope="row"><label for="fleet-site-url">%1$s</label></th><td><input type="url" id="fleet-site-url" name="site_url" class="regular-text code" placeholder="%2$s" required /></td></tr>',
			esc_html__( 'Site address', 'devxpert-pro' ),
			esc_attr__( 'https://client.example.com', 'devxpert-pro' )
		);

		printf(
			'<tr><th scope="row"><label for="fleet-security-id">%1$s</label></th><td><input type="text" id="fleet-security-id" name="security_id" class="regular-text code" autocomplete="off" spellcheck="false" required /><p class="description">%2$s</p></td></tr>',
			esc_html__( 'Security ID', 'devxpert-pro' ),
			esc_html__( 'Twelve characters, read off that site. It works once and is replaced as soon as this connection succeeds.', 'devxpert-pro' )
		);

		echo '</tbody></table>';
		printf( '<p><button type="submit" class="button button-primary">%s</button></p>', esc_html__( 'Connect', 'devxpert-pro' ) );
		echo '</form>';
	}

	/**
	 * The managed-site table.
	 *
	 * @since 0.11.0
	 */
	private function render_sites(): void {
		$sites = Roster::all();

		printf(
			'<h2>%s</h2>',
			esc_html(
				sprintf(
					/* translators: %d: number of managed sites. */
					__( 'Managed sites (%d)', 'devxpert-pro' ),
					count( $sites )
				)
			)
		);

		if ( empty( $sites ) ) {
			printf( '<p class="description">%s</p>', esc_html__( 'No sites connected yet.', 'devxpert-pro' ) );
			return;
		}

		echo '<table class="wp-list-table widefat striped"><thead><tr>';
		printf(
			'<th>%1$s</th><th>%2$s</th><th>%3$s</th><th>%4$s</th><th>%5$s</th><th></th>',
			esc_html__( 'Site', 'devxpert-pro' ),
			esc_html__( 'Key', 'devxpert-pro' ),
			esc_html__( 'URL', 'devxpert-pro' ),
			esc_html__( 'Status', 'devxpert-pro' ),
			esc_html__( 'Last call', 'devxpert-pro' )
		);
		echo '</tr></thead><tbody>';

		foreach ( $sites as $site ) {
			$this->render_site_row( $site );
		}

		echo '</tbody></table>';
	}

	/**
	 * One site row.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $site Roster row.
	 */
	private function render_site_row( array $site ): void {
		$remove = wp_nonce_url(
			add_query_arg(
				array(
					'page'         => Fleet::PAGE_SLUG,
					'fleet_action' => 'remove',
					'site'         => (string) $site['key'],
				),
				admin_url( 'admin.php' )
			),
			'devxpert_pro_fleet_remove_' . $site['key']
		);

		$last = (int) $site['last_call_at'];

		printf(
			'<tr><td><strong>%1$s</strong></td><td><code>%2$s</code></td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td style="text-align:right"><a href="%6$s" class="button button-small">%7$s</a></td></tr>',
			esc_html( (string) $site['label'] ),
			esc_html( (string) $site['key'] ),
			esc_html( (string) wp_parse_url( (string) $site['url'], PHP_URL_HOST ) ),
			wp_kses_post( $this->status_pill( (string) $site['last_status'] ) ),
			esc_html(
				$last > 0
					/* translators: %s: human-readable time difference. */
					? sprintf( __( '%s ago', 'devxpert-pro' ), human_time_diff( $last ) )
					: __( 'never', 'devxpert-pro' )
			),
			esc_url( $remove ),
			esc_html__( 'Remove', 'devxpert-pro' )
		);
	}

	/**
	 * Requests that stopped part-way through.
	 *
	 * ## Why this panel is the reason the ledger is a table
	 *
	 * A fan-out across thirty sites may not finish inside one call, and the
	 * assistant driving it can simply go away — the person closes the tab, the
	 * conversation ends. Without this screen that job is invisible: a plugin
	 * installed on eighteen sites, twelve untouched, and nothing anywhere
	 * saying which were which.
	 *
	 * Deliberately NOT offering a Resume button. Carrying on means up to 45
	 * seconds of requests to other people's servers, and a page load is the
	 * wrong place to begin that — a refresh would fire it again. Resuming is
	 * the assistant's job, so the key it needs is shown instead.
	 *
	 * @since 0.11.0
	 */
	private function render_jobs(): void {
		$jobs = Job::unfinished();

		if ( empty( $jobs ) ) {
			return;
		}

		printf( '<h2>%s</h2>', esc_html__( 'Unfinished requests', 'devxpert-pro' ) );
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'A request across several sites that has not reached the end. Ask your assistant to carry on with the job key, or cancel it to stop anything further being sent.', 'devxpert-pro' )
		);

		echo '<table class="wp-list-table widefat striped"><thead><tr>';
		printf(
			'<th>%1$s</th><th>%2$s</th><th>%3$s</th><th>%4$s</th><th></th>',
			esc_html__( 'Started', 'devxpert-pro' ),
			esc_html__( 'Doing', 'devxpert-pro' ),
			esc_html__( 'Progress', 'devxpert-pro' ),
			esc_html__( 'Job key', 'devxpert-pro' )
		);
		echo '</tr></thead><tbody>';

		foreach ( $jobs as $job ) {
			$this->render_job_row( $job );
		}

		echo '</tbody></table>';
	}

	/**
	 * One unfinished request.
	 *
	 * The counts are spelled out rather than drawn as a bar. "18 of 30 done, 2
	 * failed" is the sentence somebody needs in order to decide what to do; a
	 * percentage is the one rendering of it that helps with nothing.
	 *
	 * @since 0.11.0
	 *
	 * @param Job $job The job.
	 */
	private function render_job_row( Job $job ): void {
		$progress = $job->progress();

		$parts = array(
			sprintf(
				/* translators: 1: sites finished, 2: sites in total. */
				__( '%1$d of %2$d done', 'devxpert-pro' ),
				$progress['done'],
				$progress['total']
			),
		);

		if ( $progress['failed'] > 0 ) {
			/* translators: %d: number of sites. */
			$parts[] = sprintf( __( '%d failed', 'devxpert-pro' ), $progress['failed'] );
		}

		if ( $progress['unknown'] > 0 ) {
			/* translators: %d: number of sites. */
			$parts[] = sprintf( __( '%d outcome unknown', 'devxpert-pro' ), $progress['unknown'] );
		}

		if ( $progress['stalled'] > 0 ) {
			/* translators: %d: number of sites. */
			$parts[] = sprintf( __( '%d given up on', 'devxpert-pro' ), $progress['stalled'] );
		}

		$cancel = wp_nonce_url(
			add_query_arg(
				array(
					'page'         => Fleet::PAGE_SLUG,
					'fleet_action' => 'cancel_job',
					'job'          => $job->key(),
				),
				admin_url( 'admin.php' )
			),
			'devxpert_pro_fleet_cancel_job_' . $job->key()
		);

		printf(
			'<tr><td>%1$s</td><td><code>%2$s</code>%3$s</td><td>%4$s</td><td><code>%5$s</code></td><td style="text-align:right"><a href="%6$s" class="button button-small">%7$s</a></td></tr>',
			esc_html(
				sprintf(
					/* translators: %s: human-readable age, e.g. "5 minutes". */
					__( '%s ago', 'devxpert-pro' ),
					human_time_diff( $job->created_at() )
				)
			),
			esc_html( $job->tool() ),
			Risk::READ === $job->risk() ? '' : sprintf( ' <em>%s</em>', esc_html__( '(changes sites)', 'devxpert-pro' ) ),
			esc_html( implode( ', ', $parts ) ),
			esc_html( $job->key() ),
			esc_url( $cancel ),
			esc_html__( 'Cancel', 'devxpert-pro' )
		);
	}

	/**
	 * Status, with its cause named rather than a bare colour.
	 *
	 * Distinct states on purpose: four different problems produce a failed
	 * call, and each needs a different thing from the operator.
	 *
	 * @since 0.11.0
	 *
	 * @param string $status Stored status.
	 * @return string Pre-escaped HTML.
	 */
	private function status_pill( string $status ): string {
		$map = array(
			'ok'          => array( '#00a32a', __( 'OK', 'devxpert-pro' ) ),
			'auth_failed' => array( '#d63638', __( 'Not paired — ask for a new security ID', 'devxpert-pro' ) ),
			'unreachable' => array( '#d63638', __( 'Unreachable', 'devxpert-pro' ) ),
			'error'       => array( '#d63638', __( 'Error', 'devxpert-pro' ) ),
		);

		if ( ! isset( $map[ $status ] ) ) {
			return '<span style="color:#646970">' . esc_html__( 'Not called yet', 'devxpert-pro' ) . '</span>';
		}

		return sprintf(
			'<span style="color:%1$s">%2$s</span>',
			esc_attr( $map[ $status ][0] ),
			esc_html( $map[ $status ][1] )
		);
	}

	/**
	 * Redirect back to this page carrying a result.
	 *
	 * @since 0.11.0
	 *
	 * @param string $notice Notice key.
	 * @param string $detail Specific reason, when there is one.
	 */
	private function redirect( string $notice, string $detail ): void {
		$args = array(
			'page'         => Fleet::PAGE_SLUG,
			'fleet_notice' => $notice,
		);

		if ( '' !== $detail ) {
			$args['fleet_detail'] = rawurlencode( $detail );
		}

		wp_safe_redirect( esc_url_raw( add_query_arg( $args, admin_url( 'admin.php' ) ) ) );
		exit;
	}
}
