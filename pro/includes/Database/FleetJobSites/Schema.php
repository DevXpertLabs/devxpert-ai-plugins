<?php
/**
 * BerlinDB Schema for one site's place in a fan-out job.
 *
 * ## Why this is rows and not a JSON column on the job
 *
 * The job's progress could have been one `longtext` ledger on the job row.
 * That is the exact shape the roster was moved OUT of, for the exact reason
 * that applies here harder: recording an outcome would be a read-modify-write
 * of the whole ledger, and the outcomes arrive one per site with more than one
 * in flight. Site 47's result would silently overwrite site 12's — and here
 * the overwritten value is "this site already had the plugin installed",
 * losing which is how a change gets applied twice.
 *
 * One row per site makes each write touch only its own row.
 *
 * ## Why there is a lease and not just a status
 *
 * `status = 'pending'` alone cannot stop two rounds running at once. An
 * assistant is free to call the resume twice in parallel, and the second call
 * would read the same pending sites the first is mid-way through calling. For
 * a read that wastes a request; for an install it applies the change twice.
 * `locked_until`/`locked_by` is MainWP's answer to the same problem in its
 * restore jobs, and the claim that sets them is a single atomic statement —
 * see {@see Query::claim()}.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetJobSites
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetJobSites;

defined( 'ABSPATH' ) || exit;

/**
 * Column and index definitions for `{prefix}devxpert_pro_fleet_job_sites`.
 */
class Schema extends \BerlinDB\Database\Kern\Schema {

	/**
	 * Column definitions.
	 *
	 * @var array
	 */
	public $columns = array(
		array(
			'name'     => 'id',
			'type'     => 'bigint',
			'length'   => '20',
			'unsigned' => true,
			'extra'    => 'auto_increment',
			'sortable' => true,
		),
		array(
			'name'     => 'job_id',
			'type'     => 'bigint',
			'length'   => '20',
			'unsigned' => true,
			'default'  => 0,
			'sortable' => true,
		),
		// The roster's `site_key`, copied rather than joined on. A job keeps
		// its history after a site is detached: "this ran on acme-corp" stays
		// true and readable once acme-corp is gone, where a foreign key would
		// either block the removal or erase the record of what was done.
		array(
			'name'     => 'site_key',
			'type'     => 'varchar',
			'length'   => '191',
			'default'  => '',
			'sortable' => true,
		),
		// pending | done | failed | unknown.
		//
		// `unknown` is terminal and deliberately NOT retried: it means a write
		// whose reply never arrived, so the change may well have been applied.
		// Retrying it is the one action that can do real harm, which is why it
		// is a status of its own rather than a kind of failure.
		array(
			'name'     => 'status',
			'type'     => 'varchar',
			'length'   => '32',
			'default'  => 'pending',
			'sortable' => true,
		),
		// How many elements of the job's declared chunk list this site has
		// already had applied. The second axis of resume: a site part-way
		// through ten plugins re-enters at the eleventh, not the first.
		array(
			'name'     => 'items_done',
			'type'     => 'int',
			'length'   => '11',
			'unsigned' => true,
			'default'  => 0,
		),
		// Incremented on every claim, not on every failure, so a round that
		// dies mid-call still counts against the cap. Without that a site that
		// kills PHP outright would be retried for ever.
		array(
			'name'     => 'attempt_count',
			'type'     => 'int',
			'length'   => '11',
			'unsigned' => true,
			'default'  => 0,
		),
		// The site's own answer, JSON-encoded, kept so the job can be read
		// back after the conversation that started it has gone.
		array(
			'name'       => 'result',
			'type'       => 'longtext',
			'allow_null' => true,
		),
		// The child's own wording, truncated. Why the site is in the state it
		// is in, which is the only thing that makes a failed row actionable.
		array(
			'name'    => 'last_error',
			'type'    => 'varchar',
			'length'  => '255',
			'default' => '',
		),
		array(
			'name'       => 'locked_until',
			'type'       => 'datetime',
			'allow_null' => true,
			'default'    => null,
			'date_query' => true,
		),
		// A per-round token, not a user id. Identifies the round holding the
		// lease so the claim can select back exactly the rows it just took.
		array(
			'name'    => 'locked_by',
			'type'    => 'varchar',
			'length'  => '64',
			'default' => '',
		),
		array(
			'name'       => 'updated_at',
			'type'       => 'datetime',
			'date_query' => true,
			'sortable'   => true,
		),
	);

	/**
	 * Index definitions.
	 *
	 * @var array
	 */
	public $indexes = array(
		array(
			'name'    => 'primary',
			'type'    => 'primary',
			'columns' => array( 'id' ),
		),
		// One row per site per job, as a structural guarantee. Two rows for
		// one site in one job would mean a site called twice for the same
		// work, which for a write is the failure mode this whole feature is
		// arranged to prevent.
		array(
			'name'    => 'job_site',
			'type'    => 'unique',
			'columns' => array( 'job_id', 'site_key' ),
		),
		// Serves the claim, which is the hot query: the pending rows of one
		// job, in id order.
		array(
			'name'    => 'job_status',
			'type'    => 'key',
			'columns' => array( 'job_id', 'status', 'id' ),
		),
	);
}
