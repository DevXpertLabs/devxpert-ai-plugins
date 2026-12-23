<?php
/**
 * Registers the GeoDirectory ability category with WordPress core's Abilities
 * API. Gated on the GeoDirectory-loaded probe so the category never advertises
 * on sites without GeoDirectory.
 *
 * Byte-mirror of the MailerPress registrar (Feature 014).
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory;

defined( 'ABSPATH' ) || exit;

final class Category_Registrar {

	/**
	 * Back-compat alias — the frozen slug lives on `GeoDirectory_Guard::CATEGORY`
	 * so ability classes and this registrar can never drift.
	 */
	public const CATEGORY_SLUG = GeoDirectory_Guard::CATEGORY;

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Register the ability category. Silent no-op when GeoDirectory is not
	 * loaded, matching the Elementor / Rank Math registrar pattern.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! GeoDirectory_Guard::is_available() ) {
			return;
		}
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return; // Core predates the Abilities API.
		}
		wp_register_ability_category(
			GeoDirectory_Guard::CATEGORY,
			array(
				'label'       => GeoDirectory_Guard::CATEGORY_LABEL,
				'description' => __( 'Abilities for managing a GeoDirectory business directory: listings and their custom fields, categories and tags, reviews and ratings, locations and proximity search, and the pages, tabs and form layout that make up the directory UI. Gated on the GeoDirectory plugin being active.', 'devxpert-mcp' ),
			)
		);
	}
}
