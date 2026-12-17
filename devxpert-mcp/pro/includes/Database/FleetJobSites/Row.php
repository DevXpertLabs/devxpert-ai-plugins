<?php
/**
 * BerlinDB Row for one site's place in a fan-out job.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetJobSites
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetJobSites;

defined( 'ABSPATH' ) || exit;

/**
 * A single row of `{prefix}devxpert_pro_fleet_job_sites`.
 */
class Row extends \BerlinDB\Database\Kern\Row {

	/** @var int */         public $id            = 0;
	/** @var int */         public $job_id        = 0;
	/** @var string */      public $site_key      = '';
	/** @var string */      public $status        = 'pending';
	/** @var int */         public $items_done    = 0;
	/** @var int */         public $attempt_count = 0;
	/** @var string|null */ public $result        = null;
	/** @var string */      public $last_error    = '';
	/** @var string|null */ public $locked_until  = null;
	/** @var string */      public $locked_by     = '';
	/** @var string */      public $updated_at    = '';

	/**
	 * Constructor — casts the primitives the database hands back as strings.
	 *
	 * @since 0.11.0
	 *
	 * @param object|array $item Raw database row.
	 */
	public function __construct( $item ) {
		parent::__construct( $item );

		$this->id            = (int) $this->id;
		$this->job_id        = (int) $this->job_id;
		$this->items_done    = (int) $this->items_done;
		$this->attempt_count = (int) $this->attempt_count;
	}

	/**
	 * The stored answer, decoded. Null when the site has not answered.
	 *
	 * @since 0.11.0
	 * @return mixed
	 */
	public function result() {
		if ( null === $this->result || '' === $this->result ) {
			return null;
		}

		return json_decode( $this->result, true );
	}
}
