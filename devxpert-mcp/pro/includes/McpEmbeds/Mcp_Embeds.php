<?php
/**
 * The MCP embeds feature gate.
 *
 * One place answering "may this feature do anything right now?", so the
 * renderer, the block and the admin tab cannot disagree. The guard order
 * mirrors the stack already used for the access-control providers and the n8n
 * tab in `Main::load_hooks()`:
 *
 *   1. devxpert-mcp present — this feature renders ITS connection
 *      methods and writes to ITS per-server meta table, so without it there is
 *      nothing to publish. Note `HostDependencies::is_usable()` returns true
 *      when the sibling is absent (it means "not outdated"), which is why the
 *      presence check is explicit here.
 *   2. the site-wide operator toggle.
 *
 * Every failure is a silent no-op: the site renders an empty string into its
 * page rather than an error message in published content.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\McpEmbeds
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\McpEmbeds;

use Devxpert_Pro\Includes\HostDependencies;
use Devxpert_Pro\Includes\Integrations\GlobalIntegrationRegistry;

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
	public const OPTION = 'devxpert_pro_mcp_embeds_enabled';

	/**
	 * Developer override filter for the toggle.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const FILTER = 'devxpert_pro_mcp_embeds_enabled';

	/**
	 * Is the feature usable on this site right now?
	 *
	 * @since 0.11.0
	 */
	public static function is_enabled(): bool {
		return self::host_is_present()
			&& self::is_toggled_on();
	}

	/**
	 * Is devxpert-mcp installed, active and not below the floor?
	 *
	 * @since 0.11.0
	 */
	public static function host_is_present(): bool {
		return HostDependencies::is_present( HostDependencies::MCP_MANAGER )
			&& HostDependencies::is_usable( HostDependencies::MCP_MANAGER );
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
