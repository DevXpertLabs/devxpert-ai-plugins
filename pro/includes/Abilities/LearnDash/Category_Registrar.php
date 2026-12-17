<?php
/**
 * Registers the LearnDash ability category with WordPress core's Abilities
 * API. Gated on the LearnDash-loaded probe so the category never advertises
 * on sites without LearnDash.
 *
 * Byte-mirror of the GeoDirectory registrar (Feature 022).
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash;

defined( 'ABSPATH' ) || exit;

final class Category_Registrar {

	/**
	 * Back-compat alias — the frozen slug lives on `LearnDash_Guard::CATEGORY`
	 * so ability classes and this registrar can never drift.
	 */
	public const CATEGORY_SLUG = LearnDash_Guard::CATEGORY;

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Register the ability category. Silent no-op when LearnDash is not
	 * loaded, matching the GeoDirectory / MailerPress registrar pattern.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! LearnDash_Guard::is_available() ) {
			return;
		}
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return; // Core predates the Abilities API.
		}
		wp_register_ability_category(
			LearnDash_Guard::CATEGORY,
			array(
				'label'       => LearnDash_Guard::CATEGORY_LABEL,
				'description' => __( 'Abilities for managing a LearnDash LMS: courses and the lessons, topics, quizzes and questions they are built from; who is enrolled and how far they have progressed; groups, their members and their leaders; and quiz and activity reporting. Extends to LearnDash achievements and certificate templates when those add-ons are active. Gated on the LearnDash LMS plugin being active.', 'devxpert-pro' ),
			)
		);
	}
}
