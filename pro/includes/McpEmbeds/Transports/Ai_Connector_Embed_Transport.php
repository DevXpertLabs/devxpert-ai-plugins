<?php
/**
 * The AI-connectors embed transport.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\McpEmbeds\Transports
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\McpEmbeds\Transports;

use Devxpert_Pro\Includes\McpEmbeds\Dto_Source;

defined( 'ABSPATH' ) || exit;

final class Ai_Connector_Embed_Transport extends Abstract_Embed_Transport {

	/**
	 * {@inheritDoc}
	 */
	public function get_transport_key(): string {
		return 'ai_connector';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_checkbox_label(): string {
		return __( 'AI Connectors', 'devxpert-pro' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_priority(): int {
		return 30;
	}

	/**
	 * Storage-facing alias. This is persisted data shared with
	 * devxpert-mcp — do not change it.
	 */
	public function get_storage_key(): string {
		return 'connectors';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_dtos(): array {
		return Dto_Source::ai_connectors();
	}
}
