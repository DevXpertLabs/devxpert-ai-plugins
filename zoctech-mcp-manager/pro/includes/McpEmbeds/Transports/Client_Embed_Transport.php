<?php
/**
 * The MCP-clients embed transport.
 *
 * @package    Zoctech_Pro
 * @subpackage Includes\McpEmbeds\Transports
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Zoctech_Pro\Includes\McpEmbeds\Transports;

use Zoctech_Pro\Includes\McpEmbeds\Dto_Source;

defined( 'ABSPATH' ) || exit;

final class Client_Embed_Transport extends Abstract_Embed_Transport {

	/**
	 * {@inheritDoc}
	 */
	public function get_transport_key(): string {
		return 'client';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_checkbox_label(): string {
		return __( 'MCP Clients', 'zoctech-pro' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_priority(): int {
		return 20;
	}

	/**
	 * Storage-facing alias. This is persisted data shared with
	 * zoctech-mcp-manager — do not change it.
	 */
	public function get_storage_key(): string {
		return 'mcp-client';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_dtos(): array {
		return Dto_Source::clients();
	}
}
