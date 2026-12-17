<?php
/**
 * Feature 027 — coerce counters and pagination to integers on the way out.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/Support
 * @since      0.9.15
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\Support;

defined( 'ABSPATH' ) || exit;

/**
 * MailerPress returns some counters as strings, and we pass its payload through verbatim.
 *
 * Measured: `mailerpress/list-campaigns` returned `"count": "0"` — a string zero. The cause is
 * upstream and specific: MailerPress casts `(int)` at almost every call site, but not at
 * `Campaigns.php:1398`, where `$wpdb->get_var()` returns a PHP string. A caller that does
 * `count > 0` on that gets the right answer by luck and `count === 0` gets the wrong one.
 *
 * We do not own that plugin, but we do own the ability's output contract, so the coercion belongs
 * here — one place, applied to every envelope, rather than 117 abilities each remembering.
 *
 * Only unambiguous counters and pagination keys are coerced, **by name**. Notably NOT `id`:
 * MailerPress uses `stepId` for workflow steps and those are UUID strings, so a blanket numeric
 * cast would corrupt them. A key is only converted when its value is a numeric string — a
 * non-numeric value is left exactly as it arrived rather than silently becoming 0.
 *
 * @since 0.9.15
 */
final class Numeric_Payload {

	/**
	 * Keys that are always whole numbers when MailerPress means them numerically.
	 *
	 * @since 0.9.15
	 * @var   string[]
	 */
	private const INTEGER_KEYS = array(
		'count',
		'pages',
		'total',
		'total_pages',
		'totalPages',
		'per_page',
		'perPages',
		'paged',
		'opens',
		'clicks',
		'sent',
		'delivered',
		'bounced',
		'unsubscribed',
		'failed',
		'pending',
		'processed',
		'subscribers',
		'total_count',
		'total_rows',
	);

	/**
	 * Private constructor — static utility.
	 */
	private function __construct() {}

	/**
	 * Walk a payload and coerce the known counter keys.
	 *
	 * Recurses through nested arrays because MailerPress nests its pagination inside `data`, and
	 * per-row counters inside each row.
	 *
	 * @since  0.9.15
	 * @param  mixed $payload Anything MailerPress returned.
	 * @return mixed The same shape, with counter keys cast to int.
	 */
	public static function normalize( $payload ) {
		if ( ! is_array( $payload ) ) {
			return $payload;
		}

		$out = array();

		foreach ( $payload as $key => $value ) {
			if ( is_array( $value ) ) {
				$out[ $key ] = self::normalize( $value );
				continue;
			}

			if ( is_string( $key ) && in_array( $key, self::INTEGER_KEYS, true ) && self::is_integer_string( $value ) ) {
				$out[ $key ] = (int) $value;
				continue;
			}

			$out[ $key ] = $value;
		}

		return $out;
	}

	/**
	 * Whether a value is a string that means a whole number.
	 *
	 * Deliberately narrow. `is_numeric()` alone would accept "1.5" and "1e3" and turn them into
	 * something the caller did not send; a counter that arrives as a float is a signal something
	 * else is wrong, and silently truncating it would hide that.
	 *
	 * @since  0.9.15
	 * @param  mixed $value Value to test.
	 * @return bool
	 */
	private static function is_integer_string( $value ): bool {
		if ( is_int( $value ) ) {
			return false;
		}

		return is_string( $value ) && 1 === preg_match( '/^-?\d+$/', $value );
	}
}
