<?php
/**
 * `fleet/site-tools` — what one managed site can do.
 *
 * The discover step, and the answer to a problem the fleet used to have: the
 * site list told an assistant to "ask a site for its own tool list first" and
 * gave it nothing to ask with. Measured against a real child, every guess came
 * back as a transport error rather than "no such tool", so the instruction was
 * unfollowable and the closest guess failed the most confusingly.
 *
 * ## It does not make the hub less ignorant
 *
 * `tools/list` is a protocol method, so what comes back is the names and
 * schemas the child chose to publish. The hub still has no idea what any of
 * them do, which is the property that lets Fleet keep working with abilities a
 * managed site gains later.
 *
 * ## Names and descriptions, not schemas
 *
 * The child sends full input schemas and they are large enough to crowd out
 * the answer. An assistant choosing BETWEEN tools needs to know what each is
 * for; it needs the schema only once it has chosen. That second step is
 * {@see Tool_Info_Ability} — which is the part that used to be missing, and
 * which is why this one can stay short.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.3
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Site_Tools_Ability {

	/**
	 * Ability name.
	 *
	 * @since 0.11.3
	 * @var   string
	 */
	public const SLUG = 'fleet/site-tools';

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
				'label'               => __( 'See what a managed site can do', 'devxpert-pro' ),
				'description'         => __( 'List the tools one managed site offers, with a short description and what that site says about each tool\'s risk. Takes a site key from "fleet/list-sites". This hub does not know what any site offers and the tools differ between sites, so ask rather than guessing a name. Then call "fleet/tool-info" for one tool\'s full input schema, and "fleet/call-site" to run it. Reads only; changes nothing.', 'devxpert-pro' ),
				'category'            => Ability_Support::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'site' => array(
							'type'        => 'string',
							'description' => 'Site key from "fleet/list-sites".',
						),
					),
					'required'             => array( 'site' ),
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
	 * Ask the site what it offers.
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

		return self::tools_for( is_array( $input ) ? $input : array() );
	}

	/**
	 * Ask the site what it offers.
	 *
	 * Split from {@see self::execute()} so the behaviour can be tested without
	 * routing around the enablement gate, which a bare test site cannot pass.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function tools_for( array $input ) {
		$site = Ability_Support::resolve_site( $input['site'] ?? null );

		if ( is_wp_error( $site ) ) {
			return $site;
		}

		$listed = Ability_Support::fetch_tools( $site );

		if ( is_wp_error( $listed ) ) {
			return $listed;
		}

		$tools = array();

		foreach ( $listed as $tool ) {
			if ( ! is_array( $tool ) || ! isset( $tool['name'] ) ) {
				continue;
			}

			$entry = array(
				'tool'        => (string) $tool['name'],
				'description' => isset( $tool['description'] ) ? (string) $tool['description'] : '',
			);

			$flags = Ability_Support::annotation_flags( $tool );

			if ( array() !== $flags ) {
				$entry['flags'] = $flags;
			}

			$tools[] = $entry;
		}

		return array(
			'site'  => (string) $site['key'],
			'label' => (string) $site['label'],
			'count' => count( $tools ),
			'tools' => $tools,
			'hint'  => __( 'Call "fleet/tool-info" with this site and one of these tool names for its full input schema, then "fleet/call-site" to run it here or "fleet/ask-sites" to run it across several. Sites do not all offer the same tools — check another with "fleet/site-tools" rather than assuming. Where "flags" is missing the site published nothing about that tool\'s risk; it does not mean the tool is safe.', 'devxpert-pro' ),
		);
	}
}
