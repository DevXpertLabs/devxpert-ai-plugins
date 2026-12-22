<?php
/**
 * Turning "which sites?" into a definite list of them.
 *
 * The requirement this exists for is "install this on five of my ten sites",
 * so selection is a first-class input rather than something the caller is
 * trusted to have got right. Everything resolves to an explicit list BEFORE
 * any request is made, which is what lets the hub show the operator exactly
 * what is about to be touched — and a count is precisely the thing nobody can
 * check.
 *
 * ## Unknown keys are an error, not a silent skip
 *
 * If an assistant asks for five sites and one key is wrong, running on four is
 * the worst outcome available: the operator reads "done" and the fifth site was
 * never touched. Naming the bad key costs one round trip and removes a whole
 * class of silent partial success.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Site_Selection {

	/**
	 * The keyword meaning "every paired site".
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const ALL = 'all';

	/**
	 * Most sites one call may touch.
	 *
	 * Not a licence tier or a performance guess — a blast-radius ceiling. An
	 * assistant that has misunderstood the request should not be able to act
	 * on a thousand sites before anybody reads the confirmation. An operator
	 * with a larger fleet can still cover it in batches, deliberately.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	public const MAX_TARGETS = 100;

	/**
	 * Resolve a selection into roster rows.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $selection `"all"`, or an array of hub-side site keys.
	 * @return array<int, array<string, mixed>>|WP_Error Rows, in roster order.
	 */
	public static function resolve( $selection ) {
		$roster = Roster::all();

		if ( array() === $roster ) {
			return new WP_Error(
				'devxpert_pro_fleet_empty',
				__( 'No sites are connected yet. Connect one from Devxpert → Fleet first.', 'devxpert-mcp' )
			);
		}

		if ( self::means_all( $selection ) ) {
			return self::cap( $roster );
		}

		if ( ! is_array( $selection ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_selection',
				__( 'Say which sites to use: a list of site keys, or "all". Call "fleet/list-sites" first to see the keys.', 'devxpert-mcp' )
			);
		}

		$wanted = array();

		foreach ( $selection as $key ) {
			if ( is_string( $key ) && '' !== trim( $key ) ) {
				$wanted[] = sanitize_key( trim( $key ) );
			}
		}

		$wanted = array_values( array_unique( $wanted ) );

		if ( array() === $wanted ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_selection',
				__( 'That list held no site keys. Call "fleet/list-sites" to see which keys exist.', 'devxpert-mcp' )
			);
		}

		$by_key = array();

		foreach ( $roster as $site ) {
			$by_key[ (string) $site['key'] ] = $site;
		}

		$chosen  = array();
		$unknown = array();

		foreach ( $wanted as $key ) {
			if ( isset( $by_key[ $key ] ) ) {
				$chosen[] = $by_key[ $key ];
			} else {
				$unknown[] = $key;
			}
		}

		if ( array() !== $unknown ) {
			return new WP_Error(
				'devxpert_pro_fleet_unknown_site',
				sprintf(
					/* translators: 1: comma-separated unknown keys, 2: comma-separated known keys. */
					__( 'No connected site is called %1$s. The sites available are: %2$s', 'devxpert-mcp' ),
					implode( ', ', $unknown ),
					implode( ', ', array_keys( $by_key ) )
				)
			);
		}

		return self::cap( $chosen );
	}

	/**
	 * Whether a selection means every site.
	 *
	 * Accepts the keyword, the single-element list the keyword often arrives
	 * as, and an omitted value. An assistant writing `["all"]` means the same
	 * thing as `"all"`, and refusing it on a technicality would read as a bug.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $selection Raw selection.
	 * @return bool
	 */
	private static function means_all( $selection ): bool {
		if ( null === $selection || '' === $selection || array() === $selection ) {
			return true;
		}

		if ( is_string( $selection ) ) {
			return self::ALL === strtolower( trim( $selection ) );
		}

		if ( is_array( $selection ) && 1 === count( $selection ) ) {
			$only = reset( $selection );

			return is_string( $only ) && self::ALL === strtolower( trim( $only ) );
		}

		return false;
	}

	/**
	 * Refuse a selection larger than the ceiling.
	 *
	 * Refused rather than truncated. Silently dropping the tail would report
	 * success for sites that were never contacted, which is the failure mode
	 * this whole class is arranged to prevent.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int, array<string, mixed>> $sites Chosen rows.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private static function cap( array $sites ) {
		if ( count( $sites ) <= self::MAX_TARGETS ) {
			return array_values( $sites );
		}

		return new WP_Error(
			'devxpert_pro_fleet_too_many',
			sprintf(
				/* translators: 1: requested count, 2: the ceiling. */
				__( 'That selects %1$d sites and one call may touch at most %2$d. Name the sites explicitly, in batches.', 'devxpert-mcp' ),
				count( $sites ),
				self::MAX_TARGETS
			)
		);
	}
}
