<?php
/**
 * Absorbed ability class scaffolded from devxpert-core-abilities (Feature 046).
 *
 * @license    GPL-2.0-or-later
 * @package    Devxpert_Abilities_Manager
 * @subpackage Includes\Abilities\Widgets
 * @since      0.1.0
 */

namespace Devxpert_Abilities_Manager\Includes\Abilities\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the WP ability category used by Widget + Sidebar abilities.
 */
final class Category_Registrar {

	/** @var self|null */
	protected static $instance = null;

	/**
	 * Private constructor — access via instance().
	 */
	private function __construct() {}

	/**
	 * Return the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register the ability category with the WP Abilities API.
	 *
	 * @return void
	 */
	public function register(): void {
		wp_register_ability_category(
			'devxpert-widgets',
			array(
				'label'       => __( 'Devxpert Abilities Manager â Widgets', 'devxpert-abilities-manager' ),
				'description' => __( 'Abilities for enumerating legacy widget sidebars and per-sidebar widget assignments.', 'devxpert-abilities-manager' ),
			)
		);
	}
}
