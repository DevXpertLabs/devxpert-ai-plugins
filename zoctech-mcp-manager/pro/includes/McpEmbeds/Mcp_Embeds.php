<?php
/**
 * The MCP embeds feature gate.
 *
 * One place answering "may this feature do anything right now?", so the
 * renderer, the block and the admin tab cannot disagree. The guard order
 * mirrors the stack already used for the access-control providers and the n8n
 * tab in `Main::load_hooks()`:
 *
 *   1. zoctech-mcp-manager present — this feature renders ITS connection
 *      methods and writes to ITS per-server meta table, so without it there is
 *      nothing to publish. Note `HostDependencies::is_usable()` returns true
 *      when the sibling is absent (it means "not outdated"), which is why the
 *      presence check is explicit here.
 *   2. Freemius licence — this is a paid feature.
 *   3. the site-wide operator toggle.
 *
 * Every failure is a silent no-op. Nothing here ever prints an upsell: an
 * unlicensed site renders an empty string into its page rather than leaking a
 * marketing message into published content.
 *
 * @package    Zoctech_Pro
 * @subpackage Includes\McpEmbeds
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Zoctech_Pro\Includes\McpEmbeds;

use Zoctech_Pro\Includes\HostDependencies;
use Zoctech_Pro\Includes\Integrations\GlobalIntegrationRegistry;

defined( 'ABSPATH' ) || exit;

final class Mcp_Embeds {

	/**
	 * Integration slug, used for the settings section and the toggle.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const SLUG = 'mcp-embeds';

	/**
	 * Stored option backing the toggle. Passed verbatim to the descriptor,
	 * never derived from the slug.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const OPTION = 'zoctech_pro_mcp_embeds_enabled';

	/**
	 * Developer override filter for the toggle.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const FILTER = 'zoctech_pro_mcp_embeds_enabled';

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
	 * Fails CLOSED. The registry ships in this plugin, so the class cannot
	 * realistically be missing — and returning true if it were would contradict
	 * the registry's own behaviour, which already resolves an unregistered
	 * descriptor to false. Of the two, closed is the right way for a feature
	 * that publishes to the front end to fail.
	 *
	 * @since 0.11.0
	 */
	public static function is_toggled_on(): bool {
		if ( ! class_exists( GlobalIntegrationRegistry::class ) ) {
			return false;
		}

		return GlobalIntegrationRegistry::is_enabled( self::SLUG );
	}
}
