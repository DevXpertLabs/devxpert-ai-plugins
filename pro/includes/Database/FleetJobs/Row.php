<?php
/**
 * BerlinDB Row for one fan-out job.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetJobs
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetJobs;

defined( 'ABSPATH' ) || exit;

/**
 * A single row of `{prefix}devxpert_pro_fleet_jobs`.
 */
class Row extends \BerlinDB\Database\Kern\Row {

	/** @var int */         public $id              = 0;
	/** @var string */      public $job_key         = '';
	/** @var string */      public $tool            = '';
	/** @var string|null */ public $arguments       = null;
	/** @var string */      public $chunk_arg       = '';
	/** @var int */         public $chunk_size      = 0;
	/** @var string */      public $risk            = 'read';
	/** @var string */      public $status          = 'running';
	/** @var string */      public $idempotency_key = '';
	/** @var int */         public $created_by      = 0;
	/** @var string */      public $created_at      = '';
	/** @var string */      public $updated_at      = '';

	/**
	 * Constructor — casts the primitives the database hands back as strings.
	 *
	 * @since 0.11.0
	 *
	 * @param object|array $item Raw database row.
	 */
	public function __construct( $item ) {
		parent::__construct( $item );

		$this->id         = (int) $this->id;
		$this->chunk_size = (int) $this->chunk_size;
		$this->created_by = (int) $this->created_by;
	}

	/**
	 * The stored arguments, decoded.
	 *
	 * An unreadable column yields an empty array rather than throwing. A job
	 * whose arguments cannot be read must not be resumable — sending a tool
	 * no arguments is a different call from the one that was confirmed — and
	 * {@see \Devxpert_Pro\Includes\Fleet\Job::arguments()} turns that into a
	 * named refusal. Fataling in the admin list would be worse.
	 *
	 * @since 0.11.0
	 * @return array<string, mixed>
	 */
	public function arguments(): array {
		if ( null === $this->arguments || '' === $this->arguments ) {
			return array();
		}

		$decoded = json_decode( $this->arguments, true );

		return is_array( $decoded ) ? $decoded : array();
	}
}
