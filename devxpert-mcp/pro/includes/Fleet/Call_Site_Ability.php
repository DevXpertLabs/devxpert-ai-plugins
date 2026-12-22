<?php
/**
 * `fleet/call-site` — run one tool on one managed site.
 *
 * The execute step. `tool` and `arguments` go to the site verbatim: this hub
 * does not know what `toolset-database` is and must not learn, because that
 * ignorance is what lets Fleet work with any ability a managed site has today
 * or gains later, with no change here.
 *
 * ## Anything that changes the site is confirmed first
 *
 * {@see Ask_Sites_Ability} has always refused a write until the caller
 * repeats the call with `confirmed=true`. This did not, inherited from the
 * dispatcher's `call` action, so the same destructive tool was confirmed when
 * aimed at several sites and not when aimed at one.
 *
 * That asymmetry is settled here rather than preserved. Blast radius was the
 * argument for it and blast radius is the wrong measure: a confirmation
 * protects against the OPERATION, not the count. Dropping a client's database
 * is not safer for being one client's, and this is the more obvious ability to
 * reach for when an assistant has a single site in mind — so the unguarded
 * path was the one an ordinary call would find.
 *
 * Reads are untouched. `Risk` reads the forwarded tool's own annotations, so
 * nothing has to be configured per tool and a read still goes straight
 * through.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.3
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Call_Site_Ability {

	/**
	 * Ability name.
	 *
	 * @since 0.11.3
	 * @var   string
	 */
	public const SLUG = 'fleet/call-site';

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
				'label'               => __( 'Run a tool on one managed site', 'devxpert-mcp' ),
				'description'         => __( 'Run one of a managed site\'s own tools on that site, and return what it answered. Takes a site key from "fleet/list-sites" and a tool name from "fleet/site-tools" — read its schema with "fleet/tool-info" first rather than guessing arguments, because this reaches a live site. Anything that changes the site is refused on the first call and answered with what would run — show that to the person, then repeat with confirmed=true. To run the same tool across several sites at once, use "fleet/ask-sites" instead.', 'devxpert-mcp' ),
				'category'            => Ability_Support::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'site'      => array(
							'type'        => 'string',
							'description' => 'Site key from "fleet/list-sites".',
						),
						'tool'      => array(
							'type'        => 'string',
							'description' => 'Tool name as the managed site advertises it, e.g. "toolset-database".',
						),
						'arguments' => array(
							'type'        => 'object',
							'description' => 'Passed to the tool unchanged. This hub does not inspect it. Get the shape from "fleet/tool-info".',
						),
						'confirmed' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required for anything that changes the site. Call without it first: the reply says what would run and on which site — show that to the person, and repeat with confirmed=true only once they agree. Reads need no confirmation.',
						),
					),
					'required'             => array( 'site', 'tool' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( Ability_Support::class, 'can_dispatch' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'meta'                => Ability_Support::meta(
					// The honest annotation for "it depends" is the cautious
					// one. What this does is decided entirely by the tool it
					// forwards, and per-call risk is judged by `Risk`, which
					// reads the FORWARDED tool's own annotations.
					array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					)
				),
			)
		);
	}

	/**
	 * Forward one tool call.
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

		return self::forward( is_array( $input ) ? $input : array() );
	}

	/**
	 * Forward one tool call.
	 *
	 * Split from {@see self::execute()} so the behaviour can be tested without
	 * routing around the enablement gate, which a bare test site cannot pass.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function forward( array $input ) {
		$tool = isset( $input['tool'] ) ? trim( (string) $input['tool'] ) : '';

		if ( '' === $tool ) {
			return new WP_Error(
				'devxpert_pro_fleet_incomplete',
				__( 'A call needs both a site key and a tool name. Call "fleet/site-tools" for the names a site offers.', 'devxpert-mcp' ),
				array( 'status' => 400 )
			);
		}

		$site = Ability_Support::resolve_site( $input['site'] ?? null );

		if ( is_wp_error( $site ) ) {
			return $site;
		}

		$arguments = isset( $input['arguments'] ) && is_array( $input['arguments'] ) ? $input['arguments'] : array();

		// Anything that changes the site is described and refused until the
		// person has agreed — the same gate {@see Ask_Sites_Ability} applies,
		// and now on the same terms.
		//
		// The asymmetry this replaces was inherited from the dispatcher: one
		// site went through unconfirmed while several did not. The argument
		// for it was blast radius, and blast radius is the wrong measure. What
		// a confirmation protects against is the operation, not the count —
		// dropping a client's database is not safer for being one client's,
		// and `call-site` is the more obvious tool to reach for when an
		// assistant has one site in mind. The gap was reachable by writing the
		// ordinary call.
		//
		// `Risk` reads the FORWARDED tool's own annotations, so a read still
		// goes straight through and nothing has to be configured per tool.
		$risk = Risk::of( $tool, $arguments );

		if ( Risk::READ !== $risk && empty( $input['confirmed'] ) ) {
			return Ability_Support::confirmation_required( $tool, $risk, array( $site ), $arguments );
		}

		$result = Child_Client::call( $site, $tool, $arguments );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'site'       => (string) $site['key'],
			'tool'       => $tool,
			// Returned so an operator can find this exact call in the managed
			// site's own activity log, where it is recorded under the same id.
			'request_id' => $result['request_id'],
			'result'     => $result['result'],
		);
	}
}
