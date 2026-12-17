<?php
/**
 * Wraps the private keys this hub signs with.
 *
 * ## What is actually at stake
 *
 * A managed site stores only public keys, which are worthless if stolen. The
 * hub holds the other half, and a private key here is live authority over
 * somebody else's website for as long as the pairing lasts. This is the most
 * sensitive thing either plugin stores, so it does not sit in the options
 * table in the clear if it can be helped.
 *
 * ## What encryption here does and does not buy
 *
 * Be honest about the threat model. The hub must be able to sign, so it must
 * be able to read these keys, so anyone who can run PHP on this server can
 * read them too. Encryption does not change that.
 *
 * What it does change is the common case: SQL injection, a stolen `.sql`
 * backup, a shared-host neighbour reading the database, a developer pasting a
 * dump into a ticket. The key lives in `wp-config.php`, outside the database,
 * so none of those yield anything usable. That is a real and frequent class
 * of compromise, and worth the ceremony.
 *
 * ## The envelope exists even before encryption does
 *
 * A row is always a versioned envelope, never a bare string — including when
 * no key is configured and `alg` is `none`. Switching encryption on later is
 * then a lazy re-wrap on next write rather than a migration over raw values,
 * and anything reading a row can tell the two states apart instead of
 * guessing from the shape of the bytes.
 *
 * ## The fingerprint is why the failure modes are distinguishable
 *
 * `fp` is a non-secret hash of the key. It lets the hub tell "no key
 * configured" from "a different key than the one that encrypted this"
 * WITHOUT attempting a decryption — which is the difference between telling
 * an operator to add a line to wp-config and telling them to re-pair a site.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

defined( 'ABSPATH' ) || exit;

final class Secret_Envelope {

	/**
	 * wp-config constant holding a base64 32-byte key.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const KEY_CONSTANT = 'DEVXPERT_PRO_FLEET_KEY';

	/**
	 * Envelope format version.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	private const VERSION = 1;

	/**
	 * Stored when no key is configured.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const ALG_NONE = 'none';

	/**
	 * Stored when a key is configured.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	private const ALG_SODIUM = 'xchacha20poly1305';

	/**
	 * Wrap a secret for storage.
	 *
	 * @since 0.11.0
	 *
	 * @param string $plaintext The secret.
	 * @return array<string, mixed> Envelope, safe to json-encode.
	 */
	public static function seal( string $plaintext ): array {
		$key = self::key();

		if ( null === $key ) {
			return array(
				'v'   => self::VERSION,
				'alg' => self::ALG_NONE,
				'fp'  => '',
				'ct'  => base64_encode( $plaintext ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storage encoding, and the alg field says plainly that it is not encryption.
			);
		}

		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return array(
			'v'   => self::VERSION,
			'alg' => self::ALG_SODIUM,
			'fp'  => self::fingerprint( $key ),
			'n'   => base64_encode( $nonce ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storage encoding.
			'ct'  => base64_encode( sodium_crypto_secretbox( $plaintext, $nonce, $key ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storage encoding.
		);
	}

	/**
	 * Unwrap a stored secret.
	 *
	 * Returns a reason string rather than false on failure, because the
	 * reasons need different things from the operator: one is a line to add
	 * to wp-config, the other is re-pairing a site. Collapsing them would
	 * leave the admin screen unable to say which.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $envelope Stored envelope.
	 * @return string|array{error: string} The secret, or `['error' => reason]`.
	 */
	public static function open( array $envelope ) {
		$alg = isset( $envelope['alg'] ) ? (string) $envelope['alg'] : '';
		$ct  = isset( $envelope['ct'] ) ? (string) $envelope['ct'] : '';

		if ( '' === $ct ) {
			return array( 'error' => 'empty' );
		}

		$raw = base64_decode( $ct, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Storage encoding.
		if ( false === $raw ) {
			return array( 'error' => 'corrupt' );
		}

		if ( self::ALG_NONE === $alg ) {
			return $raw;
		}

		if ( self::ALG_SODIUM !== $alg ) {
			return array( 'error' => 'unknown_alg' );
		}

		$key = self::key();
		if ( null === $key ) {
			return array( 'error' => 'needs_key' );
		}

		// Checked before attempting to open, so a rotated key is reported as
		// a rotated key rather than as indistinguishable corruption.
		$stored_fp = isset( $envelope['fp'] ) ? (string) $envelope['fp'] : '';
		if ( '' !== $stored_fp && ! hash_equals( $stored_fp, self::fingerprint( $key ) ) ) {
			return array( 'error' => 'key_mismatch' );
		}

		$nonce = base64_decode( isset( $envelope['n'] ) ? (string) $envelope['n'] : '', true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Storage encoding.
		if ( false === $nonce || SODIUM_CRYPTO_SECRETBOX_NONCEBYTES !== strlen( $nonce ) ) {
			return array( 'error' => 'corrupt' );
		}

		$plain = sodium_crypto_secretbox_open( $raw, $nonce, $key );

		// A MAC failure with a matching fingerprint is genuine corruption,
		// not the wrong key — the fingerprint already ruled that out.
		return false === $plain ? array( 'error' => 'corrupt' ) : $plain;
	}

	/**
	 * Whether an envelope is stored unencrypted.
	 *
	 * The admin screen uses this to tell an operator their keys are sitting
	 * in the database in the clear, which is worth saying out loud rather
	 * than leaving as the quiet default.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $envelope Stored envelope.
	 */
	public static function is_plaintext( array $envelope ): bool {
		return self::ALG_NONE === ( isset( $envelope['alg'] ) ? (string) $envelope['alg'] : '' );
	}

	/**
	 * Whether a usable key is configured.
	 *
	 * @since 0.11.0
	 */
	public static function has_key(): bool {
		return null !== self::key();
	}

	/**
	 * The configured key, or null.
	 *
	 * A constant that is present but the wrong length is treated as absent
	 * rather than used: a short key would be accepted by sodium and produce
	 * ciphertext nobody could open after the constant was corrected.
	 *
	 * @since 0.11.0
	 */
	private static function key(): ?string {
		if ( ! defined( self::KEY_CONSTANT ) || ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return null;
		}

		$raw = base64_decode( (string) constant( self::KEY_CONSTANT ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Key material encoding.

		if ( false === $raw || SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== strlen( $raw ) ) {
			return null;
		}

		return $raw;
	}

	/**
	 * Non-secret identifier for a key, for telling one from another.
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Raw key bytes.
	 */
	private static function fingerprint( string $key ): string {
		return substr( hash( 'sha256', $key ), 0, 16 );
	}
}
