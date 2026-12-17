<?php
/**
 * `fleet/tool-info` — one managed tool's full input schema.
 *
 * ## The step that was missing
 *
 * Fleet had a discover step and an execute step and nothing between them.
 * {@see Site_Tools_Ability} deliberately drops the input schemas, because they
 * are large enough to crowd out the answer when an assistant is still choosing
 * between tools — and the old comment that justified it said the assistant
 * "gets the schema from the child when it calls one".
 *
 * That is learning a schema by calling blind and reading the failure. It costs
 * a round trip to somebody else's production site, and on a tool that changes
 * things a malformed first attempt is not a free question. Every MCP surface
 * an assistant already knows has a middle step for exactly this reason;
 * `mcp-adapter/get-ability-info` is the one on every managed site.
 *
 * ## Costs nothing new
 *
 * The child publishes names, descriptions, annotations and schemas in one
 * `tools/list` answer, and the hub was already fetching all of it and throwing
 * the schemas away. This keeps one.
 *
 * ## An unknown tool names the real ones
 *
 * A misremembered tool name is the common failure, and the hub is holding the
 * correct list at the moment it finds out. Returning that list turns a dead
 * end into the answer.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.3
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Tool_Info_Ability {

	/**
	 * Ability name.
	 *
	 * @since 0.11.3
	 * @var   string
	 */
	public const SLUG = 'fleet/tool-info';

	/**
	 * Names offered back when a tool is not found, before the list is cut.
	 *
	 * A busy child can publish a lot of tools, and a suggestion list long
	 * enough to crowd out the error stops being a suggestion.
	 *
	 * @since 0.11.3
	 * @var   int
	 */
	public const MAX_SUGGESTIONS = 40;

	/**
	 * Register the ability. Loader-wired from Main.php.
	 *
	 * @since  0.11.3
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			self::SLUG,
			array(
				'label'               => __( 'Read a managed tool\'s input schema', 'devxpert-pro' ),
				'description'         => __( 'Get one tool\'s full input schema from a managed site, so a call can be built correctly the first time. Takes a site key from "fleet/list-sites" and a tool name from "fleet/site-tools". Use this before "fleet/call-site" or "fleet/ask-sites" rather than guessing at arguments — a malformed call reaches someone else\'s live site. Reads only; changes nothing.', 'devxpert-pro' ),
				'category'            => Ability_Support::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'site' => array(
							'type'        => 'string',
							'description' => 'Site key from "fleet/list-sites".',
						),
						'tool' => array(
							'type'        => 'string',
							'description' => 'Tool name exactly as that site advertises it, e.g. "toolset-database".',
						),
					),
					'required'             => array( 'site', 'tool' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( Ability_Support::class, 'can_dispatch' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'meta'                => Ability_Support::meta(
					array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					)
				),
			)
		);
	}

	/**
	 * Fetch the schema.
	 *
	 * @since  0.11.3
	 * @param  mixed $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute( $input ) {
		$refused = Ability_Support::gate();

		if ( null !== $refused ) {
			return $refused;
		}

		return self::info_for( is_array( $input ) ? $input : array() );
	}

	/**
	 * Fetch the schema.
	 *
	 * Split from {@see self::execute()} so the behaviour can be tested without
	 * routing around the enablement gate, which a bare test site cannot pass.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function info_for( array $input ) {
		$want = isset( $input['tool'] ) ? trim( (string) $input['tool'] ) : '';

		if ( '' === $want ) {
			return new WP_Error(
				'devxpert_pro_fleet_no_tool',
				__( 'Name the tool to describe. Call "fleet/site-tools" for the names this site offers.', 'devxpert-pro' ),
				array( 'status' => 400 )
			);
		}

		$site = Ability_Support::resolve_site( $input['site'] ?? null );

		if ( is_wp_error( $site ) ) {
			return $site;
		}

		$listed = Ability_Support::fetch_tools( $site );

		if ( is_wp_error( $listed ) ) {
			return $listed;
		}

		$names = array();

		foreach ( $listed as $tool ) {
			if ( ! is_array( $tool ) || ! isset( $tool['name'] ) ) {
				continue;
			}

			$name    = (string) $tool['name'];
			$names[] = $name;

			if ( $name !== $want ) {
				continue;
			}

			return self::describe( $site, $tool, $name );
		}

		return self::not_found( $site, $want, $names );
	}

	/**
	 * One tool, as the child published it.
	 *
	 * The schema is relayed unchanged. The hub does not understand it and must
	 * not start: that ignorance is what lets Fleet keep working with abilities
	 * a managed site gains later.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $site Roster row.
	 * @param  array<string, mixed> $tool The child's `tools/list` entry.
	 * @param  string               $name Tool name.
	 * @return array<string, mixed>
	 */
	private static function describe( array $site, array $tool, string $name ): array {
		$info = array(
			'site'        => (string) $site['key'],
			'label'       => (string) $site['label'],
			'tool'        => $name,
			'description' => isset( $tool['description'] ) ? (string) $tool['description'] : '',
		);

		$flags = Ability_Support::annotation_flags( $tool );

		if ( array() !== $flags ) {
			$info['flags'] = $flags;
		}

		// `inputSchema` is what MCP calls it on the wire. Reported under the
		// name this plugin's own abilities use, so an assistant reading a
		// fleet reply and a local one is not told the same thing twice in two
		// vocabularies.
		if ( isset( $tool['inputSchema'] ) && is_array( $tool['inputSchema'] ) ) {
			$info['input_schema'] = $tool['inputSchema'];
		}

		if ( isset( $tool['outputSchema'] ) && is_array( $tool['outputSchema'] ) ) {
			$info['output_schema'] = $tool['outputSchema'];
		}

		if ( ! isset( $info['input_schema'] ) ) {
			$info['note'] = __( 'This site published no input schema for that tool. Build the call from the description, and expect the site itself to reject anything it does not accept.', 'devxpert-pro' );
		}

		$info['hint'] = __( 'Run it with "fleet/call-site" on this site, or "fleet/ask-sites" across several. Anything that changes a site needs confirmed=true on a second call.', 'devxpert-pro' );

		return $info;
	}

	/**
	 * A tool this site does not offer, answered with the ones it does.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $site  Roster row.
	 * @param  string               $want  Tool asked for.
	 * @param  array<int, string>   $names Tools the site actually published.
	 * @return WP_Error
	 */
	private static function not_found( array $site, string $want, array $names ): WP_Error {
		$shown = array_slice( $names, 0, self::MAX_SUGGESTIONS );

		$message = sprintf(
			/* translators: 1: tool name asked for, 2: site label. */
			__( '%1$s does not offer a tool called "%2$s".', 'devxpert-pro' ),
			(string) $site['label'],
			$want
		);

		if ( array() !== $shown ) {
			$message .= ' ' . sprintf(
				/* translators: %s: comma-separated tool names. */
				__( 'It offers: %s.', 'devxpert-pro' ),
				implode( ', ', $shown )
			);
		}

		if ( count( $names ) > count( $shown ) ) {
			$message .= ' ' . __( 'That list is cut short — call "fleet/site-tools" for all of them.', 'devxpert-pro' );
		}

		return new WP_Error(
			'devxpert_pro_fleet_unknown_tool',
			$message,
			array(
				'status' => 404,
				'tools'  => $shown,
			)
		);
	}
}
