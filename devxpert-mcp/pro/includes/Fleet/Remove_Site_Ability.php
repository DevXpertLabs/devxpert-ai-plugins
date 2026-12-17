<?php
/**
 * `fleet/remove-site` — stop managing a site from this hub.
 *
 * The inverse of {@see Add_Site_Ability}, and deliberately no more than that:
 * it wraps `Roster::remove()`, which is exactly what the Fleet admin page's
 * own remove button calls.
 *
 * ## Removal is one-sided, and this ability says so
 *
 * This is the part that matters, because the obvious reading of "remove" is
 * wrong.
 *
 * Dropping the roster row stops THIS hub reaching the site. It does not reach
 * the site to say so, because there is nothing to say it with: the managed
 * site exposes exactly one fleet route, `fleet/register`, with no revoke
 * counterpart. Its trust lives in its own `_fleet_hosts` meta and is cleared
 * only from its own Fleet settings.
 *
 * So afterwards the site still holds this hub's public key, and restoring the
 * roster row would resume management with no new handshake.
 *
 * That asymmetry is not introduced here — the admin button behaves
 * identically — so this stays faithful to it rather than quietly doing more.
 * What it must not do is let the gap go unsaid: a model that reports "removed"
 * while a key remains leaves the operator believing something untrue. Hence
 * `access_revoked => false` and a message that names where revocation happens.
 *
 * A signed revoke route on the managed site is the real fix and is planned
 * separately; it is a new public surface over there, not a rider on this.
 *
 * ## Key or URL
 *
 * `site` takes either. A model that has just run `fleet/list-sites`
 * holds a key; a person pasting a prompt holds a URL. Neither should
 * have to work out which field it belongs in, and resolving a URL is a scan of
 * a stored array.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.3
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Remove_Site_Ability {

	/**
	 * Ability name.
	 *
	 * @since 0.11.3
	 * @var   string
	 */
	public const SLUG = 'fleet/remove-site';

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
				'label'               => __( 'Remove a site from this fleet', 'devxpert-pro' ),
				'description'         => __( 'Stop managing one of the sites in this fleet. Identify it by the site key from "fleet/list-sites", or by its address. Call it once without "confirmed" to see which site would be removed and change nothing, then again with confirmed set to true. This stops this hub reaching the site; it does not revoke this hub\'s access on the site itself, which is done from that site\'s own Fleet settings.', 'devxpert-pro' ),
				'category'            => Ability_Support::CATEGORY,
				'input_schema'        => self::input_schema(),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( Ability_Support::class, 'can_dispatch' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'meta'                => array(
					// Destructive, and annotated so rather than cautiously:
					// this ends a management relationship someone may still be
					// relying on. Idempotent because removing a site that is
					// already gone changes nothing.
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
					'devxpert'    => array(
						'tab_group' => Ability_Support::TAB_GROUP,
					),
					'mcp'         => array(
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
				'site'      => array(
					'type'        => 'string',
					'description' => 'Which site to remove: either the site key from "fleet/list-sites", or the site\'s address.',
				),
				'confirmed' => array(
					'type'        => 'boolean',
					'description' => 'Leave this out on the first call: nothing is written and the reply names the site that would be removed. Send true only after the person has agreed.',
				),
			),
			'required'             => array( 'site' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Remove the site.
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

		$input  = is_array( $input ) ? $input : array();
		$needle = isset( $input['site'] ) ? trim( (string) $input['site'] ) : '';

		if ( '' === $needle ) {
			return new WP_Error(
				'devxpert_pro_fleet_missing_site',
				__( 'Name the site to remove — either its site key or its address.', 'devxpert-pro' ),
				array( 'status' => 400 )
			);
		}

		$site = self::resolve( $needle );

		if ( null === $site ) {
			return new WP_Error(
				'devxpert_pro_fleet_unknown_site',
				sprintf(
					/* translators: %s: what the caller asked for. */
					__( 'No site in this fleet matches "%s". Call "fleet/list-sites" to see what this hub manages.', 'devxpert-pro' ),
					$needle
				),
				array( 'status' => 404 )
			);
		}

		if ( empty( $input['confirmed'] ) ) {
			return self::preview( $site );
		}

		if ( ! Roster::remove( (string) $site['key'] ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_remove_failed',
				sprintf(
					/* translators: %s: site label. */
					__( '%s could not be removed. It may already have been removed by someone else.', 'devxpert-pro' ),
					(string) $site['label']
				),
				array( 'status' => 500 )
			);
		}

		return array(
			'removed'        => true,
			'site'           => self::shape( $site ),
			// Stated as a field, not only in prose, so a client that renders
			// structured output cannot drop the caveat on the floor.
			'access_revoked' => false,
			'message'        => sprintf(
				/* translators: %s: site label. */
				__( 'This hub no longer manages %s. The site still holds this hub\'s access key — to revoke it, remove this hub from that site\'s own Fleet settings.', 'devxpert-pro' ),
				(string) $site['label']
			),
		);
	}

	/**
	 * Find a roster row by key or by URL.
	 *
	 * Key first: it is the identifier `fleet/list-sites` hands out, so an exact
	 * key match must never be shadowed by a URL that happens to look similar.
	 * URL comparison ignores scheme, `www.` and trailing slashes, because the
	 * address someone pastes rarely matches the stored one character for
	 * character and refusing on that would be a puzzle, not a safeguard.
	 *
	 * @since  0.11.3
	 * @param  string $needle Site key or address.
	 * @return array<string, mixed>|null
	 */
	private static function resolve( string $needle ) {
		$sites = Roster::all();

		foreach ( $sites as $site ) {
			if ( isset( $site['key'] ) && $needle === (string) $site['key'] ) {
				return $site;
			}
		}

		$wanted = self::normalise_url( $needle );

		if ( '' === $wanted ) {
			return null;
		}

		foreach ( $sites as $site ) {
			if ( isset( $site['url'] ) && self::normalise_url( (string) $site['url'] ) === $wanted ) {
				return $site;
			}
		}

		return null;
	}

	/**
	 * Reduce an address to the part worth comparing.
	 *
	 * @since  0.11.3
	 * @param  string $url Address in any of the forms a person might paste.
	 * @return string Host plus path, or '' when there is no host to find.
	 */
	private static function normalise_url( string $url ): string {
		$url = trim( $url );

		if ( '' === $url ) {
			return '';
		}

		// A bare "example.com" has no scheme, and wp_parse_url would read it
		// as a path. Give it one so both forms resolve the same way.
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ) {
			$url = 'https://' . $url;
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		if ( '' === $host ) {
			return '';
		}

		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = rtrim( $path, '/' );

		return $host . $path;
	}

	/**
	 * The no-op first call.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $site Roster row that would be removed.
	 * @return array<string, mixed>
	 */
	private static function preview( array $site ): array {
		return array(
			'removed'               => false,
			'confirmation_required' => true,
			'site'                  => self::shape( $site ),
			'message'               => sprintf(
				/* translators: %s: site label. */
				__( 'This would stop this hub managing %s. Nothing has been changed. Repeat the call with confirmed set to true once the person has agreed.', 'devxpert-pro' ),
				(string) $site['label']
			),
		);
	}

	/**
	 * Trim a roster row down to what a caller may see.
	 *
	 * Same allowlist as its sibling: the row carries the sealed private key
	 * and host key for the pairing, and neither is a model's business.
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
