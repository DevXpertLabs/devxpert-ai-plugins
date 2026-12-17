<?php
/**
 * The NPM-methods embed transport.
 *
 * A single-item category: the npx bridge is the only method in it, so the
 * persisted entry is the integer shorthand rather than a list of slugs.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\McpEmbeds\Transports
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\McpEmbeds\Transports;

use Devxpert_Pro\Includes\McpEmbeds\Dto_Source;

defined( 'ABSPATH' ) || exit;

final class Npm_Embed_Transport extends Abstract_Embed_Transport {

	/**
	 * {@inheritDoc}
	 */
	public function get_transport_key(): string {
		return 'npm';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_checkbox_label(): string {
		return __( 'NPM Methods', 'devxpert-pro' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_priority(): int {
		return 10;
	}

	/**
	 * One logical method in this category, so the storage entry is an int.
	 */
	public function is_single_item(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_dtos(): array {
		return Dto_Source::npm_methods();
	}
}
