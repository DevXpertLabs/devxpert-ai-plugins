<?php
/**
 * Registers the BuddyBoss ability category with WordPress core's Abilities
 * API. Gated on the BuddyBoss-loaded probe so the category never advertises
 * on sites without BuddyBoss.
 *
 * Byte-mirror of the LearnDash registrar (Feature 025).
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss;

defined( 'ABSPATH' ) || exit;

final class Category_Registrar {

	/**
	 * Back-compat alias — the frozen slug lives on `BuddyBoss_Guard::CATEGORY`
	 * so ability classes and this registrar can never drift.
	 */
	public const CATEGORY_SLUG = BuddyBoss_Guard::CATEGORY;

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Register the ability category. Silent no-op when BuddyBoss is not
	 * loaded, matching the LearnDash / GeoDirectory registrar pattern.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! BuddyBoss_Guard::is_available() ) {
			return;
		}
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return; // Core predates the Abilities API.
		}
		wp_register_ability_category(
			BuddyBoss_Guard::CATEGORY,
			array(
				'label'       => BuddyBoss_Guard::CATEGORY_LABEL,
				'description' => __( 'Abilities for running a BuddyBoss community: members and their profile fields, activity feeds and reactions, social groups and their membership, private messages, connections, media and documents, forum discussions, notifications, invites and member blocking, plus community reporting. Gated on the BuddyBoss Platform plugin being active, and on each individual component being switched on.', 'devxpert-pro' ),
			)
		);
	}
}
