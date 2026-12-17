<?php
/**
 * Registers the MailerPress ability category with WordPress core's Abilities
 * API (WP 6.5+). Gated on the MailerPress-loaded probe so the category never
 * advertises on sites without MailerPress.
 *
 * Mirror of `Devxpert_Abilities_Manager\Includes\Abilities\Elementor\Category_Registrar`
 * (see `.../devxpert-abilities-manager/includes/Abilities/Elementor/Category_Registrar.php:55-66`
 * for the reference pattern this class byte-mirrors).
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress;

defined( 'ABSPATH' ) || exit;

final class Category_Registrar {

	/**
	 * Back-compat alias — the frozen category slug lives on
	 * `MailerPress_Guard::CATEGORY` (single source of truth so ability
	 * classes and this registrar can never drift). Kept here so any code
	 * that referenced `Category_Registrar::CATEGORY_SLUG` still works.
	 */
	public const CATEGORY_SLUG = MailerPress_Guard::CATEGORY;

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register the ability category with WordPress core's Abilities API.
	 * Silent no-op when MailerPress is not loaded — matches the Elementor
	 * / Rank Math category-registrar pattern (category never advertises,
	 * abilities never instantiate, no operator-visible surface leak).
	 *
	 * Wire from `Main::load_hooks()` via:
	 *   $this->loader->add_action( 'wp_abilities_api_init', $registrar, 'register' );
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! MailerPress_Guard::is_available() ) {
			return;
		}
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return; // WordPress core is pre-6.5 (Abilities API missing).
		}
		wp_register_ability_category(
			MailerPress_Guard::CATEGORY,
			array(
				'label'       => MailerPress_Guard::CATEGORY_LABEL,
				'description' => __( 'Abilities for managing MailerPress: contacts + engagement history, campaigns + statistics, lists, tags, and destructive/scheduled sends. Gated on the MailerPress plugin being active.', 'devxpert-pro' ),
			)
		);
	}
}
