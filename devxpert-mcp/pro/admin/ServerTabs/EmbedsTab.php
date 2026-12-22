<?php
/**
 * The Embeds per-server admin tab: master toggle plus per-method sub-toggles.
 *
 * Decides which connection methods a given MCP server publishes through the
 * `[devxpert_mcp_embed]` shortcode and the `devxpert-pro/mcp-embed` block.
 * Without this tab the feature is unusable: the master toggle defaults off and
 * the state lives in a meta table, so enabling an embed would otherwise mean
 * writing database rows by hand. devxpert-mcp shipped this tab
 * de-registered, which is exactly why it had no UI.
 *
 * Extends mcp-manager's `AbstractReactMountServerTab`, which supplies the asset
 * enqueue, the REST GET/POST controller, the capability gate, the bootstrap
 * payload and the noscript fallback. That base explicitly sanctions this use
 * from a companion plugin — its own docblock ships a third-party example and
 * carries a decision record carving it out of the host's "only Main.php calls
 * add_action" rule. So this class body is just identity, config and the two
 * state methods.
 *
 * ## Gating
 *
 * The base's `enqueue_assets_if_active()` and `rest_permission_callback()` are
 * `final`, so the feature gate cannot be layered there. It is applied in two
 * places instead: at the `register()` call site in `Main`, and again inside
 * both state methods below — so instantiating this class directly still cannot
 * read or write embed state while the feature is off.
 *
 * @package    Devxpert_Pro
 * @subpackage Admin\ServerTabs
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Admin\ServerTabs;

use Devxpert_MCP\Admin\Partials\ServerTabs\AbstractReactMountServerTab;
use Devxpert_Pro\Includes\McpEmbeds\Mcp_Embeds;
use Devxpert_Pro\Includes\McpEmbeds\Transports\Abstract_Embed_Transport;

defined( 'ABSPATH' ) || exit;

final class EmbedsTab extends AbstractReactMountServerTab {

	/**
	 * Singleton instance.
	 *
	 * @since 0.11.0
	 * @var   self|null
	 */
	protected static $instance = null;

	/**
	 * {@inheritDoc}
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Singleton.
	 *
	 * @since 0.11.0
	 */
	private function __construct() {
	}

	// -- Identity -------------------------------------------------------

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return 'embeds';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Embeds', 'devxpert-mcp' );
	}

	/**
	 * Sits between Access Control (70) and Danger Zone (100).
	 *
	 * @since 0.11.0
	 */
	public function priority(): int {
		return 90;
	}

	// -- Body chrome ----------------------------------------------------

	/**
	 * {@inheritDoc}
	 */
	public function get_heading(): string {
		return __( 'Frontend Embeds', 'devxpert-mcp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return __(
			'Choose which connection methods this server publishes on the front end, through the [devxpert_mcp_embed] shortcode or the MCP Connection Guide block. The master toggle is off by default, and the per-method toggles are additional gates on top of any Access Control rules — a visitor who cannot reach the server never sees the embed.',
			'devxpert-mcp'
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_react_root_id(): string {
		return 'devxpert-pro-embeds-root';
	}

	// -- Assets ---------------------------------------------------------

	/**
	 * {@inheritDoc}
	 */
	public function get_asset_handle(): string {
		return 'devxpert-pro-embeds';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_asset_manifest_path(): string {
		return \DEVXPERT_PRO_PLUGIN_PATH . 'build/js/embeds.asset.php';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_asset_script_url(): string {
		return \DEVXPERT_PRO_PLUGIN_URL . 'build/js/embeds.js';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_asset_style_url(): string {
		$css_path = \DEVXPERT_PRO_PLUGIN_PATH . 'build/js/embeds.css';
		return file_exists( $css_path ) ? \DEVXPERT_PRO_PLUGIN_URL . 'build/js/embeds.css' : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_localize_object_name(): string {
		return 'devxpertProEmbeds';
	}

	// -- REST -----------------------------------------------------------

	/**
	 * {@inheritDoc}
	 *
	 * The namespace is inherited from the base, so this route stays on
	 * `devxpert-mcp/v1` — the same path the host registered. Per the
	 * precedent set when Pro took over the OAuth admin controller, a moved
	 * route keeps its namespace rather than growing a second one.
	 */
	public function get_rest_route_path(): string {
		return '/servers/(?P<server_id>\d+)/embeds';
	}

	/**
	 * {@inheritDoc}
	 *
	 * `items` is nested transport key => DTO slug => bool, e.g.
	 * `{ "client": { "claude-desktop": true }, "npm": { "npx-…": true } }`.
	 */
	public function get_save_request_args(): array {
		return array(
			'master' => array(
				'type'     => 'boolean',
				'required' => true,
			),
			'items'  => array(
				'type'     => 'object',
				'required' => true,
			),
		);
	}

	// -- State ----------------------------------------------------------

	/**
	 * Assemble this server's embed state: the master toggle plus every
	 * registered transport with per-DTO enable flags.
	 *
	 * Feeds the REST GET, the first-render bootstrap payload and the noscript
	 * summary.
	 *
	 * @since 0.11.0
	 *
	 * @param int $server_id Server primary key.
	 * @return array<string, mixed>
	 */
	public function get_state_for_server( int $server_id ): array {
		if ( ! Mcp_Embeds::is_enabled() ) {
			return array(
				'master' => false,
				'groups' => array(),
			);
		}

		$items  = Abstract_Embed_Transport::get_items_for_server( $server_id );
		$groups = array();

		foreach ( Abstract_Embed_Transport::get_all_registered_transports() as $transport ) {
			$storage_key = $transport->get_storage_key();
			$is_single   = $transport->is_single_item();
			$entry       = $items[ $storage_key ] ?? null;
			$dtos_out    = array();

			foreach ( $transport->get_dtos() as $dto ) {
				if ( ! is_array( $dto ) || empty( $dto['slug'] ) ) {
					continue;
				}

				$dto_slug   = (string) $dto['slug'];
				$dtos_out[] = array(
					'slug'    => $dto_slug,
					'name'    => isset( $dto['name'] ) && is_string( $dto['name'] ) ? $dto['name'] : $dto_slug,
					'icon'    => isset( $dto['icon'] ) && is_string( $dto['icon'] ) ? $dto['icon'] : '',
					'enabled' => Abstract_Embed_Transport::entry_enables_slug( $entry, $dto_slug, $is_single ),
				);
			}

			$groups[] = array(
				'key'      => $transport->get_transport_key(),
				'label'    => $transport->get_checkbox_label(),
				'priority' => (int) $transport->get_priority(),
				'dtos'     => $dtos_out,
			);
		}

		return array(
			'master' => Abstract_Embed_Transport::is_master_enabled( $server_id ),
			'groups' => $groups,
		);
	}

	/**
	 * Persist submitted state, firing a transition event per change, then
	 * return the refreshed state so the POST response echoes it back.
	 *
	 * @since 0.11.0
	 *
	 * @param int                  $server_id Server primary key.
	 * @param array<string, mixed> $submitted `{ master: bool, items: { transport_key: { dto_slug: bool } } }`.
	 * @return array<string, mixed>
	 */
	public function set_state_for_server( int $server_id, array $submitted ): array {
		if ( ! Mcp_Embeds::is_enabled() ) {
			return $this->get_state_for_server( $server_id );
		}

		// Master toggle, with its own transition event.
		$new_master = ! empty( $submitted['master'] );
		$old_master = Abstract_Embed_Transport::is_master_enabled( $server_id );

		if ( $new_master !== $old_master ) {
			Abstract_Embed_Transport::save_master_for_server( $server_id, $new_master );

			// Isolated per listener: one broken audit listener must not abort
			// the others, nor undo the write above.
			Abstract_Embed_Transport::fire_action_isolated(
				'devxpert_mcp_embed_master_toggled',
				$server_id,
				$new_master,
				get_current_user_id()
			);
		}

		// Per-DTO sub-toggles. The loop is driven by the REGISTERED transports
		// and their DTOs, never by the submitted array — otherwise a crafted
		// payload could write entries for categories that do not exist.
		$items_submitted = isset( $submitted['items'] ) && is_array( $submitted['items'] )
			? $submitted['items']
			: array();

		$old_items = Abstract_Embed_Transport::get_items_for_server( $server_id );
		$new_items = array();

		foreach ( Abstract_Embed_Transport::get_all_registered_transports() as $transport ) {
			$transport_key = $transport->get_transport_key();
			$storage_key   = $transport->get_storage_key();
			$is_single     = $transport->is_single_item();
			$dtos          = $transport->get_dtos();

			$submitted_group = isset( $items_submitted[ $transport_key ] ) && is_array( $items_submitted[ $transport_key ] )
				? $items_submitted[ $transport_key ]
				: array();

			$enabled_slugs = array();
			foreach ( $dtos as $dto ) {
				if ( ! is_array( $dto ) || empty( $dto['slug'] ) ) {
					continue;
				}
				$slug = (string) $dto['slug'];
				if ( ! empty( $submitted_group[ $slug ] ) ) {
					$enabled_slugs[] = $slug;
				}
			}

			if ( $is_single ) {
				if ( ! empty( $enabled_slugs ) ) {
					$new_items[ $storage_key ] = 1;
				}
			} elseif ( ! empty( $enabled_slugs ) ) {
				$new_items[ $storage_key ] = array_values( $enabled_slugs );
			}

			// Transition events, one per DTO that actually changed.
			foreach ( $dtos as $dto ) {
				if ( ! is_array( $dto ) || empty( $dto['slug'] ) ) {
					continue;
				}

				$dto_slug    = (string) $dto['slug'];
				$old_enabled = Abstract_Embed_Transport::entry_enables_slug(
					$old_items[ $storage_key ] ?? null,
					$dto_slug,
					$is_single
				);
				$new_enabled = Abstract_Embed_Transport::entry_enables_slug(
					$new_items[ $storage_key ] ?? null,
					$dto_slug,
					$is_single
				);

				if ( $new_enabled === $old_enabled ) {
					continue;
				}

				Abstract_Embed_Transport::fire_action_isolated(
					'devxpert_mcp_embed_transport_toggled',
					$server_id,
					$transport_key,
					$dto_slug,
					$new_enabled,
					get_current_user_id()
				);
			}
		}

		Abstract_Embed_Transport::save_items_for_server( $server_id, $new_items );
		Abstract_Embed_Transport::flush_cache();

		return $this->get_state_for_server( $server_id );
	}

	// -- Noscript summary -----------------------------------------------

	/**
	 * {@inheritDoc}
	 *
	 * Replaces the base's flatten with a readable summary: the master toggle
	 * plus an enabled count per transport.
	 *
	 * @param array<string, mixed> $state State from `get_state_for_server()`.
	 * @return array<int, array<string, string>>
	 */
	public function summary_rows_from_state( array $state ): array {
		$rows = array(
			array(
				'label' => __( 'Master toggle', 'devxpert-mcp' ),
				'value' => ! empty( $state['master'] )
					? __( 'Enabled', 'devxpert-mcp' )
					: __( 'Disabled', 'devxpert-mcp' ),
			),
		);

		$groups = isset( $state['groups'] ) && is_array( $state['groups'] ) ? $state['groups'] : array();
		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) || empty( $group['label'] ) ) {
				continue;
			}

			$dtos    = isset( $group['dtos'] ) && is_array( $group['dtos'] ) ? $group['dtos'] : array();
			$enabled = 0;
			foreach ( $dtos as $dto ) {
				if ( ! empty( $dto['enabled'] ) ) {
					++$enabled;
				}
			}

			$rows[] = array(
				'label' => (string) $group['label'],
				'value' => sprintf(
					/* translators: %d: number of enabled connection methods */
					__( '%d method(s) enabled', 'devxpert-mcp' ),
					$enabled
				),
			);
		}

		return $rows;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_noscript_notice(): string {
		return __(
			'This tab needs JavaScript. Enable it to change these settings — the current state is shown below, read-only.',
			'devxpert-mcp'
		);
	}
}
