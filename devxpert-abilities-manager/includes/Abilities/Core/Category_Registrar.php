<?php
/**
 * Category_Registrar for the Core ability inventory (Feature 042).
 *
 * @license    GPL-2.0-or-later
 * @package    Devxpert_Abilities_Manager
 * @subpackage Includes\Abilities\Core
 * @since      0.1.0
 */

namespace Devxpert_Abilities_Manager\Includes\Abilities\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the WP ability category used by all WordPress-core-scoped
 * abilities (core update check, core update apply, and any future
 * core-specific abilities).
 *
 * Must run on wp_abilities_api_categories_init â before the Library Processor
 * calls wp_register_ability() at wp_abilities_api_init P5.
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
			'devxpert-core',
			array(
				'label'       => __( 'Devxpert Abilities Manager â Core', 'devxpert-abilities-manager' ),
				'description' => __( 'Abilities for managing the WordPress core itself: check for available core updates and apply them via Core_Upgrader.', 'devxpert-abilities-manager' ),
			)
		);
	}
}
