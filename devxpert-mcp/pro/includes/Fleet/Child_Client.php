<?php
/**
 * Calls a managed site, and signs the call on the way out.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Calls a managed site, and signs the call on the way out.
 *
 * ## The signature contract
 *
 * Byte-identical to `Devxpert_MCP\Includes\Fleet\Signature` on the
 * other end. The canonical string is newline-joined, in this exact order:
 *
 *     {host key}\n{timestamp}\n{nonce}\n{sha256 of the raw body, hex}
 *
 * Signed SHA-256, base64, with no algorithm negotiation — an algorithm field
 * is a field an attacker can set, and downgrade is how signature schemes
 * usually fail. If it ever changes, it changes on both sides in one release.
 *
 * The body hash is the part that matters most. Without it a captured
 * signature would be a bearer token and the body could be swapped for
 * anything; with it, a signature authorises exactly one request.
 *
 * ## Two protocol revisions, because the child decides which it speaks
 *
 * The stateless revision is tried first and is the right default: one POST,
 * no session to expire. But the hub cannot assume it. A WordPress site loads
 * ONE copy of `wordpress/mcp-adapter` however many plugins bundle it, and
 * which copy wins is the autoloader's decision, not mcp-manager's. Found
 * against a real pair of sites: the child had Elementor installed, Elementor's
 * vendored adapter won, and that copy predates the stateless revision — so
 * every call came back `400 Missing Mcp-Session-Id header` and the fleet was
 * unusable against it.
 *
 * So: try stateless, and if the child asks for a session, perform the
 * `initialize` handshake and retry with the session and the version the child
 * negotiated. Only a missing-session refusal triggers that; any other 400 is
 * reported as-is rather than spending a second round trip to learn nothing.
 *
 * ## This hub does not understand what it forwards
 *
 * `tool` and `arguments` are relayed verbatim. The hub has no idea what
 * `toolset-database` is, and must not acquire one: that ignorance is why
 * Fleet works with any ability a managed site has today or gains later,
 * without a change here.
 */
final class Child_Client {

	/**
	 * Request timeout.
	 *
	 * Well above `wp_remote_post`'s 5-second default, deliberately. An
	 * ability doing real work on a slow shared host routinely takes longer,
	 * and timing out here while the child completes anyway leaves the two
	 * sides disagreeing about whether it happened.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	private const TIMEOUT = 30;

	/**
	 * Largest response read from a managed site.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	private const MAX_RESPONSE_BYTES = 2000000;

	/**
	 * The protocol revision used for every forwarded call.
	 *
	 * The stateless one. No `initialize`, no session id, no 24-hour expiry
	 * and no per-user session coupling — one POST carries everything. The
	 * stateful alternative works too, and costs three failure modes for one
	 * log column this hub fills in another way.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const PROTOCOL = '2026-07-28';

	/**
	 * The revision offered when a child refuses the stateless one.
	 *
	 * The newest of the three a pre-stateless adapter lists as supported
	 * (`2025-11-25`, `2025-06-18`, `2024-11-05`). The child echoes back what
	 * it actually negotiated and the retry declares THAT, not this — an
	 * adapter older still would otherwise reject the header it was sent.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const PROTOCOL_STATEFUL = '2025-11-25';

	/**
	 * Transient prefix for a remembered session.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const SESSION_PREFIX = 'devxpert_pro_fleet_sess_';

	/**
	 * How long a negotiated session is reused.
	 *
	 * Comfortably inside the child's own 24-hour sliding expiry, so this side
	 * gives up on a session well before the far side does. Expiring early
	 * costs one handshake; expiring late costs a failed call that has to
	 * recover, and the cheap mistake is the better one.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	private const SESSION_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Run one tool on one managed site.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $site          Roster row.
	 * @param string               $tool          Tool name, already sanitized child-side (`/` → `-`).
	 * @param array<string, mixed> $arguments     Arguments, relayed verbatim.
	 * @param callable|null        $record_status Optional `fn(string $key, string $status)`.
	 *                                            Defaults to writing the roster. A seam, not a
	 *                                            feature: without it this method cannot be
	 *                                            exercised without a database, and the protocol
	 *                                            negotiation below is precisely the part that has
	 *                                            to be provable against a child answering three
	 *                                            different ways.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function call( array $site, string $tool, array $arguments, ?callable $record_status = null ) {
		// `/` is not legal in an MCP tool name; the child's transport
		// sanitizes it to `-`, so an un-sanitized name would 404 as
		// tool_not_found and read like the ability was missing.
		$tool = str_replace( '/', '-', $tool );

		return self::dispatch(
			$site,
			'tools/call',
			$tool,
			static function ( string $request_id, string $protocol ) use ( $tool, $arguments ): string {
				return self::call_body( $request_id, $tool, $arguments, $protocol );
			},
			$record_status
		);
	}

	/**
	 * Ask a managed site what tools it offers.
	 *
	 * ## Why the hub may ask this without learning what it forwards
	 *
	 * Everywhere else this class is deliberately ignorant: `call()` relays a
	 * tool name and an argument blob it does not inspect, which is what lets
	 * Fleet work with abilities a managed site gains long after this code
	 * shipped. Listing looks like an exception and is not. `tools/list` is a
	 * PROTOCOL method every MCP server answers — the hub learns the names the
	 * child chose to advertise and nothing about what any of them mean.
	 *
	 * ## Why it had to exist
	 *
	 * Without it the tool told an assistant to "ask a site for its own tool
	 * list first" and gave it no way to. Measured against a real child: the
	 * entry point is `toolset-server-guide` with NO arguments, and an
	 * assistant applying the toolset convention it had just been taught —
	 * `action: discover` — got "action is not a valid property". Every other
	 * guess returned a transport error rather than "no such tool". The
	 * instruction was unfollowable, and the nearly-right guess failed worst.
	 *
	 * @since 0.11.2
	 *
	 * @param array<string, mixed> $site          Roster row.
	 * @param callable|null        $record_status Optional `fn(string $key, string $status)`.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function tools( array $site, ?callable $record_status = null ) {
		return self::dispatch(
			$site,
			'tools/list',
			'',
			static function ( string $request_id, string $protocol ): string {
				return self::list_body( $request_id, $protocol );
			},
			$record_status
		);
	}

	/**
	 * Send one JSON-RPC method to a child, with the session dance around it.
	 *
	 * Extracted from `call()` unchanged when `tools()` arrived. The part worth
	 * sharing is not the request — it is everything around it: the stateless
	 * attempt, recognising a child that demands a session, the single retry,
	 * and the four different things a non-200 can mean. A second copy of that
	 * for listing would have been a second place for the protocol negotiation
	 * to drift.
	 *
	 * @since 0.11.2
	 *
	 * @param array<string, mixed> $site          Roster row.
	 * @param string               $method        JSON-RPC method.
	 * @param string               $name          Tool name for `Mcp-Name`, or '' when there is none.
	 * @param callable             $body          `fn(string $request_id, string $protocol): string`.
	 * @param callable|null        $record_status Optional `fn(string $key, string $status)`.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function dispatch( array $site, string $method, string $name, callable $body, ?callable $record_status = null ) {
		$privkey = self::private_key( $site );
		if ( is_wp_error( $privkey ) ) {
			return $privkey;
		}

		$record = $record_status ?? static function ( string $key, string $status ): void {
			Roster::record_status( $key, $status );
		};

		$request_id = 'fleet-' . wp_generate_uuid4();
		$key        = (string) $site['key'];

		// A child already known to need a session is called with one. Probing
		// it statelessly first would be a guaranteed 400 on every single call.
		$session = self::remembered_session( $key );

		// One retry, and one only. The states that justify another round trip
		// are "you need a session" and "that session is dead" — a child that
		// answers the second of those to a brand-new session is misbehaving,
		// and looping on it would hammer somebody else's site.
		for ( $attempts = 0; $attempts < 2; $attempts++ ) {
			$protocol = null === $session ? self::PROTOCOL : $session['version'];

			$attempt = self::exchange(
				$site,
				$privkey,
				$method,
				$name,
				(string) call_user_func( $body, $request_id, $protocol ),
				$protocol,
				null === $session ? null : $session['id']
			);

			if ( is_wp_error( $attempt ) ) {
				// A signing failure is LOCAL — missing OpenSSL, or a stored
				// key this site can no longer read. Reporting it as "could not
				// reach that site" sends the operator to check somebody else's
				// server for a fault on this one, and the roster would mark
				// the managed site unreachable when nothing is wrong with it.
				if ( 'devxpert_pro_fleet_sign_failed' === $attempt->get_error_code() ) {
					$record( $key, 'error' );

					return $attempt;
				}

				$record( $key, 'unreachable' );

				return self::unreachable( $site, $attempt );
			}

			if ( ! self::needs_new_session( $attempt ) ) {
				break;
			}

			// Whatever was cached is no use: either absent, or refused.
			self::forget_session( $key );

			$session = self::handshake( $site, $privkey, $request_id );

			if ( is_wp_error( $session ) ) {
				$record( $key, 'unreachable' === $session->get_error_code() ? 'unreachable' : 'error' );

				return $session;
			}

			self::remember_session( $key, $session );
		}

		if ( 403 === $attempt['status'] ) {
			$record( $key, 'auth_failed' );

			return new WP_Error(
				'devxpert_pro_fleet_rejected',
				sprintf(
					/* translators: %s: site label. */
					__( '%s refused the request. It may have removed this hub — ask for a new security ID and connect again.', 'devxpert-mcp' ),
					(string) $site['label']
				)
			);
		}

		if ( 200 !== $attempt['status'] ) {
			$record( $key, 'error' );

			return self::http_failure( $site, $attempt );
		}

		$record( $key, 'ok' );

		$decoded = json_decode( $attempt['body'], true );

		return array(
			'request_id' => $request_id,
			'result'     => is_array( $decoded ) ? $decoded : array( 'raw' => $attempt['body'] ),
		);
	}

	/**
	 * Exchange one signed JSON-RPC message with a managed site.
	 *
	 * Every request goes through here — the stateless attempt, the handshake
	 * and the retry alike — so there is exactly one place a fleet request is
	 * signed. A fresh timestamp and nonce per call is not an optimisation to
	 * skip: the child burns each nonce on use, so reusing one across the
	 * handshake and the retry would have the retry refused as a replay.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $site     Roster row.
	 * @param string               $privkey  PEM private key.
	 * @param string               $method   JSON-RPC method, for the `Mcp-Method` header.
	 * @param string               $name     Tool name for `Mcp-Name`, or '' on a handshake.
	 * @param string               $body     Raw JSON body, already encoded.
	 * @param string               $protocol Value for `MCP-Protocol-Version`, or '' to omit it.
	 * @param string|null          $session  Session id, or null before one exists.
	 * @return array{status: int, body: string, session: string}|WP_Error
	 */
	private static function exchange(
		array $site,
		string $privkey,
		string $method,
		string $name,
		string $body,
		string $protocol,
		?string $session
	) {
		$timestamp = time();
		$nonce     = bin2hex( random_bytes( 16 ) );
		$canonical = implode(
			"\n",
			array(
				(string) $site['host_key'],
				(string) $timestamp,
				$nonce,
				hash( 'sha256', $body ),
			)
		);

		// Checked before signing rather than after failing. `openssl_sign()`
		// raises a PHP warning when handed something that is not a key, and a
		// condition this code already handles should not be writing to the
		// error log on its way through.
		$key = openssl_pkey_get_private( $privkey );

		if ( false === $key ) {
			return new WP_Error(
				'devxpert_pro_fleet_sign_failed',
				sprintf(
					/* translators: %s: site label. */
					__( 'The stored key for %s is not usable. Remove the site and connect it again.', 'devxpert-mcp' ),
					(string) $site['label']
				)
			);
		}

		$signature = '';
		if ( ! openssl_sign( $canonical, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_sign_failed',
				__( 'This site could not sign the request. Check that the OpenSSL extension is available.', 'devxpert-mcp' )
			);
		}

		$headers = array(
			'Content-Type'               => 'application/json',
			'Mcp-Method'                 => $method,
			'X-Devxpert-Fleet-Host'      => (string) $site['host_key'],
			'X-Devxpert-Fleet-Timestamp' => (string) $timestamp,
			'X-Devxpert-Fleet-Nonce'     => $nonce,
			'X-Devxpert-Fleet-Signature' => base64_encode( $signature ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Signature wire format.
		);

		if ( '' !== $name ) {
			$headers['Mcp-Name'] = $name;
		}

		// Omitted entirely on the handshake. A pre-stateless adapter ignores
		// this header on `initialize` but rejects an unsupported value on
		// everything else, so sending the stateless revision here is how the
		// handshake itself would fail.
		if ( '' !== $protocol ) {
			$headers['MCP-Protocol-Version'] = $protocol;
		}

		if ( null !== $session && '' !== $session ) {
			$headers['Mcp-Session-Id'] = $session;
		}

		$response = wp_remote_post(
			(string) $site['endpoint'],
			array(
				'timeout'     => self::TIMEOUT,
				// A redirect would carry the signature somewhere this site
				// never agreed to talk to, and the signature would not match
				// the new target anyway.
				'redirection' => 0,
				'user-agent'  => Fleet::user_agent(),
				'headers'     => $headers,
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'body'    => substr( (string) wp_remote_retrieve_body( $response ), 0, self::MAX_RESPONSE_BYTES ),
			'session' => (string) wp_remote_retrieve_header( $response, 'mcp-session-id' ),
		);
	}

	/**
	 * Open a session on a child that will not answer without one.
	 *
	 * Returns the child's OWN negotiated version rather than what was offered.
	 * An adapter older than `PROTOCOL_STATEFUL` answers `initialize` with the
	 * newest revision it actually speaks, and declaring anything else on the
	 * retry gets the header rejected.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $site       Roster row.
	 * @param string               $privkey    PEM private key.
	 * @param string               $request_id Correlation id for this logical call.
	 * @return array{id: string, version: string}|WP_Error
	 */
	private static function handshake( array $site, string $privkey, string $request_id ) {
		$body = (string) wp_json_encode(
			array(
				'jsonrpc' => '2.0',
				'id'      => $request_id . '-init',
				'method'  => 'initialize',
				'params'  => array(
					'protocolVersion' => self::PROTOCOL_STATEFUL,
					// Must be an OBJECT. An empty PHP array encodes as `[]`
					// and the child rejects the request with a message about
					// protocol fields that reads nothing like the real cause.
					'capabilities'    => (object) array(),
					'clientInfo'      => array(
						'name'    => 'Devxpert Fleet',
						'version' => defined( 'DEVXPERT_PRO_VERSION' ) ? DEVXPERT_PRO_VERSION : '0.0.0',
					),
				),
			)
		);

		$result = self::exchange( $site, $privkey, 'initialize', '', $body, '', null );

		if ( is_wp_error( $result ) ) {
			// Same distinction as in `call()`: a local signing failure must
			// keep its own code rather than being recast as a network fault.
			if ( 'devxpert_pro_fleet_sign_failed' === $result->get_error_code() ) {
				return $result;
			}

			return new WP_Error( 'unreachable', $result->get_error_message() );
		}

		if ( 200 !== $result['status'] ) {
			return self::http_failure( $site, $result );
		}

		if ( '' === $result['session'] ) {
			return new WP_Error(
				'devxpert_pro_fleet_no_session',
				sprintf(
					/* translators: %s: site label. */
					__( '%s asked for a session but did not issue one. Its MCP plugin may need updating.', 'devxpert-mcp' ),
					(string) $site['label']
				)
			);
		}

		$decoded = json_decode( $result['body'], true );
		$version = '';

		if ( is_array( $decoded ) && isset( $decoded['result']['protocolVersion'] ) ) {
			$version = (string) $decoded['result']['protocolVersion'];
		}

		return array(
			'id'      => $result['session'],
			'version' => '' !== $version ? $version : self::PROTOCOL_STATEFUL,
		);
	}

	/**
	 * The `tools/call` body, for whichever revision is in play.
	 *
	 * @since 0.11.0
	 *
	 * @param string               $request_id Correlation id, recorded verbatim in the
	 *                                         child's own log — which is what lets one row
	 *                                         there be traced back to one call here. Free
	 *                                         cross-site correlation; do not randomise it
	 *                                         into something meaningless.
	 * @param string               $tool       Sanitized tool name.
	 * @param array<string, mixed> $arguments  Arguments, relayed verbatim.
	 * @param string               $protocol   Revision to declare in `_meta`.
	 * @return string
	 */
	private static function call_body( string $request_id, string $tool, array $arguments, string $protocol ): string {
		return (string) wp_json_encode(
			array(
				'jsonrpc' => '2.0',
				'id'      => $request_id,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => $tool,
					'arguments' => $arguments,
					'_meta'     => array(
						'io.modelcontextprotocol/protocolVersion'   => $protocol,
						// Must be an OBJECT, not an array. See handshake().
						'io.modelcontextprotocol/clientCapabilities' => (object) array(),
					),
				),
			)
		);
	}

	/**
	 * The `tools/list` body.
	 *
	 * Carries the same `_meta` as a call so a child that keys its protocol
	 * handling off it behaves identically for both, and takes no cursor: the
	 * adapters in play answer the whole list, and paging a list the hub only
	 * passes through would be inventing a protocol feature the child never
	 * offered.
	 *
	 * @since 0.11.2
	 *
	 * @param string $request_id Correlation id.
	 * @param string $protocol   Negotiated protocol version.
	 * @return string
	 */
	private static function list_body( string $request_id, string $protocol ): string {
		return (string) wp_json_encode(
			array(
				'jsonrpc' => '2.0',
				'id'      => $request_id,
				'method'  => 'tools/list',
				'params'  => array(
					'_meta' => array(
						'io.modelcontextprotocol/protocolVersion'   => $protocol,
						// Must be an OBJECT, not an array. See handshake().
						'io.modelcontextprotocol/clientCapabilities' => (object) array(),
					),
				),
			)
		);
	}

	/**
	 * Whether this refusal is specifically about the session.
	 *
	 * Two cases, both worth one more round trip:
	 *   - `400 Missing Mcp-Session-Id header` — the child wants a session and
	 *     this call did not have one.
	 *   - a rejected session — the cached one expired or the child forgot it.
	 *
	 * Deliberately narrow. Every 400 is not a handshake invitation, and
	 * treating them alike would spend an extra round trip on every malformed
	 * request only to fail in the same way. Matched on the adapter's own
	 * wording, since there is no machine-readable signal for either.
	 *
	 * @since 0.11.0
	 *
	 * @param array{status: int, body: string, session: string} $attempt Exchange result.
	 * @return bool
	 */
	private static function needs_new_session( array $attempt ): bool {
		if ( 200 === $attempt['status'] || 403 === $attempt['status'] ) {
			return false;
		}

		return false !== stripos( $attempt['body'], 'mcp-session-id' )
			|| false !== stripos( $attempt['body'], 'invalid or expired session' )
			|| false !== stripos( $attempt['body'], 'session not found' );
	}

	/**
	 * The session remembered for a site, if one still is.
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Hub-side site key.
	 * @return array{id: string, version: string}|null
	 */
	private static function remembered_session( string $key ): ?array {
		$stored = get_transient( self::SESSION_PREFIX . $key );

		if ( ! is_array( $stored ) || empty( $stored['id'] ) || empty( $stored['version'] ) ) {
			return null;
		}

		return array(
			'id'      => (string) $stored['id'],
			'version' => (string) $stored['version'],
		);
	}

	/**
	 * Remember a session so the next call is one request, not three.
	 *
	 * @since 0.11.0
	 *
	 * @param string                             $key     Hub-side site key.
	 * @param array{id: string, version: string} $session Negotiated session.
	 * @return void
	 */
	private static function remember_session( string $key, array $session ): void {
		set_transient( self::SESSION_PREFIX . $key, $session, self::SESSION_TTL );
	}

	/**
	 * Drop a site's remembered session.
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Hub-side site key.
	 * @return void
	 */
	private static function forget_session( string $key ): void {
		delete_transient( self::SESSION_PREFIX . $key );
	}

	/**
	 * Relay what the child said about a failed request.
	 *
	 * The child knows whether the tool was unknown, the arguments were wrong
	 * or a session was wanted; this side would only be guessing.
	 * `Pairing::register()` has always worked this way — this is the caller
	 * that did not, so a precise `Missing Mcp-Session-Id header` reached the
	 * operator as `answered with HTTP 400` and the actual cause stayed
	 * invisible until someone dumped the raw body by hand.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed>                              $site    Roster row.
	 * @param array{status: int, body: string, session: string} $attempt Exchange result.
	 * @return WP_Error
	 */
	private static function http_failure( array $site, array $attempt ): WP_Error {
		$detail = self::error_message( $attempt['body'] );

		if ( '' !== $detail ) {
			return new WP_Error(
				'devxpert_pro_fleet_http_error',
				sprintf(
					/* translators: 1: site label, 2: HTTP status, 3: the child's own message. */
					__( '%1$s refused the request (HTTP %2$d): %3$s', 'devxpert-mcp' ),
					(string) $site['label'],
					(int) $attempt['status'],
					$detail
				)
			);
		}

		return new WP_Error(
			'devxpert_pro_fleet_http_error',
			sprintf(
				/* translators: 1: site label, 2: HTTP status. */
				__( '%1$s answered with HTTP %2$d.', 'devxpert-mcp' ),
				(string) $site['label'],
				(int) $attempt['status']
			)
		);
	}

	/**
	 * Pull the message out of a JSON-RPC error body, if there is one.
	 *
	 * Truncated because it is interpolated into an admin notice and an AI
	 * tool result, and a child is free to return something very long.
	 *
	 * @since 0.11.0
	 *
	 * @param string $body Raw response body.
	 * @return string The message, or '' when the body carries none.
	 */
	private static function error_message( string $body ): string {
		$decoded = json_decode( $body, true );

		if ( ! is_array( $decoded ) ) {
			return '';
		}

		foreach ( array( array( 'error', 'message' ), array( 'message' ) ) as $path ) {
			$value = $decoded;

			foreach ( $path as $segment ) {
				if ( ! is_array( $value ) || ! isset( $value[ $segment ] ) ) {
					$value = null;
					break;
				}
				$value = $value[ $segment ];
			}

			if ( is_string( $value ) && '' !== $value ) {
				return mb_substr( $value, 0, 300 );
			}
		}

		return '';
	}

	/**
	 * The transport-level failure message.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $site  Roster row.
	 * @param WP_Error             $error Transport error.
	 * @return WP_Error
	 */
	private static function unreachable( array $site, WP_Error $error ): WP_Error {
		return new WP_Error(
			'devxpert_pro_fleet_unreachable',
			sprintf(
				/* translators: 1: site label, 2: transport error. */
				__( 'Could not reach %1$s: %2$s', 'devxpert-mcp' ),
				(string) $site['label'],
				$error->get_error_message()
			)
		);
	}

	/**
	 * Unwrap a site's private key, mapping each failure to the fix.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $site Roster row.
	 * @return string|WP_Error
	 */
	private static function private_key( array $site ) {
		$envelope = isset( $site['privkey'] ) && is_array( $site['privkey'] ) ? $site['privkey'] : array();
		$opened   = Secret_Envelope::open( $envelope );

		if ( is_string( $opened ) ) {
			return $opened;
		}

		$reason = isset( $opened['error'] ) ? (string) $opened['error'] : 'corrupt';

		if ( 'needs_key' === $reason ) {
			return new WP_Error(
				'devxpert_pro_fleet_needs_key',
				sprintf(
					/* translators: %s: the wp-config constant name. */
					__( 'The encryption key is missing. Add %s to wp-config.php, or the stored credentials cannot be read.', 'devxpert-mcp' ),
					Secret_Envelope::KEY_CONSTANT
				)
			);
		}

		if ( 'key_mismatch' === $reason ) {
			return new WP_Error(
				'devxpert_pro_fleet_key_mismatch',
				sprintf(
					/* translators: %s: site label. */
					__( '%s was connected using a different encryption key. Restore the previous key, or remove the site and connect it again.', 'devxpert-mcp' ),
					(string) $site['label']
				)
			);
		}

		return new WP_Error(
			'devxpert_pro_fleet_key_unreadable',
			sprintf(
				/* translators: %s: site label. */
				__( 'The credential stored for %s could not be read. Remove the site and connect it again.', 'devxpert-mcp' ),
				(string) $site['label']
			)
		);
	}
}
