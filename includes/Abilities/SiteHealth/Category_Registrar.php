<?php
/**
 * Absorbed ability class scaffolded from devxpert-core-abilities (Feature 046).
 *
 * @license    GPL-2.0-or-later
 * @package    Devxpert_Abilities_Manager
 * @subpackage Includes\Abilities\SiteHealth
 * @since      0.1.0
 */

namespace Devxpert_Abilities_Manager\Includes\Abilities\SiteHealth;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the WP ability category used by all Site Health abilities.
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
			'devxpert-site-health',
			array(
				'label'       => __( 'Devxpert Abilities Manager â Site Health', 'devxpert-abilities-manager' ),
				'description' => __( 'Abilities for inspecting Site Health: run the direct status checks (good/recommended/critical) and read the full Site Health Info (server, database, WordPress, theme, plugins, media, filesystem, constants).', 'devxpert-abilities-manager' ),
			)
		);
	}
}
