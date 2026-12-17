<?php
/**
 * BerlinDB Row for one managed site.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetSites
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetSites;

defined( 'ABSPATH' ) || exit;

/**
 * A single row of `{prefix}devxpert_pro_fleet_sites`.
 */
class Row extends \BerlinDB\Database\Kern\Row {

	/** @var int */         public $id           = 0;
	/** @var string */      public $site_key     = '';
	/** @var string */      public $label        = '';
	/** @var string */      public $url          = '';
	/** @var string */      public $endpoint     = '';
	/** @var string */      public $host_key     = '';
	/** @var string|null */ public $privkey      = null;
	/** @var string */      public $last_status  = '';
	/** @var string|null */ public $last_call_at = null;
	/** @var string */      public $added_at     = '';

	/**
	 * Constructor — casts the primitive types the database hands back as
	 * strings.
	 *
	 * @since 0.11.0
	 *
	 * @param object|array $item Raw database row.
	 */
	public function __construct( $item ) {
		parent::__construct( $item );

		$this->id = (int) $this->id;
	}

	/**
	 * Return this row in the shape {@see \Devxpert_Pro\Includes\Fleet\Roster}
	 * has always returned.
	 *
	 * Two deliberate translations, so that moving from an option to a table
	 * changed no caller:
	 *
	 * - `site_key` is handed back as `key`. The column could not be named
	 *   `key` — it is reserved in MySQL — but the array key is what
	 *   `Child_Client`, `Ability` and the admin page have always read.
	 * - the datetimes become Unix integers, with NULL as 0. The admin page
	 *   does `(int) $site['last_call_at']` and feeds it to `human_time_diff`;
	 *   storing datetime buys a sortable, `date_query`-able column without
	 *   making that caller care.
	 *
	 * @since 0.11.0
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'key'          => $this->site_key,
			'label'        => $this->label,
			'url'          => $this->url,
			'endpoint'     => $this->endpoint,
			'host_key'     => $this->host_key,
			'privkey'      => self::decode_envelope( $this->privkey ),
			'added_at'     => self::to_timestamp( $this->added_at ),
			'last_call_at' => self::to_timestamp( $this->last_call_at ),
			'last_status'  => $this->last_status,
		);
	}

	/**
	 * Unwrap the stored sealed envelope.
	 *
	 * Returns an empty array on anything unreadable rather than throwing:
	 * `Child_Client::private_key()` already maps an unusable envelope to a
	 * named, actionable error ("remove the site and connect it again"), and
	 * that is a better outcome than a fatal in the admin list.
	 *
	 * @since 0.11.0
	 *
	 * @param string|null $stored Raw column value.
	 * @return array<string, mixed>
	 */
	private static function decode_envelope( ?string $stored ): array {
		if ( null === $stored || '' === $stored ) {
			return array();
		}

		$decoded = json_decode( $stored, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Convert a stored datetime to a Unix timestamp, NULL to 0.
	 *
	 * These are written by {@see \Devxpert_Pro\Includes\Fleet\Roster} from
	 * `current_time( 'mysql' )`, so they are in site-local time and must be
	 * read back the same way — a bare `strtotime` would read them in PHP's
	 * timezone and shift every timestamp by the site's offset.
	 * `get_gmt_from_date` is the function that pairs with that write.
	 *
	 * @since 0.11.0
	 *
	 * @param string|null $value Stored datetime.
	 * @return int
	 */
	private static function to_timestamp( ?string $value ): int {
		if ( null === $value || '' === $value || '0000-00-00 00:00:00' === $value ) {
			return 0;
		}

		return (int) get_gmt_from_date( $value, 'U' );
	}
}
