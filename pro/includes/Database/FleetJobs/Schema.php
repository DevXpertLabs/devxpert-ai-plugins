<?php
/**
 * BerlinDB Schema for a fan-out job.
 *
 * One row per "run this tool across these sites", holding the parts that are
 * the same for every site in it. What differs per site lives in
 * `{prefix}devxpert_pro_fleet_job_sites`, one row each.
 *
 * ## Why this is persisted at all, rather than handed back to the assistant
 *
 * The resume token could have been an opaque blob in the tool response, with
 * the AI carrying it between rounds and no table anywhere. That was rejected
 * for one reason: a write half-applied across thirty sites has to be
 * answerable after the conversation ends. With a blob, an assistant that drops
 * it — or a person who closes the tab — leaves the fleet in a state nobody can
 * read and nothing can finish. With a row, `Devxpert → Fleet` can say "18 done,
 * 2 failed, 10 never attempted" a week later.
 *
 * MainWP reached the same conclusion for the same reason: its restore jobs
 * carry `checkpoint`, `attempt_count`, `locked_until` and `last_error` in a
 * table rather than in the caller's hands.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetJobs
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Column and index definitions for `{prefix}devxpert_pro_fleet_jobs`.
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
		// The handle the assistant is given and passes back. Random rather
		// than the auto-increment id on purpose: an id is guessable, and an
		// assistant that increments one by mistake would resume a DIFFERENT
		// job — which, for a job that writes, means applying somebody else's
		// change. A random key makes a wrong token a 404 instead.
		array(
			'name'      => 'job_key',
			'type'      => 'varchar',
			'length'    => '191',
			'default'   => '',
			'cache_key' => true,
			'sortable'  => true,
		),
		// Relayed verbatim to each site. The hub does not know what it means.
		array(
			'name'    => 'tool',
			'type'    => 'varchar',
			'length'  => '191',
			'default' => '',
		),
		// JSON. `longtext` because this is caller-supplied and the hub has no
		// idea how large a legitimate argument set is for a tool it has never
		// heard of.
		array(
			'name'       => 'arguments',
			'type'       => 'longtext',
			'allow_null' => true,
		),
		// The declared chunk axis: the name of an argument holding a list that
		// may be applied in slices, and how many per slice. Empty and 0 mean
		// no chunking, which is the default.
		//
		// DECLARED, never inferred. See {@see \Devxpert_Pro\Includes\Fleet\Job::chunk_for()}
		// for why the hub refuses to guess which argument is safe to split.
		array(
			'name'    => 'chunk_arg',
			'type'    => 'varchar',
			'length'  => '191',
			'default' => '',
		),
		array(
			'name'     => 'chunk_size',
			'type'     => 'int',
			'length'   => '11',
			'unsigned' => true,
			'default'  => 0,
		),
		// A Risk constant, frozen at creation. Re-deriving it per round would
		// let an annotation change mid-job turn a confirmed write into an
		// unconfirmed one.
		array(
			'name'    => 'risk',
			'type'    => 'varchar',
			'length'  => '32',
			'default' => 'read',
		),
		// running | done | cancelled.
		array(
			'name'     => 'status',
			'type'     => 'varchar',
			'length'   => '32',
			'default'  => 'running',
			'sortable' => true,
		),
		// A caller-supplied key making a retried `ask` idempotent. Empty when
		// the caller gave none, which is the common case and must stay
		// non-unique — several keyless jobs coexist happily.
		//
		// Borrowed from WPVibe's `start_fleet_job`, which carries the same
		// field for the same reason: a tool call that times out on the client
		// side is indistinguishable, to the client, from one that never
		// arrived. Without a key the natural retry opens a SECOND job over the
		// same sites, and for a write that is the change attempted twice.
		array(
			'name'    => 'idempotency_key',
			'type'    => 'varchar',
			'length'  => '64',
			'default' => '',
		),
		// Who started it. A job outlives the conversation that created it, so
		// the admin screen has to be able to say whose it was.
		array(
			'name'     => 'created_by',
			'type'     => 'bigint',
			'length'   => '20',
			'unsigned' => true,
			'default'  => 0,
		),
		// Site-local, matching `devxpert_pro_fleet_sites`. BerlinDB's own
		// `created`/`modified` auto-fill writes GMT, so both are written
		// explicitly instead — mixing the two in one feature is how a
		// timestamp ends up off by the site's offset.
		array(
			'name'       => 'created_at',
			'type'       => 'datetime',
			'date_query' => true,
			'sortable'   => true,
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
		array(
			'name'    => 'job_key',
			'type'    => 'unique',
			'columns' => array( 'job_key' ),
		),
		// Serves the admin screen's one real question: which jobs are still
		// unfinished, newest first.
		array(
			'name'    => 'status_created',
			'type'    => 'key',
			'columns' => array( 'status', 'created_at' ),
		),
		// The idempotency lookup: a running job with this key, for this user.
		// Deliberately a plain key and not UNIQUE — the column is empty for
		// every job that named no key, and a unique index would let the first
		// keyless job block all the others.
		array(
			'name'    => 'idem_owner_status',
			'type'    => 'key',
			'columns' => array( 'idempotency_key', 'created_by', 'status' ),
		),
	);
}
