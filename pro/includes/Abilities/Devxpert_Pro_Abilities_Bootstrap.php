<?php
/**
 * Top-level orchestrator for devxpert-pro's ability suite.
 *
 * Holds a registry of `Integration_Bootstrap` instances (one per host plugin —
 * MailerPress today; BuddyBoss, WooCommerce, MailPoet, EDD, etc. later) and
 * delegates the three lifecycle steps to each:
 *
 *   - `register_category_callbacks( Loader $loader )` hooks each integration's
 *     `register_category` onto `wp_abilities_api_init`.
 *
 *   - `register_abilities()` runs on `init @ 20` (via `Main.php`). For each
 *     integration whose `is_available()` probe returns true it calls
 *     `register_abilities()`. Silent no-op for absent host plugins.
 *
 * Two extension surfaces for third-party plugins that want to piggy-back on
 * this suite WITHOUT patching devxpert-pro:
 *
 *   - `devxpert_pro_ability_integrations` filter — return an augmented array
 *     of `Integration_Bootstrap` instances. Non-conforming items are dropped.
 *
 *   - `devxpert_pro_register_abilities` action — fires after the built-in
 *     integrations have registered. Suitable for one-off ability registrations
 *     that don't need a full Bootstrap class.
 *
 * Adding a first-party integration (e.g. BuddyBoss):
 *   1. Create `includes/Abilities/BuddyBoss/BuddyBoss_Bootstrap.php` implementing
 *      `\Devxpert_Pro\Includes\Abilities\Contracts\Integration_Bootstrap`.
 *   2. Add one line to `integrations()` below:
 *        `BuddyBoss\BuddyBoss_Bootstrap::instance(),`
 *
 * @license    GPL-2.0-or-later
 * @package    Devxpert_Pro
 * @subpackage Includes\Abilities
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities;

use Devxpert_Pro\Includes\Abilities\Contracts\Integration_Bootstrap;
use Devxpert_Pro\Includes\Loader;

defined( 'ABSPATH' ) || exit;

final class Devxpert_Pro_Abilities_Bootstrap {

	/**
	 * FQN of the base class every ability in this suite extends. Provided by
	 * the sibling `devxpert-abilities-manager` plugin. If that plugin is
	 * inactive at `plugins_loaded @ 20` time this class is null, and merely
	 * instantiating an ability class (via `new SomeAbility()` in an
	 * Integration_Bootstrap's `register_abilities()`) triggers the autoloader,
	 * which loads the ability file, which fatal-errors on the `extends` clause
	 * because the parent class doesn't exist. Guarding at THIS layer is the
	 * only safe place — individual Integration_Bootstrap classes cannot
	 * defensively check because reaching them means the ability file has
	 * already been loaded.
	 */
	private const REQUIRED_ABILITIES_MANAGER_CLASS = '\\Devxpert_Abilities_Manager\\Includes\\Modules\\Library\\Ability_Definition';

	/**
	 * The toolset-declaration interface the three `*_Toolset` classes implement.
	 *
	 * Same leading-backslash rule as REQUIRED_ABILITIES_MANAGER_CLASS: without it `interface_exists`
	 * resolves relative to this namespace and always returns false.
	 *
	 * @since 0.9.14
	 * @var   string
	 */
	private const TOOLSET_INTERFACE = '\\Devxpert_Abilities_Manager\\Includes\\Abilities\\Integrations\\Devxpert_Toolset_Integration';

	private static ?self $instance = null;

	/**
	 * Lazily-built + memoized integration list. Populated by `integrations()`
	 * on first use so the `devxpert_pro_ability_integrations` filter fires
	 * only once per request.
	 *
	 * @var Integration_Bootstrap[]|null
	 */
	private ?array $integrations = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Hook every integration's `register_category` onto the WP core Abilities
	 * API init action. Each integration self-guards on its host plugin's
	 * presence, so registering the callback unconditionally is safe — the
	 * probe runs at hook-fire time.
	 *
	 * @param Loader $loader Shared hook loader.
	 * @return void
	 */
	public function register_category_callbacks( Loader $loader ): void {
		if ( ! self::has_abilities_manager() ) {
			// Sibling plugin inactive — every category registrar delegates
			// to abilities-manager helpers eventually, and there's nothing to
			// categorize because no abilities will register in the sibling
			// path either. Silent no-op; the admin notice tells the operator.
			return;
		}

		foreach ( $this->integrations() as $integration ) {
			// WP core's Abilities API requires ability CATEGORIES to be registered
			// on `wp_abilities_api_categories_init` — a distinct hook from the
			// `wp_abilities_api_init` action used for the abilities themselves.
			// `wp_register_ability_category()` throws _doing_it_wrong() (and the
			// category is silently discarded) if called outside this hook —
			// see wp-abilities-api/includes/abilities-api.php:461. When the
			// category doesn't exist, WP core rejects every `wp_register_ability()`
			// call whose args declare that category, and our abilities never
			// appear on the mcp-manager Abilities table.
			$loader->add_action(
				'wp_abilities_api_categories_init',
				$integration,
				'register_category'
			);
		}
	}

	/**
	 * Instantiate ability classes for every integration whose host plugin is
	 * active on this site. Called from an `init @ 20` hook wired in `Main.php`
	 * so host plugins have finished loading before the probe runs.
	 *
	 * Ends by firing the `devxpert_pro_register_abilities` action so
	 * third-party plugins can register one-off abilities that don't warrant a
	 * full Integration_Bootstrap implementation.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
		if ( ! self::has_abilities_manager() ) {
			// CRITICAL guard: without this, instantiating ANY ability class
			// (e.g. `new Contacts\List_Contacts()` inside
			// MailerPress_Bootstrap::register_abilities()) triggers the
			// autoloader, which loads the ability file, which fatal-errors on
			// its `extends Ability_Definition` clause because the base class
			// lives in the sibling plugin.
			//
			// This mirrors D12 (dependency-notice-not-die pattern): the plugin
			// activates cleanly and no-ops its premium features rather than
			// blocking activation via wp_die. `render_abilities_manager_missing_notice()`
			// on Main.php surfaces an install/activate CTA.
			//
			// Do NOT remove the leading backslash on REQUIRED_ABILITIES_MANAGER_CLASS
			// — without it, `class_exists` resolves relative to the current
			// namespace and always returns false, silently no-op'ing every
			// ability suite on every request even when the sibling IS active.
			return;
		}

		foreach ( $this->integrations() as $integration ) {
			if ( $integration->is_available() ) {
				$integration->register_abilities();
			}
		}

		/**
		 * Fires after devxpert-pro has registered every built-in and
		 * filter-registered integration. Prefer registering an
		 * `Integration_Bootstrap` via the
		 * `devxpert_pro_ability_integrations` filter for anything larger
		 * than a handful of abilities — this action is intended for
		 * lightweight one-offs.
		 *
		 * @since 0.10.0
		 * @param self $bootstrap The orchestrator instance (informational).
		 */
		do_action( 'devxpert_pro_register_abilities', $this );
	}

	/**
	 * Build (once) and return the registered integrations. Third-party
	 * plugins can inject their own `Integration_Bootstrap` instances via the
	 * `devxpert_pro_ability_integrations` filter; any filter return value
	 * that is not an instance of the contract is dropped silently to prevent
	 * a rogue plugin from fataling ability init for everyone.
	 *
	 * @return Integration_Bootstrap[]
	 */
	/**
	 * Declare one toolset per integration on the abilities manager's
	 * `devxpert_toolset_integrations` filter.
	 *
	 * Without this, devxpert-pro's abilities are visible but not dispatchable. The manager derives
	 * its group map from whatever `meta.devxpert.tab_group` values it finds, so the three groups
	 * appear as admin tabs on their own — but
	 * `Devxpert_Core_Abilities_Bootstrap::register_integration_toolsets()` builds one MCP dispatcher
	 * per *declared* integration, not per derived group. An undeclared group is therefore a tab with
	 * no `toolset/*` tool behind it, and every ability in it is unreachable by an assistant. That is
	 * the same defect the manager fixed for host-registered abilities in its issue #184; this is the
	 * companion-plugin half of it.
	 *
	 * Registered through the filter rather than by editing the manager: that seam exists precisely so
	 * a companion plugin owns its own integrations (Module Contract #4), and using it keeps the
	 * manager free of any knowledge of MailerPress or GeoDirectory.
	 *
	 * The manager-present probe lives INSIDE the callback, not at the point the filter is attached.
	 * Attaching a filter early is safe; deciding at attach time whether to attach it is not, because
	 * plugin load order is not guaranteed and a probe that runs too early silently drops all three
	 * declarations for the whole request. The `interface_exists()` guard is the belt to that braces:
	 * the filter is only ever applied by the manager, so the interface is always loaded by the time
	 * this runs, but a bare `implements` on a missing interface is a fatal error and this method is
	 * the only place those three classes are instantiated.
	 *
	 * @since  0.9.14
	 * @param  mixed $integrations Integrations declared so far.
	 * @return mixed The list with devxpert-pro's three appended.
	 */
	public function declare_toolsets( $integrations ) {
		if ( ! is_array( $integrations ) ) {
			return $integrations;
		}

		if ( ! self::has_abilities_manager() ) {
			return $integrations;
		}

		if ( ! interface_exists( self::TOOLSET_INTERFACE ) ) {
			return $integrations;
		}

		// Declared unconditionally, NOT gated on is_available(). The manager keeps inactive
		// integrations on purpose — their dispatcher suppresses itself once the group turns out
		// empty — and filtering here would instead make the group unrecognised the moment a host
		// plugin was deactivated mid-request.
		$integrations[] = new MailerPress\MailerPress_Toolset();
		$integrations[] = new MailerPressPro\MailerPress_Pro_Toolset();
		$integrations[] = new GeoDirectory\GeoDirectory_Toolset();
		$integrations[] = new LearnDash\LearnDash_Toolset();
		$integrations[] = new BuddyBoss\BuddyBoss_Toolset();

		return $integrations;
	}

	/**
	 * Sibling-plugin probe. True when `devxpert-abilities-manager` is active
	 * AND its `Ability_Definition` base class has autoloaded. Used to guard
	 * every entry point that would otherwise trigger the autoloader on an
	 * ability class whose `extends` clause needs the base to exist.
	 *
	 * Kept static + public so unit tests can grep for the exact call.
	 *
	 * @return bool
	 */
	public static function has_abilities_manager(): bool {
		return class_exists( self::REQUIRED_ABILITIES_MANAGER_CLASS );
	}

	private function integrations(): array {
		if ( null !== $this->integrations ) {
			return $this->integrations;
		}

		$defaults = array(
			MailerPress\MailerPress_Bootstrap::instance(),
			MailerPressPro\MailerPress_Pro_Bootstrap::instance(),
			GeoDirectory\GeoDirectory_Bootstrap::instance(),
			LearnDash\LearnDash_Bootstrap::instance(),
			BuddyBoss\BuddyBoss_Bootstrap::instance(),
			// Future integrations go here — one line each:
			// WooCommerce\WooCommerce_Bootstrap::instance(),
			// MailPoet\MailPoet_Bootstrap::instance(),
		);

		/**
		 * Filter the list of `Integration_Bootstrap` instances devxpert-pro
		 * will invoke. Return an augmented array — additions must implement
		 * `\Devxpert_Pro\Includes\Abilities\Contracts\Integration_Bootstrap`
		 * or they will be dropped.
		 *
		 * @since 0.10.0
		 * @param Integration_Bootstrap[] $defaults Built-in integrations.
		 */
		$filtered = apply_filters( 'devxpert_pro_ability_integrations', $defaults );

		$this->integrations = array();
		foreach ( (array) $filtered as $candidate ) {
			if ( $candidate instanceof Integration_Bootstrap ) {
				$this->integrations[] = $candidate;
			}
		}

		return $this->integrations;
	}
}
