<?php
/**
 * Home: what is set up, what is running, and what needs attention.
 *
 * Everything shown is read from the servers, clients and activity tables. When
 * there is nothing to show, the page says what to do next.
 *
 * @package Devxpert_MCP
 * @subpackage Devxpert_MCP/admin/Partials
 * @since   0.5.0
 */

namespace Devxpert_MCP\Admin\Partials;

use Devxpert_MCP\Includes\Database\ActivityLog\Query as ActivityQuery;
use Devxpert_MCP\Includes\Database\ActivityLog\Recorder as ActivityRecorder;
use Devxpert_MCP\Includes\Database\ActivityLog\Row as ActivityRow;
use Devxpert_MCP\Includes\Database\Clients\Query as ClientsQuery;
use Devxpert_MCP\Includes\Database\MCPServer\ProtectedServers;
use Devxpert_MCP\Includes\Database\MCPServer\Query as ServerQuery;
use Devxpert_MCP\Includes\Database\MCPServer\Row as ServerRow;
use Devxpert_MCP\Includes\Utilities\ActivityLogConstants;
use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;
use Devxpert_Main_Menu\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * The Home screen. Hook wiring lives in Main.php per A1.
 */
final class HomePage {

	/** How many servers and requests Home lists before linking to the full page. */
	private const LIMIT = 5;

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	protected static $_instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/** Private constructor: use instance(). */
	private function __construct() {}

	/**
	 * Register the one visible menu entry for this plugin.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public function register_menu(): void {
		add_submenu_page(
			SettingsPage::PARENT_SLUG,
			__( 'Devxpert MCP', 'devxpert-mcp' ),
			__( 'MCP', 'devxpert-mcp' ),
			'manage_options',
			AdminPageSlugs::HOME,
			array( $this, 'render' ),
			2
		);
	}

	/**
	 * Render the page.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'devxpert-mcp' ) );
		}

		$servers = $this->servers();
		$enabled = array_filter(
			$servers,
			static function ( array $server ): bool {
				return ! empty( $server['is_enabled'] );
			}
		);
		$clients = ClientsQuery::instance()->summary();
		$day     = ActivityQuery::instance()->summary( 1 );
		$recent  = $this->recent_requests();

		AppShell::instance()->open( AppShell::HOME );
		echo '<div class="wrap devxpert-home"><h1>' . esc_html__( 'Home', 'devxpert-mcp' ) . '</h1>';
		$this->render_status( count( $enabled ), (int) $clients['total'] );

		$this->render_next_step( ! empty( $enabled ), $clients['total'] > 0, $clients['active'] > 0 );
		$this->render_attention( $enabled, $day );
		$this->render_servers( $servers );
		$this->render_recent( $recent, $day );

		echo '</div>';
		AppShell::instance()->close();
	}

	/**
	 * Every server: running ones first, then the recommended one.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function servers(): array {
		$servers = array();
		foreach ( (array) ServerQuery::instance()->query( array( 'number' => 0 ) ) as $row ) {
			if ( $row instanceof ServerRow ) {
				$servers[] = $row->to_array();
			}
		}
		usort(
			$servers,
			static function ( array $a, array $b ): int {
				return array( empty( $a['is_enabled'] ), ! ProtectedServers::is_recommended( (string) $a['server_slug'] ), (int) $a['id'] )
					<=> array( empty( $b['is_enabled'] ), ! ProtectedServers::is_recommended( (string) $b['server_slug'] ), (int) $b['id'] );
			}
		);
		return $servers;
	}

	/**
	 * The newest MCP requests.
	 *
	 * @return ActivityRow[]
	 */
	private function recent_requests(): array {
		$page = ActivityQuery::instance()->page_by_cursor(
			array( 'event_type' => ActivityLogConstants::EVENT_REQUEST ),
			self::LIMIT
		);
		return $page['rows'];
	}

	/**
	 * One sentence on whether AI clients can reach this site.
	 *
	 * @param int $enabled Number of servers that are on.
	 * @param int $clients Number of clients that have connected.
	 * @return void
	 */
	private function render_status( int $enabled, int $clients ): void {
		if ( 0 === $enabled ) {
			$text = __( 'All servers are off, so no AI client can reach this site.', 'devxpert-mcp' );
		} else {
			$text = sprintf(
				/* translators: %s: number of servers. */
				_n( '%s server is on.', '%s servers are on.', $enabled, 'devxpert-mcp' ),
				number_format_i18n( $enabled )
			) . ' ' . sprintf(
				/* translators: %s: number of AI clients. */
				_n( '%s client has connected.', '%s clients have connected.', $clients, 'devxpert-mcp' ),
				number_format_i18n( $clients )
			);
		}
		// The modifier colours the status dot: green when a server answers.
		printf(
			'<p class="devxpert-home__status %1$s">%2$s</p>',
			esc_attr( 0 === $enabled ? 'is-off' : 'is-on' ),
			esc_html( $text )
		);
	}

	/**
	 * The one thing to do next. Only this block has the filled button, so the
	 * page has a single main action.
	 *
	 * @param bool $has_server  A server is on.
	 * @param bool $has_client  An AI client has connected before.
	 * @param bool $has_request A client has called a server. The log is not used for
	 *                          this: it also records events such as issuing a password.
	 * @return void
	 */
	private function render_next_step( bool $has_server, bool $has_client, bool $has_request ): void {
		if ( ! $has_server ) {
			$step = array(
				__( 'Turn on a server', 'devxpert-mcp' ),
				__( 'A server decides which tools an AI client can use on this site. Pick one from the list and enable it.', 'devxpert-mcp' ),
				AppShell::url( AppShell::SERVERS ),
				__( 'Open servers', 'devxpert-mcp' ),
			);
		} elseif ( $has_client && ! $has_request ) {
			$step = array(
				__( 'Send a first request', 'devxpert-mcp' ),
				__( 'A client is connected but has not called a server yet. Ask it something about this site. If nothing arrives, run the connection checks.', 'devxpert-mcp' ),
				AppShell::url( AppShell::TROUBLESHOOT ),
				__( 'Check the connection', 'devxpert-mcp' ),
			);
		} else {
			$step = array(
				$has_client ? __( 'Connect another client', 'devxpert-mcp' ) : __( 'Connect an AI client', 'devxpert-mcp' ),
				__( 'The wizard gives you a link or a configuration to paste into Claude, ChatGPT, Cursor and others.', 'devxpert-mcp' ),
				AppShell::wizard_url(),
				__( 'Start the wizard', 'devxpert-mcp' ),
			);
		}
		printf(
			'<section class="devxpert-home__next"><h2>%1$s</h2><p>%2$s</p><a class="button button-primary" href="%3$s">%4$s</a></section>',
			esc_html( $step[0] ),
			esc_html( $step[1] ),
			esc_url( $step[2] ),
			esc_html( $step[3] )
		);
	}

	/**
	 * Problems worth acting on. Prints nothing when there are none.
	 *
	 * @param array<int, array<string, mixed>> $enabled Enabled servers.
	 * @param array<string, int|float>         $day     Activity summary for the last 24 hours.
	 * @return void
	 */
	private function render_attention( array $enabled, array $day ): void {
		$items = array();

		if ( $day['requests'] > 0 && $day['success_rate'] < 100 ) {
			$items[] = array(
				sprintf(
					/* translators: %s: percentage of requests that succeeded. */
					__( 'Some requests failed in the last 24 hours. %s%% succeeded.', 'devxpert-mcp' ),
					$this->percentage( (float) $day['success_rate'] )
				),
				AppShell::url( AppShell::ACTIVITY ),
				__( 'See activity', 'devxpert-mcp' ),
			);
		}

		foreach ( $enabled as $server ) {
			if ( ! empty( $server['override_abilities_permission'] ) ) {
				$items[] = array(
					sprintf(
						/* translators: %s: server name. */
						__( 'Permission override is on for %s, so its abilities skip their own permission checks.', 'devxpert-mcp' ),
						(string) $server['server_name']
					),
					$this->server_url( (int) $server['id'], 'access-control' ),
					__( 'Review access', 'devxpert-mcp' ),
				);
			}
		}

		if ( ActivityRecorder::failure_count() > 0 ) {
			$items[] = array(
				__( 'Some activity could not be saved to the log, so the list below may be incomplete.', 'devxpert-mcp' ),
				AppShell::url( AppShell::ACTIVITY ),
				__( 'See activity', 'devxpert-mcp' ),
			);
		}

		if ( empty( $items ) ) {
			return;
		}

		echo '<section class="devxpert-home__section devxpert-home__attention"><h2>' . esc_html__( 'Needs attention', 'devxpert-mcp' ) . '</h2><ul>';
		foreach ( $items as list( $text, $url, $action ) ) {
			printf(
				'<li>%1$s <a href="%2$s">%3$s</a></li>',
				esc_html( $text ),
				esc_url( $url ),
				esc_html( $action )
			);
		}
		echo '</ul></section>';
	}

	/**
	 * Server list with status and a copyable URL.
	 *
	 * @param array<int, array<string, mixed>> $servers All servers, running first.
	 * @return void
	 */
	private function render_servers( array $servers ): void {
		$this->section_heading( __( 'Servers', 'devxpert-mcp' ), AppShell::SERVERS, __( 'All servers', 'devxpert-mcp' ) );

		if ( empty( $servers ) ) {
			echo '<p>' . esc_html__( 'There are no servers yet. The wizard creates one for you.', 'devxpert-mcp' ) . '</p></section>';
			return;
		}

		echo '<ul class="devxpert-home__list">';
		foreach ( array_slice( $servers, 0, self::LIMIT ) as $server ) {
			$on       = ! empty( $server['is_enabled'] );
			$field_id = 'devxpert-mcp-home-url-' . (int) $server['id'];
			$badge    = ProtectedServers::is_recommended( (string) $server['server_slug'] )
				? ' ' . ProtectedServers::recommended_badge()
				: '';

			printf(
				'<li class="devxpert-home__server"><div class="devxpert-home__server-name"><a href="%1$s"><strong>%2$s</strong></a>%3$s <span class="devxpert-status-badge %4$s">%5$s</span></div>',
				esc_url( $this->server_url( (int) $server['id'], 'overview' ) ),
				esc_html( (string) $server['server_name'] ),
				wp_kses_post( $badge ),
				$on ? 'devxpert-status-active' : 'devxpert-status-inactive',
				esc_html( $on ? __( 'Active', 'devxpert-mcp' ) : __( 'Inactive', 'devxpert-mcp' ) )
			);

			// An inactive server does not answer, so its URL is not offered.
			if ( $on ) {
				printf(
					'<div class="devxpert-overview__url"><label class="screen-reader-text" for="%1$s">%2$s</label><input type="text" id="%1$s" value="%3$s" readonly /><button type="button" class="button copy-to-clipboard" data-field="%1$s">%4$s</button></div>',
					esc_attr( $field_id ),
					esc_html(
						sprintf(
							/* translators: %s: server name. */
							__( 'Address of %s', 'devxpert-mcp' ),
							(string) $server['server_name']
						)
					),
					esc_url( rest_url( trailingslashit( (string) $server['server_route_namespace'] ) . (string) $server['server_route'] ) ),
					esc_html__( 'Copy URL', 'devxpert-mcp' )
				);
			}
			echo '</li>';
		}
		echo '</ul></section>';
	}

	/**
	 * The newest requests, with one line of totals for the day.
	 *
	 * A plain list rather than a table: it is a preview, and the searchable
	 * DataViews table lives on the Activity page it links to.
	 *
	 * @param ActivityRow[]            $rows Newest requests.
	 * @param array<string, int|float> $day  Activity summary for the last 24 hours.
	 * @return void
	 */
	private function render_recent( array $rows, array $day ): void {
		$this->section_heading( __( 'Recent activity', 'devxpert-mcp' ), AppShell::ACTIVITY, __( 'All activity', 'devxpert-mcp' ) );

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No requests recorded yet. They appear here as soon as an AI client calls a server.', 'devxpert-mcp' ) . '</p></section>';
			return;
		}

		if ( $day['requests'] > 0 ) {
			printf(
				'<p class="devxpert-home__totals">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: number of requests, 2: percentage. */
						_n( 'Last 24 hours: %1$s request, %2$s%% succeeded.', 'Last 24 hours: %1$s requests, %2$s%% succeeded.', (int) $day['requests'], 'devxpert-mcp' ),
						number_format_i18n( (int) $day['requests'] ),
						$this->percentage( (float) $day['success_rate'] )
					)
				)
			);
		}

		echo '<ul class="devxpert-home__list">';
		foreach ( $rows as $row ) {
			$name    = (string) $row->component_name;
			$client  = (string) $row->client_name;
			$success = 'success' === (string) $row->status;

			printf(
				'<li class="devxpert-home__request"><code>%1$s</code><span>%2$s</span><span>%3$s</span><span class="devxpert-home__result%4$s">%5$s</span><time datetime="%6$s">%7$s</time></li>',
				esc_html( '' !== $name ? $name : (string) $row->method ),
				esc_html( '' !== $client ? $client : __( 'Unnamed client', 'devxpert-mcp' ) ),
				esc_html( (string) $row->server_slug ),
				$success ? '' : ' is-failed',
				esc_html( $success ? __( 'Success', 'devxpert-mcp' ) : __( 'Failed', 'devxpert-mcp' ) ),
				esc_attr( gmdate( 'c', (int) strtotime( (string) $row->created_at . ' UTC' ) ) ),
				esc_html(
					sprintf(
						/* translators: %s: time difference, for example "5 mins". */
						__( '%s ago', 'devxpert-mcp' ),
						human_time_diff( (int) strtotime( (string) $row->created_at . ' UTC' ) )
					)
				)
			);
		}
		echo '</ul></section>';
	}

	/**
	 * A percentage with one decimal, or none when it is whole.
	 *
	 * @param float $value Percentage.
	 * @return string
	 */
	private function percentage( float $value ): string {
		return number_format_i18n( $value, floor( $value ) === $value ? 0 : 1 );
	}

	/**
	 * Open a section with a heading and a link to the full page.
	 *
	 * @param string $title Section title.
	 * @param string $key   AppShell navigation key.
	 * @param string $link  Link text.
	 * @return void
	 */
	private function section_heading( string $title, string $key, string $link ): void {
		printf(
			'<section class="devxpert-home__section"><div class="devxpert-home__heading"><h2>%1$s</h2><a href="%2$s">%3$s</a></div>',
			esc_html( $title ),
			esc_url( AppShell::url( $key ) ),
			esc_html( $link )
		);
	}

	/**
	 * URL of one tab of a server.
	 *
	 * @param int    $server_id Server id.
	 * @param string $tab       Tab slug.
	 * @return string Unescaped URL.
	 */
	private function server_url( int $server_id, string $tab ): string {
		return add_query_arg(
			array(
				'page'   => AdminPageSlugs::PARENT,
				'action' => 'edit',
				'server' => $server_id,
				'tab'    => $tab,
			),
			admin_url( 'admin.php' )
		);
	}
}
