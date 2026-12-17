<?php
/**
 * MCP Server list table (WP_List_Table).
 *
 * @package Devxpert_MCP
 * @subpackage Admin\Partials
 */

namespace Devxpert_MCP\Admin\Partials;

use Devxpert_MCP\Admin\Partials\ServerTabs\ConnectTab;
use Devxpert_MCP\Includes\Database\MCPServer\ServerTypes;
use Devxpert_MCP\Includes\Database\MCPServer\ProtectedServers;
use Devxpert_MCP\Includes\Database\MCPServer\Query;
use Devxpert_MCP\Includes\Utilities\AdminPageSlugs;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Renders the server list page (`?page=devxpert_mcp`) per FR-004 / FR-006.
 *
 * NOTE: List-table subclasses are excepted from the singleton-only rule
 * because (a) they extend \WP_List_Table which requires its own public
 * constructor + parent::__construct() call, (b) they are instantiated
 * per-render inside Settings, never wired into hooks via the Loader
 * (so the B5 double-hook risk does not apply).
 */
class MCPServerListTable extends \WP_List_Table {

	/**
	 * Wire the WP_List_Table base config (singular/plural labels, no AJAX).
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'mcp_server',
				'plural'   => 'mcp_servers',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns: Name, Status, Registered From, Route, Actions.
	 * Plus a `cb` checkbox column to enable bulk actions.
	 *
	 * Slug column removed — the URL/route columns already carry the same
	 * identity signal and the slug is exposed inline on the Name column edit
	 * link. `route_namespace` + `route` merged into a single `Route` column
	 * displayed as `<namespace>/<route>`. `version` column removed —
	 * uncommonly referenced from the list view; still surfaced on the edit
	 * page. Actions column bundles Edit + Enable/Disable toggle + quick-
	 * access links into the per-server-edit tabs (Connectors, Access Control,
	 * Abilities, MCP Clients).
	 */
	public function get_columns(): array {
		return array(
			'cb'      => '<input type="checkbox" />',
			'name'    => esc_html__( 'Name', 'devxpert-mcp' ),
			'status'  => esc_html__( 'Status', 'devxpert-mcp' ),
			'source'  => esc_html__( 'Registered From', 'devxpert-mcp' ),
			'route'   => esc_html__( 'Route', 'devxpert-mcp' ),
			'actions' => esc_html__( 'Actions', 'devxpert-mcp' ),
		);
	}

	/**
	 * Bulk actions per FR-006. Each handler in Settings::handle_actions
	 * verifies the WP-Lists nonce action `bulk-mcp_servers`.
	 */
	public function get_bulk_actions(): array {
		return array(
			'enable'  => esc_html__( 'Enable', 'devxpert-mcp' ),
			'disable' => esc_html__( 'Disable', 'devxpert-mcp' ),
			'delete'  => esc_html__( 'Delete', 'devxpert-mcp' ),
		);
	}

	/**
	 * Pull rows via the BerlinDB-style Query class. FR-005 + FR-022.
	 */
	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), array() );

		$rows = Query::instance()->query(
			array(
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);

		$this->items = array_map(
			static function ( $row ) {
				return array(
					'id'                     => $row->id,
					'name'                   => $row->server_name,
					'slug'                   => $row->server_slug,
					'description'            => $row->description,
					'enabled'                => ! empty( $row->is_enabled ),
					'registered_from'        => $row->registered_from,
					'server_route_namespace' => $row->server_route_namespace,
					'server_route'           => $row->server_route,
					'server_version'         => $row->server_version,
					// F090 — the Enable affordance is disabled when this type's
					// requirement is unmet, so the row must carry the type.
					'server_type'            => $row->server_type,
				);
			},
			$rows
		);

		// Pin the Recommended plugin-managed server to the top of the list;
		// every other row keeps the insertion order the query already asked
		// for (`id ASC` above), which is also this sort's own tiebreak.
		usort(
			$this->items,
			static function ( $a, $b ) {
				$rank_a = ProtectedServers::is_recommended( (string) $a['slug'] ) ? 0 : 1;
				$rank_b = ProtectedServers::is_recommended( (string) $b['slug'] ) ? 0 : 1;

				return ( $rank_a === $rank_b )
					? ( (int) $a['id'] <=> (int) $b['id'] )
					: ( $rank_a <=> $rank_b );
			}
		);
	}

	/**
	 * Row checkbox for bulk actions.
	 *
	 * @param array<string, mixed> $item Row data.
	 */
	public function column_cb( $item ): string {
		// F088 — plugin-managed rows carry no checkbox, so they cannot be
		// swept into a bulk delete. handle_bulk_actions() enforces the same
		// rule server-side.
		if ( ProtectedServers::is_protected_server( $item ) ) {
			return '';
		}

		return sprintf(
			'<input type="checkbox" name="server_ids[]" value="%d" />',
			(int) $item['id']
		);
	}

	/**
	 * Fallback column renderer for the merged `route` column
	 * (`<namespace>/<route>`, with duplicate slashes at the join collapsed).
	 *
	 * @param array<string, mixed> $item        Row data.
	 * @param string               $column_name Column key being rendered.
	 */
	public function column_default( $item, $column_name ): string {
		switch ( $column_name ) {
			case 'route':
				$namespace = trim( (string) $item['server_route_namespace'], '/' );
				$route     = ltrim( (string) $item['server_route'], '/' );
				$combined  = '' === $namespace ? $route : $namespace . '/' . $route;
				return esc_html( $combined );
			default:
				return '';
		}
	}

	/**
	 * Name column with row actions (Edit + conditional Delete) and the
	 * Recommended badge.
	 *
	 * Source-repo behavior preserved: Delete row action only appears for
	 * 'database'-source rows (the seeded default-plugin row is not deletable
	 * from the UI). F088 additionally excludes every plugin-managed row —
	 * the Devxpert row is 'database'-source but seeder-owned.
	 *
	 * @param array<string, mixed> $item Row data.
	 */
	public function column_name( $item ): string {
		$edit_url = add_query_arg(
			array(
				'page'   => AdminPageSlugs::PARENT,
				'action' => 'edit',
				'server' => (int) $item['id'],
			),
			admin_url( 'admin.php' )
		);

		$row_actions = array(
			'edit' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $edit_url ),
				esc_html__( 'Edit', 'devxpert-mcp' )
			),
		);

		if ( 'database' === $item['registered_from'] && ! ProtectedServers::is_protected_server( $item ) ) {
			$delete_url            = wp_nonce_url(
				add_query_arg(
					array(
						'page'   => AdminPageSlugs::PARENT,
						'action' => 'delete',
						'server' => (int) $item['id'],
					),
					admin_url( 'admin.php' )
				),
				'devxpert_mcp_delete_' . (int) $item['id']
			);
			$row_actions['delete'] = sprintf(
				'<a href="%s" class="submitdelete" onclick="return confirm(\'%s\')">%s</a>',
				esc_url( $delete_url ),
				esc_js( __( 'Are you sure you want to delete this server? This cannot be undone.', 'devxpert-mcp' ) ),
				esc_html__( 'Delete', 'devxpert-mcp' )
			);
		}

		$badge = ProtectedServers::is_recommended( (string) $item['slug'] )
			? ' ' . ProtectedServers::recommended_badge()
			: '';

		return sprintf(
			'<strong><a class="row-title" href="%s">%s</a></strong>%s%s',
			esc_url( $edit_url ),
			esc_html( $item['name'] ),
			$badge,
			$this->row_actions( $row_actions )
		);
	}

	/**
	 * Source badge: plugin / database / theme / core.
	 *
	 * @param array<string, mixed> $item Row data.
	 */
	public function column_source( $item ): string {
		$source = $item['registered_from'];

		$labels = array(
			'plugin'   => __( 'Plugin', 'devxpert-mcp' ),
			'database' => __( 'Database', 'devxpert-mcp' ),
			'theme'    => __( 'Theme', 'devxpert-mcp' ),
			'core'     => __( 'Core', 'devxpert-mcp' ),
		);

		$label = $labels[ $source ] ?? $source;
		$class = 'devxpert-source-badge devxpert-source-' . sanitize_html_class( $source );

		return sprintf( '<span class="%s">%s</span>', esc_attr( $class ), esc_html( $label ) );
	}

	/**
	 * Status badge (Active / Inactive).
	 *
	 * @param array<string, mixed> $item Row data.
	 */
	public function column_status( $item ): string {
		if ( $item['enabled'] ) {
			return '<span class="devxpert-status-badge devxpert-status-active">'
				. esc_html__( 'Active', 'devxpert-mcp' )
				. '</span>';
		}
		return '<span class="devxpert-status-badge devxpert-status-inactive">'
			. esc_html__( 'Inactive', 'devxpert-mcp' )
			. '</span>';
	}

	/**
	 * Actions column: Edit + Enable/Disable toggle + quick-access links that
	 * jump directly to the corresponding tab on the server-edit page. The
	 * toggle carries a per-row nonce; Edit and quick-links are plain nav.
	 *
	 * @param array<string, mixed> $item Row data.
	 */
	public function column_actions( $item ): string {
		$edit_url = add_query_arg(
			array(
				'page'   => AdminPageSlugs::PARENT,
				'action' => 'edit',
				'server' => (int) $item['id'],
			),
			admin_url( 'admin.php' )
		);

		$edit_html = sprintf(
			'<a href="%s" class="button button-small button-primary devxpert-btn-edit">%s</a>',
			esc_url( $edit_url ),
			esc_html__( 'Edit', 'devxpert-mcp' )
		);

		$toggle_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'   => AdminPageSlugs::PARENT,
					'action' => 'toggle_status',
					'server' => (int) $item['id'],
				),
				admin_url( 'admin.php' )
			),
			'devxpert_mcp_toggle_' . (int) $item['id']
		);

		if ( $item['enabled'] ) {
			$toggle_html = sprintf(
				'<a href="%s" class="button button-small devxpert-btn-disable">%s</a>',
				esc_url( $toggle_url ),
				esc_html__( 'Disable', 'devxpert-mcp' )
			);
		} else {
			// F090 (T033) — a server whose type has an unmet requirement cannot be
			// enabled. Render the affordance disabled WITH its reason rather than
			// letting the operator click into a refusal.
			//
			// This is presentation only. The boundary is server-side in
			// ServerEnablement::set(), which every write path routes through — a
			// disabled link stops the honest click, not a forged request.
			// Only the HARD case disables the affordance. A known type whose
			// plugin is missing is now enablable — the operator's intent is
			// recorded, the server says what it still needs, and installing the
			// plugin makes it live with no further click. Disabling Enable here
			// would strand exactly the operator who has not installed the
			// add-on yet, including inside Quick Connect.
			$type_error = ServerTypes::enablement_error( (string) ( $item['server_type'] ?? '' ) );

			if ( null !== $type_error ) {
				$toggle_html = sprintf(
					'<span class="button button-small disabled" aria-disabled="true" title="%s">%s</span>',
					esc_attr( $type_error->get_error_message() ),
					esc_html__( 'Enable', 'devxpert-mcp' )
				);
			} else {
				$toggle_html = sprintf(
					'<a href="%s" class="button button-small devxpert-btn-enable">%s</a>',
					esc_url( $toggle_url ),
					esc_html__( 'Enable', 'devxpert-mcp' )
				);
			}
		}

		// F084 — 'Connectors' and 'MCP Clients' are no longer top-level tabs;
		// they are level-2 methods inside the Connect tab. `is_method` selects
		// the level-2 URL builder below. The other three shortcuts are
		// unchanged: same five pills, same labels, same icons, same order.
		$quick_links = array(
			'ai-connectors'  => array(
				'label'     => __( 'Connectors', 'devxpert-mcp' ),
				'icon'      => 'admin-plugins',
				'is_method' => true,
			),
			'access-control' => array(
				'label' => __( 'Access Control', 'devxpert-mcp' ),
				'icon'  => 'shield',
			),
			'abilities'      => array(
				'label' => __( 'Abilities', 'devxpert-mcp' ),
				'icon'  => 'superhero-alt',
			),
			'clients'        => array(
				'label'     => __( 'MCP Clients', 'devxpert-mcp' ),
				'icon'      => 'admin-users',
				'is_method' => true,
			),
		);

		// A Fleet server is reached by paired WordPress sites, never by an AI
		// client, so it has no Connect tab. Both `is_method` shortcuts point
		// INTO that tab — left in place they would be two pills linking to a
		// screen that does not render for this row. Access Control and
		// Abilities stay: those are real tabs here, and they are what decides
		// what a paired hub may do.
		$is_fleet = ServerTypes::FLEET === (string) ( $item['server_type'] ?? '' );

		if ( $is_fleet ) {
			$quick_links = array_filter(
				$quick_links,
				static function ( array $meta ): bool {
					return empty( $meta['is_method'] );
				}
			);
		}

		$links_html = '';
		foreach ( $quick_links as $tab_slug => $meta ) {
			// F084 — `method_url()` returns a RAW url by contract; it is
			// esc_url()'d at the output site immediately below, same as the
			// top-level branch. See the output-site inventory in
			// specs/084-connect-tab-merge/contracts/connect-method-registration.md.
			$tab_url     = empty( $meta['is_method'] )
				? add_query_arg(
					array(
						'page'   => AdminPageSlugs::PARENT,
						'action' => 'edit',
						'server' => (int) $item['id'],
						'tab'    => $tab_slug,
					),
					admin_url( 'admin.php' )
				)
				: ConnectTab::method_url( $item, $tab_slug );
			$links_html .= sprintf(
				'<a href="%s" class="devxpert-quicklink"><span class="dashicons dashicons-%s" aria-hidden="true"></span><span class="devxpert-quicklink-label">%s</span></a>',
				esc_url( $tab_url ),
				esc_attr( $meta['icon'] ),
				esc_html( $meta['label'] )
			);
		}

		// F072 FR-005 — per-row Quick Connect via Devxpert pill, emitted outside the loop
		// because Quick Connect via Devxpert is not a tab (no ?tab= param). Server id is
		// deep-linked so Step 1 opens with this row preselected.
		//
		// Skipped for a Fleet server on the same grounds as the two pills
		// above: the wizard walks an operator through pointing an AI client at
		// a server, and this is the one kind of server no AI client connects
		// to. Offering it here would send them down a flow whose last step
		// cannot succeed.
		if ( ! $is_fleet ) {
			$quick_connect_url = add_query_arg(
				array(
					'page'          => AdminPageSlugs::PARENT,
					'quick-connect' => '1',
					'step'          => '1',
					'server'        => (int) $item['id'],
				),
				admin_url( 'admin.php' )
			);
			$links_html       .= sprintf(
				'<a href="%s" class="devxpert-quicklink"><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span><span class="devxpert-quicklink-label">%s</span></a>',
				esc_url( $quick_connect_url ),
				esc_html__( 'Connect via Devxpert', 'devxpert-mcp' )
			);
		}

		return sprintf(
			'<div class="devxpert-actions-cell"><div class="devxpert-actions-primary">%s%s</div><div class="devxpert-actions-quicklinks">%s</div></div>',
			$edit_html,
			$toggle_html,
			$links_html
		);
	}
}
