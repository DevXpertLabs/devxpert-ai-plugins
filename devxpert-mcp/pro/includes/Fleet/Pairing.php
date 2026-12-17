<?php
/**
 * Connecting a site to this fleet.
 *
 * Generates a keypair, hands the managed site the public half, and keeps the
 * private half. From then on this hub proves itself by signature and there is
 * no shared secret to leak in either direction.
 *
 * ## The contract with devxpert-mcp
 *
 *     POST {site}/wp-json/devxpert-mcp/v1/fleet/register
 *     { "security_id": "…", "pubkey": "-----BEGIN PUBLIC KEY-----…",
 *       "hub_url": "…", "hub_name": "…" }
 *
 *     200 → { "host_key": "…", "site_name": "…", "site_url": "…", "endpoint": "…" }
 *
 * Unauthenticated by necessity — this hub holds nothing the managed site
 * would recognise until this call succeeds. The security ID is the
 * authentication, and it is single-use on the far side.
 *
 * ## Why the operator types the address
 *
 * The site URL and the security ID are both read off the managed site's own
 * Fleet screen and typed in here. Nothing is pasted the other way, so there
 * is no code this hub could issue that an attacker might talk somebody into
 * accepting — the proof only ever travels from the site being managed.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Pairing {

	/**
	 * Registration path on the managed site.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const REGISTER_PATH = '/wp-json/devxpert-mcp/v1/fleet/register';

	/**
	 * Request timeout for the one-off registration call.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	private const TIMEOUT = 20;

	/**
	 * Key size. 2048 bits, matching what MainWP has used across a very large
	 * installed base — large enough to be uncontroversial, small enough that
	 * generation does not stall a shared host mid-request.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	private const KEY_BITS = 2048;

	/**
	 * Connect a site to this fleet.
	 *
	 * @since 0.11.0
	 *
	 * @param string $site_url    Address of the site to manage.
	 * @param string $security_id Code read off that site's Fleet screen.
	 * @return array<string, mixed>|WP_Error The stored roster row, or why not.
	 */
	public static function connect( string $site_url, string $security_id ) {
		$submitted   = trim( $site_url );
		$security_id = strtolower( trim( $security_id ) );

		if ( '' === $submitted || '' === $security_id ) {
			return new WP_Error(
				'devxpert_pro_fleet_incomplete',
				__( 'Enter both the site address and its security ID.', 'devxpert-pro' )
			);
		}

		// Checked on what was TYPED, before `esc_url_raw()` sees it.
		//
		// `esc_url_raw()` repairs a schemeless address rather than rejecting
		// it: `client.example` becomes `http://client.example`. So a guard
		// applied to its output can never fail, and two things followed from
		// that. A typo like `nonsense` became a real pairing attempt against
		// `http://nonsense`; and, worse, an operator who typed a bare hostname
		// had the registration — security ID included — sent over PLAINTEXT
		// HTTP, where an active attacker could substitute their own public key
		// and take the pairing. Neither is a decision anybody made; both are a
		// default being silently applied.
		//
		// `http://` typed deliberately is still allowed: local and intranet
		// sites are legitimate, and refusing them outright would be a policy
		// this screen has no way to explain. What is refused is the DOWNGRADE
		// nobody asked for.
		$scheme = strtolower( (string) wp_parse_url( $submitted, PHP_URL_SCHEME ) );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_url',
				__( 'Enter the full address of the site, starting with https:// — for example https://example.com', 'devxpert-pro' )
			);
		}

		$site_url = esc_url_raw( $submitted );
		$host     = (string) wp_parse_url( $site_url, PHP_URL_HOST );

		if ( '' === $site_url || '' === $host ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_url',
				__( 'That does not look like a website address.', 'devxpert-pro' )
			);
		}

		if ( ! function_exists( 'openssl_pkey_new' ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_no_openssl',
				__( 'This site cannot generate a key because the OpenSSL extension is unavailable. Ask your host to enable it.', 'devxpert-pro' )
			);
		}

		$keys = self::generate_keypair();
		if ( is_wp_error( $keys ) ) {
			return $keys;
		}

		$response = self::register( $site_url, $security_id, $keys['public'], $host );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$site = array(
			'key'          => sanitize_key( str_replace( '.', '-', $host ) ) . '-' . substr( hash( 'sha256', $site_url ), 0, 8 ),
			'label'        => isset( $response['site_name'] ) && '' !== (string) $response['site_name']
				? (string) $response['site_name']
				: $host,
			'url'          => isset( $response['site_url'] ) ? esc_url_raw( (string) $response['site_url'] ) : $site_url,
			'endpoint'     => isset( $response['endpoint'] ) ? esc_url_raw( (string) $response['endpoint'] ) : '',
			'host_key'     => isset( $response['host_key'] ) ? (string) $response['host_key'] : '',
			'privkey'      => Secret_Envelope::seal( $keys['private'] ),
			'added_at'     => time(),
			'last_call_at' => 0,
			'last_status'  => '',
		);

		if ( '' === $site['endpoint'] || '' === $site['host_key'] ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_response',
				__( 'That site accepted the connection but did not say where to reach it. It may be running an older version.', 'devxpert-pro' )
			);
		}

		if ( ! Roster::add( $site ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_store_failed',
				__( 'The site accepted the connection but this one could not record it. Ask for a new security ID and try again.', 'devxpert-pro' )
			);
		}

		// Deliberately not wiped on this path: the private key has just been
		// stored and is needed for every later call. `sodium_memzero` here
		// would only clear a copy the sealed envelope no longer refers to.
		return $site;
	}

	/**
	 * Build a fresh RSA keypair.
	 *
	 * @since 0.11.0
	 * @return array{public: string, private: string}|WP_Error
	 */
	private static function generate_keypair() {
		$resource = openssl_pkey_new(
			array(
				'private_key_bits' => self::KEY_BITS,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);

		if ( false === $resource ) {
			return new WP_Error(
				'devxpert_pro_fleet_keygen_failed',
				__( 'This site could not generate a key. OpenSSL may be misconfigured — check that it can find its openssl.cnf.', 'devxpert-pro' )
			);
		}

		$private = '';
		if ( ! openssl_pkey_export( $resource, $private ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_keygen_failed',
				__( 'This site generated a key but could not read it back. OpenSSL may be misconfigured.', 'devxpert-pro' )
			);
		}

		$details = openssl_pkey_get_details( $resource );
		if ( ! is_array( $details ) || empty( $details['key'] ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_keygen_failed',
				__( 'This site generated a key but could not read its public half.', 'devxpert-pro' )
			);
		}

		return array(
			'public'  => (string) $details['key'],
			'private' => $private,
		);
	}

	/**
	 * Hand the public key to the managed site.
	 *
	 * @since 0.11.0
	 *
	 * @param string $site_url    Managed site address.
	 * @param string $security_id Code from that site.
	 * @param string $pubkey      PEM public key.
	 * @param string $host        Hostname, for messages.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function register( string $site_url, string $security_id, string $pubkey, string $host ) {
		$response = wp_remote_post(
			untrailingslashit( $site_url ) . self::REGISTER_PATH,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'user-agent'  => Fleet::user_agent(),
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => (string) wp_json_encode(
					array(
						'security_id' => $security_id,
						'pubkey'      => $pubkey,
						'hub_url'     => home_url(),
						'hub_name'    => (string) get_bloginfo( 'name' ),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_unreachable',
				sprintf(
					/* translators: 1: hostname, 2: transport error. */
					__( 'Could not reach %1$s: %2$s', 'devxpert-pro' ),
					$host,
					$response->get_error_message()
				)
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$parsed = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$parsed = is_array( $parsed ) ? $parsed : array();

		if ( 200 !== $status ) {
			// The managed site's own wording wins when it sent any: it knows
			// whether the ID was wrong, Fleet access was off, or the attempt
			// was rate-limited, and this side would only be guessing.
			$detail = isset( $parsed['message'] ) && is_string( $parsed['message'] ) ? $parsed['message'] : '';

			return new WP_Error(
				'devxpert_pro_fleet_refused',
				'' !== $detail
					? $detail
					: sprintf(
						/* translators: 1: hostname, 2: HTTP status. */
						__( '%1$s refused the connection (HTTP %2$d). Check the security ID, and that Fleet access is switched on there.', 'devxpert-pro' ),
						$host,
						$status
					)
			);
		}

		return $parsed;
	}
}
