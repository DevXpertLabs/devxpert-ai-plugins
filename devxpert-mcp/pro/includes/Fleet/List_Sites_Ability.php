<?php
/**
 * `fleet/list-sites` — what this hub manages.
 *
 * ## It is the entry point
 *
 * Nothing else in the fleet can be used without a site key, and this is the
 * only thing that hands them out. {@see Site_Tools_Ability},
 * {@see Tool_Info_Ability}, {@see Call_Site_Ability},
 * {@see Ask_Sites_Ability} and {@see Remove_Site_Ability} all refer back to
 * it, and so do the per-server instructions.
 *
 * ## Why it is not an action on a dispatcher
 *
 * It was one, until the rest of the fleet stopped being a dispatcher. Reading
 * the roster forwards nothing: it answers from a local table without leaving
 * this site, so it can be annotated honestly as readonly — which the thing
 * that relays other people's tools never could.
 *
 * ## Carries no credential
 *
 * A roster row holds the sealed private key for its pairing and the host key
 * it authenticates with. An AI needs the key to address a site and the label
 * to talk about it; the rest is this hub's business. The allowlist below is
 * the only thing between those secrets and a transcript.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.3
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class List_Sites_Ability {

	/**
	 * Ability name.
	 *
	 * Verb-noun, like its siblings `fleet/add-site` and `fleet/remove-site`.
	 *
	 * @since 0.11.3
	 * @var   string
	 */
	public const SLUG = 'fleet/list-sites';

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
				'label'               => __( 'List the sites in this fleet', 'devxpert-mcp' ),
				'description'         => __( 'List the other WordPress sites this one manages, with the site key for each. Start here: every other fleet operation needs a site key, and this is what hands them out. Takes no input. Reads only; changes nothing.', 'devxpert-mcp' ),
				'category'            => Ability_Support::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					// A zero-argument call needs this, or clients that send
					// nothing at all fail schema validation before arriving.
					'default'              => array(),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( Ability_Support::class, 'can_dispatch' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'meta'                => Ability_Support::meta(
					// Honest, because this one knows what it does: it reads a
					// local table.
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
	 * List the managed sites.
	 *
	 * @since  0.11.3
	 * @param  mixed $input Ignored; this takes none.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute( $input = array() ) {
		unset( $input );

		$refused = Ability_Support::gate();

		if ( null !== $refused ) {
			return $refused;
		}

		return self::listing();
	}

	/**
	 * The roster, trimmed to what a caller may see.
	 *
	 * Separate from {@see self::execute()} so the shape can be tested without
	 * routing around the enablement gate, which a bare test site cannot pass.
	 *
	 * @since  0.11.3
	 * @return array<string, mixed>
	 */
	private static function listing(): array {
		$sites = array();

		foreach ( Roster::all() as $site ) {
			$sites[] = array(
				'site'        => $site['key'],
				'label'       => $site['label'],
				'url'         => $site['url'],
				'last_status' => '' !== $site['last_status'] ? $site['last_status'] : 'never_called',
			);
		}

		if ( array() === $sites ) {
			return array(
				'count' => 0,
				'sites' => array(),
				'hint'  => __( 'This hub manages no sites yet. Use "fleet/add-site" with a site address and the security ID from that site\'s Fleet screen to add one.', 'devxpert-mcp' ),
			);
		}

		return array(
			'count' => count( $sites ),
			'sites' => $sites,
			'hint'  => __( 'Call "fleet/site-tools" with one of these site keys to see what that site can do — this hub does not know, and the tools differ between sites. Then "fleet/tool-info" for a tool\'s schema, and "fleet/call-site" to run it on one site or "fleet/ask-sites" across several.', 'devxpert-mcp' ),
		);
	}
}
