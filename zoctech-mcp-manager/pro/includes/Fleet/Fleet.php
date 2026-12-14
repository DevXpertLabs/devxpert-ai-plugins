<?php
/**
 * The Fleet feature gate.
 *
 * One place answering "may this site manage other sites right now?", so the
 * admin page, the ability and the forwarder cannot disagree. The guard order
 * mirrors the stack already used by {@see \Zoctech_Pro\Includes\McpEmbeds\Mcp_Embeds}:
 *
 *   1. zoctech-mcp-manager present — Fleet abilities are served through its
 *      MCP stack, so without it there is nothing to attach them to.
 *   2. Freemius licence — this is the paid half of the feature. The free
 *      plugin lets a site BE managed; this lets one manage others.
 *   3. the site-wide operator toggle.
 *
 * Every failure is a silent no-op. An unlicensed site shows no Fleet menu and
 * registers no ability rather than advertising a feature it cannot run.
 *
 * @package    Zoctech_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Zoctech_Pro\Includes\Fleet;

use Zoctech_Pro\Includes\HostDependencies;
use Zoctech_Pro\Includes\Integrations\GlobalIntegrationRegistry;

defined( 'ABSPATH' ) || exit;

final class Fleet {

	/**
	 * Integration slug, used for the settings section and the toggle.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const SLUG = 'fleet';

	/**
	 * Stored option backing the toggle. Passed verbatim to the descriptor,
	 * never derived from the slug.
	 *
	 * Named under `zoctech_pro_` so `uninstall.php`'s existing sweep picks
	 * it up — unlike `zoctech_n8n_enabled`, which that sweep misses.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const OPTION = 'zoctech_pro_fleet_enabled';

	/**
	 * Developer override filter for the toggle.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const FILTER = 'zoctech_pro_fleet_enabled';

	/**
	 * Admin page slug for Zoctech → Fleet.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const PAGE_SLUG = 'zoctech-pro-fleet';

	/**
	 * Is the feature usable on this site right now?
	 *
	 * @since 0.11.0
	 */
	public static function is_enabled(): bool {
		return self::host_is_present()
			&& self::is_licensed()
			&& self::is_toggled_on();
	}

	/**
	 * Is zoctech-mcp-manager installed, active and not below the floor?
	 *
	 * @since 0.11.0
	 */
	public static function host_is_present(): bool {
		return HostDependencies::is_present( HostDependencies::MCP_MANAGER )
			&& HostDependencies::is_usable( HostDependencies::MCP_MANAGER );
	}

	/**
	 * Does this install carry a usable Pro licence?
	 *
	 * Null-safe: `zoctech_pro()` returns null when the vendored Freemius SDK
	 * is missing, which must not fatal.
	 *
	 * @since 0.11.0
	 */
	public static function is_licensed(): bool {
		$fs = function_exists( 'zoctech_pro' ) ? \zoctech_pro() : null;

		return null !== $fs && $fs->can_use_premium_code();
	}

	/**
	 * Has the operator switched the feature on?
	 *
	 * Fails CLOSED, matching the registry's own behaviour for an
	 * unregistered descriptor. For a feature that reaches out to other
	 * people's websites, closed is the only defensible way to fail.
	 *
	 * @since 0.11.0
	 */
	public static function is_toggled_on(): bool {
		if ( ! class_exists( GlobalIntegrationRegistry::class ) ) {
			return false;
		}

		return GlobalIntegrationRegistry::is_enabled( self::SLUG );
	}

	/**
	 * How this hub identifies itself to the sites it manages.
	 *
	 * Sent as the User-Agent on every forwarded call and recorded in each
	 * child's own activity log, so a client can always see which hub reached
	 * their site — the one piece of attribution the stateless transport does
	 * not carry by itself.
	 *
	 * @since 0.11.0
	 */
	public static function user_agent(): string {
		return sprintf(
			'Zoctech Fleet/%1$s (%2$s)',
			defined( 'ZOCTECH_PRO_VERSION' ) ? ZOCTECH_PRO_VERSION : '0',
			home_url()
		);
	}
}
