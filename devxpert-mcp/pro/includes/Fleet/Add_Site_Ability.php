<?php
/**
 * `fleet/add-site` — pair a WordPress site with this hub.
 *
 * ## Why this is not a fifth action on `toolset/fleet`
 *
 * Fleet used to be one ability with an `action` enum, and pairing was the
 * worst possible fit for it: every other action forwarded a call to a site
 * already in the roster, while this one does its work here and is the only
 * fleet operation that can run when the roster is still empty. It would have
 * been an action that ignored every other field in that schema.
 *
 * ## What it is for
 *
 * The site being added shows a twelve-character security ID on its Fleet tab.
 * Today an operator carries that ID between two browser tabs. With this, the
 * site can print a short prompt instead, and whoever is talking to this hub
 * pastes it — one call, no admin screen.
 *
 * ## Two calls, always
 *
 * Pairing grants this hub standing control over another site, so a call
 * without `confirmed` changes nothing and answers with the host it is about
 * to pair. Only the second call acts. The schema cannot enforce a two-step on
 * its own, so {@see self::execute()} does.
 *
 * Note what the preview can and cannot say. The site's NAME arrives in the
 * registration response, so before the call this hub knows only the hostname.
 * The preview says the hostname and does not pretend to more.
 *
 * ## Registered on core's Abilities API, not the add-on's
 *
 * Same reason as its sibling: a hub has no use for devxpert-abilities-manager,
 * only the sites it manages do, so this calls `wp_register_ability()` directly.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.3
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Add_Site_Ability {

	/**
	 * Ability name.
	 *
	 * Verb-noun, matching the ecosystem (`mcp-manager/query-logs`,
	 * `file-manager/read-file`) and this hub's own vocabulary — `toolset/fleet`
	 * describes itself as "manage other WordPress sites from this one", so
	 * "add a site" is the phrase already in use. `fleet/pair-site` was the
	 * alternative and was rejected: a model matching a person's "add this site
	 * to my fleet" reaches for `add`, and "pairing" appears nowhere a caller
	 * can see.
	 *
	 * @since 0.11.3
	 * @var   string
	 */
	public const SLUG = 'fleet/add-site';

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
				'label'               => __( 'Add a site to this fleet', 'devxpert-mcp' ),
				'description'         => __( 'Pair another WordPress site with this hub so it can be managed from here. Needs the site\'s address and the twelve-character security ID shown on that site\'s Fleet screen. Call it once without "confirmed" to see which site would be added and change nothing, then again with confirmed set to true to actually pair it. Once paired, use the fleet tool\'s "tools" and "call" actions to work with the site.', 'devxpert-mcp' ),
				'category'            => Ability_Support::CATEGORY,
				'input_schema'        => self::input_schema(),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( Ability_Support::class, 'can_dispatch' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'meta'                => array(
					// Annotated honestly rather than cautiously, because this
					// one knows exactly what it does — unlike the abilities
					// that relay someone else's tool. Idempotent because
					// pairing a site already in
					// the roster re-runs the handshake and lands on the same
					// row rather than creating a second one.
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'devxpert'    => array(
						'tab_group' => Ability_Support::TAB_GROUP,
					),
					'mcp'         => array(
						// Tool-level promotion through
						// `devxpert_mcp_tool_abilities` is what
						// exposes this. Setting `public` as well would
						// advertise it a second time through
						// discover-abilities.
						'public' => false,
						'type'   => 'tool',
					),
				),
			)
		);
	}

	/**
	 * Input contract.
	 *
	 * @since  0.11.3
	 * @return array<string, mixed>
	 */
	private static function input_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'site_url'    => array(
					'type'        => 'string',
					'description' => 'Address of the site to add, e.g. "https://example.com".',
				),
				'security_id' => array(
					'type'        => 'string',
					'description' => 'The twelve-character code shown on that site\'s Fleet screen. It is not a password and it is only good for this one pairing.',
				),
				'confirmed'   => array(
					'type'        => 'boolean',
					'description' => 'Leave this out on the first call: nothing is written and the reply names the site that would be added. Send true only after the person has agreed.',
				),
			),
			'required'             => array( 'site_url', 'security_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Pair the site.
	 *
	 * @since  0.11.3
	 * @param  mixed $input Validated input; untyped because core may pass
	 *                      anything and the guards below are what make it safe.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute( $input ) {
		$refused = Ability_Support::gate();

		if ( null !== $refused ) {
			return $refused;
		}

		$input       = is_array( $input ) ? $input : array();
		$site_url    = isset( $input['site_url'] ) ? trim( (string) $input['site_url'] ) : '';
		$security_id = isset( $input['security_id'] ) ? trim( (string) $input['security_id'] ) : '';

		$host = (string) wp_parse_url( $site_url, PHP_URL_HOST );

		// Checked here rather than left to `Pairing::connect()` so the reply
		// distinguishes "you gave me something that is not an address" from
		// "that address did not answer". A model told only "could not connect"
		// retries a typo forever.
		if ( '' === $host ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_url',
				__( 'That is not a site address. Give the full address including https://, for example "https://example.com".', 'devxpert-mcp' ),
				array( 'status' => 400 )
			);
		}

		if ( '' === $security_id ) {
			return new WP_Error(
				'devxpert_pro_fleet_missing_security_id',
				__( 'A security ID is required. It is the twelve-character code on the Fleet screen of the site being added.', 'devxpert-mcp' ),
				array( 'status' => 400 )
			);
		}

		if ( empty( $input['confirmed'] ) ) {
			return self::preview( $site_url, $host );
		}

		$site = Pairing::connect( $site_url, $security_id );

		// Passed through unflattened on purpose. `Pairing::connect()`
		// distinguishes fleet-is-off, wrong-ID, unreachable and bad-response,
		// and which one it was decides what the person should do next.
		if ( is_wp_error( $site ) ) {
			return $site;
		}

		return array(
			'added'   => true,
			'site'    => self::shape( $site ),
			'message' => sprintf(
				/* translators: %s: the name of the site that was added. */
				__( '%s is now managed by this hub.', 'devxpert-mcp' ),
				(string) ( $site['label'] ?? $host )
			),
			'hint'    => __( 'Call "fleet/site-tools" with this site key to see what it can do, "fleet/tool-info" for a tool\'s schema, then "fleet/call-site" to run it. "fleet/list-sites" shows every site this hub manages.', 'devxpert-mcp' ),
		);
	}

	/**
	 * The no-op first call.
	 *
	 * Says the hostname rather than the site's name, because the name only
	 * arrives in the registration response and inventing one here would make
	 * the confirmation step describe something this hub has not checked.
	 *
	 * @since  0.11.3
	 * @param  string $site_url Address as given.
	 * @param  string $host     Hostname parsed from it.
	 * @return array<string, mixed>
	 */
	private static function preview( string $site_url, string $host ): array {
		return array(
			'added'                 => false,
			'confirmation_required' => true,
			'site_url'              => $site_url,
			'host'                  => $host,
			'message'               => sprintf(
				/* translators: %s: hostname of the site that would be added. */
				__( 'This would give this hub standing access to manage %s. Nothing has been changed. Repeat the call with confirmed set to true once the person has agreed.', 'devxpert-mcp' ),
				$host
			),
		);
	}

	/**
	 * Trim a roster row down to what a caller may see.
	 *
	 * `Pairing::connect()` returns the stored row, which carries the sealed
	 * private key for this pairing and the host key it authenticates with.
	 * Neither is any of a model's business, and the row is handed back whole,
	 * so the allowlist is here rather than left to whoever reads the result.
	 * Mirrors {@see List_Sites_Ability}, which withholds the same fields
	 * for the same reason.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $site Stored roster row.
	 * @return array<string, mixed>
	 */
	private static function shape( array $site ): array {
		return array(
			'site'  => (string) ( $site['key'] ?? '' ),
			'label' => (string) ( $site['label'] ?? '' ),
			'url'   => (string) ( $site['url'] ?? '' ),
		);
	}
}
