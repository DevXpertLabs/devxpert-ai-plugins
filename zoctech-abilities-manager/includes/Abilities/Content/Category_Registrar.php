<?php
/**
 * Absorbed ability class scaffolded from zoctech-core-abilities (Feature 046).
 *
 * @license    GPL-2.0-or-later
 * @package    Zoctech_Abilities_Manager
 * @subpackage Includes\Abilities\Content
 * @since      0.1.0
 */

namespace Zoctech_Abilities_Manager\Includes\Abilities\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the WP ability category used by all Content abilities
 * (Posts, Pages, CPTs, Multilanguage, Options Pages).
 *
 * Must run on wp_abilities_api_categories_init â before the Library Processor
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
			'zoctech-content',
			array(
				'label'       => __( 'Zoctech Abilities Manager â Content', 'zoctech-abilities-manager' ),
				'description' => __( 'Abilities for managing posts, pages, custom post types, multilingual translations, and Jet Engine options pages.', 'zoctech-abilities-manager' ),
			)
		);
	}
}
