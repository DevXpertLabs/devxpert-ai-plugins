<?php
/**
 * Contract every per-plugin ability integration MUST implement.
 *
 * One implementation lives per host plugin under `includes/Abilities/<Plugin>/`.
 * The top-level `Devxpert_Pro_Abilities_Bootstrap` iterates a registry of
 * these and delegates the three lifecycle steps.
 *
 * Adding a new integration (e.g. BuddyBoss, WooCommerce, MailPoet):
 *   1. Create `includes/Abilities/BuddyBoss/BuddyBoss_Bootstrap.php`
 *      that implements this interface.
 *   2. Add one line to `Devxpert_Pro_Abilities_Bootstrap::integrations()`.
 *   3. (Optional) Add ability + category classes under `includes/Abilities/BuddyBoss/`.
 *
 * Third-party plugins can register their own integration bootstraps via
 * the `devxpert_pro_ability_integrations` filter — no code change to
 * devxpert-pro required.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Abilities\Contracts
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\Contracts;

defined( 'ABSPATH' ) || exit;

interface Integration_Bootstrap {

	/**
	 * Cheap `class_exists` probe on the host plugin's canonical class.
	 *
	 * Called AFTER `plugins_loaded` (from an `init`-timed callback) so
	 * every host plugin has had a chance to load. Must NOT call any host-
	 * plugin API — only test for presence.
	 *
	 * @return bool True if the host plugin is loaded, false otherwise.
	 */
	public function is_available(): bool;

	/**
	 * Register the ability category with WordPress core's Abilities API.
	 *
	 * Called on `wp_abilities_api_init`. Implementations SHOULD self-guard
	 * on `is_available()` and `function_exists( 'wp_register_ability_category' )`
	 * so the category never advertises on sites without the host plugin
	 * (or on pre-6.5 WP cores).
	 *
	 * @return void
	 */
	public function register_category(): void;

	/**
	 * Instantiate every ability class this integration exposes.
	 *
	 * Only called after `is_available()` returns true, so implementations
	 * can `new` the ability classes directly without a per-line probe.
	 * Each `new` triggers the parent `Ability_Definition::__construct`
	 * hook onto the abilities-manager collection filter.
	 *
	 * @return void
	 */
	public function register_abilities(): void;
}
