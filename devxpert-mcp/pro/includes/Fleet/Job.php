<?php
/**
 * A fan-out that survives the request it started in.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use Devxpert_Pro\Includes\Database\FleetJobs\Query as Jobs;
use Devxpert_Pro\Includes\Database\FleetJobs\Row as Job_Row;
use Devxpert_Pro\Includes\Database\FleetJobSites\Query as Job_Sites;
use Devxpert_Pro\Includes\Database\FleetJobSites\Row as Site_Row;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * A fan-out that survives the request it started in.
 *
 * ## The problem this solves
 *
 * One request cannot finish a large write. `Child_Client` allows a site 30
 * seconds and {@see Fan_Out} allows the whole call 45, so a single slow site
 * eats two-thirds of the budget and a fleet of thirty writes cannot be covered
 * in one go. Measured, not assumed: updating ten plugins on ONE site outran the
 * 30-second child timeout, while three fitted comfortably.
 *
 * So the work is done a round at a time, and where it got to is written down.
 *
 * ## Why the progress is a ledger and not a position
 *
 * The obvious resume token is a number — "we did sites 1 to 5, carry on at 6".
 * That is wrong in two ways that both end with a site silently skipped or
 * silently repeated:
 *
 *   - the roster changes. A site paired or detached between rounds shifts every
 *     position after it, so round two starts somewhere nobody chose.
 *   - a site that already succeeded must never be re-attempted. For a read
 *     that is waste; for `plugins/install-plugin` it is the change applied
 *     twice.
 *
 * MainWP, which has had years to get this wrong, never stores an offset. Its
 * batch updater asks `WHERE done_stamp < run_start_stamp` — "which sites are
 * not finished yet" — recomputed every tick. This class is that idea with the
 * ledger made explicit: one row per site, carrying its own status, and the next
 * round asks for `status = 'pending'`.
 *
 * ## Two axes, because there are two ways to be too big
 *
 * Too many sites for one budget is the obvious one. Too much work for one SITE
 * is the other, and it is the one that was actually hit first. A job may
 * therefore declare a chunk axis — `{argument: "plugins", size: 3}` — and each
 * site advances through its own list a slice at a time, re-entering where it
 * left off. MainWP paginates both axes too, at a fixed three and three.
 *
 * ## Why the caller declares the chunk axis instead of the hub finding it
 *
 * The hub could look at the arguments, spot the longest array and slice that.
 * It must not. Splitting `{"plugins": [...]}` into batches is harmless;
 * splitting `{"roles": [...]}` on a user update is not — the first batch would
 * REPLACE the user's roles with a subset, and the next would replace those.
 * Same shape, opposite safety, and nothing in the argument tells them apart
 * without knowing what the tool does. This hub deliberately does not know what
 * it forwards, so it asks instead of guessing.
 */
final class Job {

	/**
	 * A job is still being worked through.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const RUNNING = 'running';

	/**
	 * Every site reached a terminal state.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const DONE = 'done';

	/**
	 * Abandoned by a person. Terminal, and never resumable: a cancelled job
	 * that could be resumed is a cancellation that did not happen.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const CANCELLED = 'cancelled';

	/**
	 * Not yet attempted, or attempted and worth attempting again.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const PENDING = 'pending';

	/**
	 * The site did the work and said so.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const SITE_DONE = 'done';

	/**
	 * The site refused, or could not be reached. Retried up to the cap.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const SITE_FAILED = 'failed';

	/**
	 * A write whose reply never arrived.
	 *
	 * Terminal, and deliberately never retried. {@see Fan_Out::lost_write()}
	 * records WHY: a ten-plugin update outran the timeout, was reported as
	 * failed, and had in fact been applied in full. Retrying that is how an
	 * operator does damage while following instructions, so this status exists
	 * to make the automatic retry impossible rather than merely discouraged.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const SITE_UNKNOWN = 'unknown';

	/**
	 * How many times one site may be attempted within a job.
	 *
	 * A transient blip deserves another go; a site that is simply down should
	 * not be able to consume every future round's budget. Three is MainWP's
	 * order of magnitude for the same decision.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	public const MAX_ATTEMPTS = 3;

	/**
	 * How long an unfinished job stays resumable.
	 *
	 * Not a cleanup window — the row is kept either way — but the point past
	 * which resuming is refused. A fortnight-old half-finished install should
	 * be re-decided by a person, not continued by an assistant that found the
	 * key in an old transcript: the fleet has moved on, and "carry on from
	 * where we were" is no longer a safe description of what would happen.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	public const RESUMABLE_FOR = 7 * DAY_IN_SECONDS;

	/**
	 * The job row.
	 *
	 * @since 0.11.0
	 * @var   Job_Row
	 */
	private $row;

	/**
	 * Wrap a job row.
	 *
	 * @since 0.11.0
	 *
	 * @param Job_Row $row Row from the jobs table.
	 */
	private function __construct( Job_Row $row ) {
		$this->row = $row;
	}

	/**
	 * Open a job over a resolved selection of sites.
	 *
	 * The per-site rows are inserted in {@see Fan_Out::healthy_first()} order,
	 * which is what makes the claim's `ORDER BY id` the right order without
	 * re-sorting every round. Doing it once at creation also makes the
	 * sequence stable: two rounds of the same job ask in the same order, so a
	 * person watching can follow it.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int, array<string, mixed>> $sites     Resolved roster rows.
	 * @param string                           $tool      Tool name, relayed verbatim.
	 * @param array<string, mixed>             $arguments Arguments, as given.
	 * @param array<string, mixed>             $opts      `risk` (a {@see Risk} constant),
	 *                                                    `chunk` (`['argument' => string,
	 *                                                    'size' => int]`).
	 * @return Job|WP_Error
	 */
	public static function open( array $sites, string $tool, array $arguments, array $opts = array() ) {
		if ( array() === $sites ) {
			return new WP_Error(
				'devxpert_pro_fleet_job_no_sites',
				__( 'A job needs at least one site.', 'devxpert-mcp' )
			);
		}

		$chunk = self::normalize_chunk( $opts['chunk'] ?? null, $arguments );

		if ( is_wp_error( $chunk ) ) {
			return $chunk;
		}

		$idempotency_key = isset( $opts['idempotency_key'] )
			? substr( sanitize_text_field( (string) $opts['idempotency_key'] ), 0, 64 )
			: '';

		// A retry attaches to the job it is retrying instead of opening a
		// second one over the same sites.
		//
		// The case this exists for is not an assistant being careless. A tool
		// call that times out on the client side is indistinguishable, from
		// the client, from one that never arrived — so retrying is the correct
		// thing for it to do, and without a key the correct thing starts a
		// second fan-out. For a write that is the change attempted twice,
		// which is the single outcome this whole feature is arranged to
		// prevent.
		if ( '' !== $idempotency_key ) {
			$existing = self::find_by_idempotency_key( $idempotency_key );

			if ( $existing instanceof self ) {
				return $existing;
			}
		}

		self::prune();

		$now  = current_time( 'mysql' );
		$jobs = new Jobs();

		$id = $jobs->add_item(
			array(
				'job_key'         => self::mint_key(),
				'tool'            => $tool,
				'arguments'       => (string) wp_json_encode( $arguments ),
				'chunk_arg'       => $chunk['argument'],
				'chunk_size'      => $chunk['size'],
				'risk'            => isset( $opts['risk'] ) ? (string) $opts['risk'] : Risk::READ,
				'status'          => self::RUNNING,
				'idempotency_key' => $idempotency_key,
				'created_by'      => get_current_user_id(),
				'created_at'      => $now,
				'updated_at'      => $now,
			)
		);

		if ( empty( $id ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_job_not_created',
				__( 'The job could not be recorded, so it was not started. Nothing was sent to any site.', 'devxpert-mcp' )
			);
		}

		$site_rows = new Job_Sites();

		foreach ( Fan_Out::healthy_first( $sites ) as $site ) {
			$site_rows->add_item(
				array(
					'job_id'     => (int) $id,
					'site_key'   => (string) $site['key'],
					'status'     => self::PENDING,
					'updated_at' => $now,
				)
			);
		}

		$row = $jobs->get_item( (int) $id );

		if ( ! $row instanceof Job_Row ) {
			return new WP_Error(
				'devxpert_pro_fleet_job_not_created',
				__( 'The job was recorded but could not be read back.', 'devxpert-mcp' )
			);
		}

		return new self( $row );
	}

	/**
	 * Forget finished jobs past the window in which they could be resumed.
	 *
	 * Every fan-out opens a job, so without this the two tables grow for ever:
	 * an agency running fifty requests a day across thirty sites leaves fifteen
	 * hundred rows a day behind. Once a job is beyond {@see self::RESUMABLE_FOR}
	 * it cannot be resumed, so the rows describe work nothing can act on.
	 *
	 * Driven from {@see self::open()} rather than WP-Cron, deliberately: the
	 * only thing that makes these tables grow is opening jobs, so the tidying
	 * belongs where the growth happens and there is no schedule to go wrong.
	 * Unfinished jobs are left alone whatever their age — they are a record of
	 * something half-applied to somebody's website, and that is exactly what a
	 * person needs to still be able to read.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public static function prune(): void {
		global $wpdb;

		$jobs   = $wpdb->prefix . 'devxpert_pro_fleet_jobs';
		$sites  = $wpdb->prefix . 'devxpert_pro_fleet_job_sites';
		$cutoff = gmdate( 'Y-m-d H:i:s', (int) strtotime( current_time( 'mysql' ) ) - self::RESUMABLE_FOR );

		// Bounded per call, so tidying never becomes the expensive part of
		// starting a job. A backlog simply takes a few jobs to clear.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$stale = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `{$jobs}` WHERE status <> %s AND created_at < %s LIMIT 100", self::RUNNING, $cutoff ) );

		if ( array() === $stale ) {
			return;
		}

		$ids = implode( ',', array_map( 'intval', $stale ) );

		// Children first: if the parent went first and the second statement
		// never ran, the orphaned site rows would be unreachable — no screen
		// lists them and no query joins to them.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM `{$sites}` WHERE job_id IN ({$ids})" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM `{$jobs}` WHERE id IN ({$ids})" );

		wp_cache_flush_group( 'devxpert_pro_fleet_jobs' );
		wp_cache_flush_group( 'devxpert_pro_fleet_job_sites' );
	}

	/**
	 * A still-running job this user opened under the same idempotency key.
	 *
	 * Scoped to the current user as well as the key, so one administrator's
	 * retry cannot attach to another's job merely because both chose the
	 * obvious string. Scoped to RUNNING because a key is only meaningful
	 * while there is something left to carry on — reusing one after the job
	 * finished means a new request that happens to share a label, and
	 * returning the finished job would silently do nothing.
	 *
	 * @since 0.11.2
	 *
	 * @param string $idempotency_key Caller-supplied key.
	 * @return self|null
	 */
	private static function find_by_idempotency_key( string $idempotency_key ): ?self {
		$rows = ( new Jobs() )->query(
			array(
				'idempotency_key' => $idempotency_key,
				'created_by'      => get_current_user_id(),
				'status'          => self::RUNNING,
				'number'          => 1,
				'orderby'         => 'id',
				'order'           => 'DESC',
			)
		);

		foreach ( (array) $rows as $row ) {
			if ( $row instanceof Job_Row && '' !== $row->idempotency_key ) {
				return new self( $row );
			}
		}

		return null;
	}

	/**
	 * The key this job was opened under, or '' when none was given.
	 *
	 * @since 0.11.2
	 */
	public function idempotency_key(): string {
		return $this->row->idempotency_key;
	}

	/**
	 * Find a job by the key an assistant was given.
	 *
	 * Every refusal is named, because each needs a different response from the
	 * caller and "job not found" for all four would send an assistant round in
	 * circles.
	 *
	 * @since 0.11.0
	 *
	 * @param string $job_key Public job handle.
	 * @return Job|WP_Error
	 */
	public static function find( string $job_key ) {
		$job_key = sanitize_key( trim( $job_key ) );

		if ( '' === $job_key ) {
			return new WP_Error(
				'devxpert_pro_fleet_job_unknown',
				__( 'No job key given.', 'devxpert-mcp' ),
				array( 'status' => 400 )
			);
		}

		$row = ( new Jobs() )->get_item_by( 'job_key', $job_key );

		if ( ! $row instanceof Job_Row || 0 === $row->id ) {
			return new WP_Error(
				'devxpert_pro_fleet_job_unknown',
				sprintf(
					/* translators: %s: the job key that was asked for. */
					__( 'There is no fleet job called "%s". Start the request again without a job key.', 'devxpert-mcp' ),
					$job_key
				),
				array( 'status' => 404 )
			);
		}

		$job = new self( $row );

		if ( self::CANCELLED === $row->status ) {
			return new WP_Error(
				'devxpert_pro_fleet_job_cancelled',
				__( 'That job was cancelled and cannot be resumed. Start the request again if it is still wanted.', 'devxpert-mcp' ),
				array( 'status' => 409 )
			);
		}

		if ( $job->is_stale() ) {
			return new WP_Error(
				'devxpert_pro_fleet_job_stale',
				sprintf(
					/* translators: %s: human-readable age, e.g. "2 weeks". */
					__( 'That job was started %s ago and is too old to carry on. The fleet may have changed since. Ask again from the beginning so the person can see what would be affected now.', 'devxpert-mcp' ),
					human_time_diff( $job->created_at() )
				),
				array( 'status' => 409 )
			);
		}

		return $job;
	}

	/**
	 * Jobs that never reached the end, newest first.
	 *
	 * The admin screen's whole reason for carrying a jobs panel: a write that
	 * stopped half way is the one thing about this feature a person needs to
	 * be able to find later, without the conversation that started it.
	 *
	 * Includes jobs too old to resume. They are still a record of what was
	 * applied where, and hiding them would mean the screen going quiet exactly
	 * when somebody comes looking.
	 *
	 * @since 0.11.0
	 *
	 * @param int $limit Most to return.
	 * @return array<int, Job>
	 */
	public static function unfinished( int $limit = 20 ): array {
		$rows = ( new Jobs() )->query(
			array(
				'status'  => self::RUNNING,
				'number'  => max( 1, $limit ),
				'orderby' => 'created_at',
				'order'   => 'DESC',
			)
		);

		$jobs = array();

		foreach ( (array) $rows as $row ) {
			if ( $row instanceof Job_Row ) {
				$jobs[] = new self( $row );
			}
		}

		return $jobs;
	}

	/**
	 * Take a lease on the next few sites awaiting work.
	 *
	 * @since 0.11.0
	 *
	 * @param int             $limit   Most rows to take.
	 * @param array<int, int> $exclude Row ids already attempted this round.
	 * @return array<int, Site_Row>
	 */
	public function claim( int $limit, array $exclude = array() ): array {
		return ( new Job_Sites() )->claim(
			$this->row->id,
			$limit,
			self::mint_key(),
			self::MAX_ATTEMPTS,
			$exclude
		);
	}

	/**
	 * The arguments to send to one site, with its chunk applied.
	 *
	 * Unchunked jobs get the arguments verbatim, which is the common case and
	 * the one the hub's ignorance depends on.
	 *
	 * @since 0.11.0
	 *
	 * @param Site_Row $site Claimed row.
	 * @return array<string, mixed>
	 */
	public function arguments_for( Site_Row $site ): array {
		$arguments = $this->arguments();

		if ( ! $this->is_chunked() ) {
			return $arguments;
		}

		$list = $this->chunk_list();

		if ( array() === $list ) {
			return $arguments;
		}

		return self::plant(
			$arguments,
			$this->row->chunk_arg,
			array_slice( $list, $site->items_done, $this->row->chunk_size )
		);
	}

	/**
	 * How many items this site would be handed next.
	 *
	 * @since 0.11.0
	 *
	 * @param Site_Row $site Claimed row.
	 * @return int
	 */
	public function slice_size( Site_Row $site ): int {
		if ( ! $this->is_chunked() ) {
			return 0;
		}

		return count( array_slice( $this->chunk_list(), $site->items_done, $this->row->chunk_size ) );
	}

	/**
	 * Write down what one site did.
	 *
	 * Called as each site answers rather than once at the end of the round,
	 * deliberately. A round killed half way through — PHP's limit, a reaped
	 * worker — must leave the sites that already answered recorded as
	 * answered, or the next round repeats their work. Which, for a write, is
	 * the whole hazard.
	 *
	 * A successful site in a CHUNKED job is only finished when its list is
	 * exhausted; until then it goes back to pending with its place kept.
	 *
	 * @since 0.11.0
	 *
	 * @param Site_Row $site   Claimed row.
	 * @param string   $status One of the `SITE_*` constants.
	 * @param mixed    $result The site's answer, or null.
	 * @param string   $error  The site's own wording for a refusal.
	 * @return void
	 */
	public function record( Site_Row $site, string $status, $result = null, string $error = '' ): void {
		$advanced = $site->items_done;
		$settled  = $status;

		if ( self::SITE_DONE === $status && $this->is_chunked() ) {
			$advanced += $this->slice_size( $site );

			if ( $advanced < count( $this->chunk_list() ) ) {
				$settled = self::PENDING;
			}
		}

		( new Job_Sites() )->update_item(
			$site->id,
			array(
				'status'       => $settled,
				'items_done'   => $advanced,
				'result'       => null === $result ? null : (string) wp_json_encode( $result ),
				'last_error'   => mb_substr( $error, 0, 255 ),
				'locked_until' => null,
				'locked_by'    => '',
				'updated_at'   => current_time( 'mysql' ),
			)
		);

		$this->touch();
	}

	/**
	 * Mark a site failed for good, without spending further rounds on it.
	 *
	 * For a failure that cannot come right by being retried — the site was
	 * detached from the roster while the job was part-way through, say.
	 * {@see self::record()} with `SITE_FAILED` is the retryable kind; this
	 * exhausts the attempts so the claim stops offering it, rather than
	 * calling a site that is no longer managed twice more to prove it.
	 *
	 * @since 0.11.0
	 *
	 * @param Site_Row $site   Claimed row.
	 * @param string   $reason Why, in the operator's language.
	 * @return void
	 */
	public function abandon( Site_Row $site, string $reason ): void {
		( new Job_Sites() )->update_item(
			$site->id,
			array(
				'status'        => self::SITE_FAILED,
				'attempt_count' => self::MAX_ATTEMPTS,
				'last_error'    => mb_substr( $reason, 0, 255 ),
				'locked_until'  => null,
				'locked_by'     => '',
				'updated_at'    => current_time( 'mysql' ),
			)
		);

		$this->touch();
	}

	/**
	 * Give back a lease on a site that was claimed but never called.
	 *
	 * The budget ran out before this site's turn. It is still pending, and —
	 * this is the part worth stating — its attempt does NOT count. The claim
	 * increments `attempt_count` so that a round which dies outright still
	 * spends one, which is right; but a round that merely ran out of time
	 * never contacted this site, and letting that burn an attempt would retire
	 * a healthy site after three slow rounds.
	 *
	 * @since 0.11.0
	 *
	 * @param Site_Row $site Claimed row.
	 * @return void
	 */
	public function release( Site_Row $site ): void {
		( new Job_Sites() )->update_item(
			$site->id,
			array(
				'status'        => self::PENDING,
				'attempt_count' => max( 0, $site->attempt_count - 1 ),
				'locked_until'  => null,
				'locked_by'     => '',
				'updated_at'    => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Close the job if there is nothing left to do.
	 *
	 * "Nothing left" means nothing CLAIMABLE, which counts a site out of
	 * attempts as finished with — it is never going to be picked up again, so
	 * a job holding only those is over whether or not it succeeded.
	 * {@see self::progress()} reports them as `stalled` so that "over" is not
	 * mistaken for "worked".
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function settle(): void {
		if ( $this->has_work() ) {
			$this->touch();

			return;
		}

		( new Jobs() )->update_item(
			$this->row->id,
			array(
				'status'     => self::DONE,
				'updated_at' => current_time( 'mysql' ),
			)
		);

		$this->row->status = self::DONE;
	}

	/**
	 * Abandon the job.
	 *
	 * Sites already done stay done. This stops anything further being sent,
	 * which is all cancelling can honestly mean once requests have gone out.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	public function cancel(): void {
		( new Jobs() )->update_item(
			$this->row->id,
			array(
				'status'     => self::CANCELLED,
				'updated_at' => current_time( 'mysql' ),
			)
		);

		$this->row->status = self::CANCELLED;
	}

	/**
	 * Is there a site still claimable?
	 *
	 * Asks the same predicate the claim uses, rather than a second query
	 * shaped like it: the two disagreeing is how a job either spins for ever
	 * or closes with sites still to do.
	 *
	 * @since 0.11.0
	 */
	public function has_work(): bool {
		return ( new Job_Sites() )->claimable( $this->row->id, self::MAX_ATTEMPTS ) > 0;
	}

	/**
	 * Counts by site status, plus the two numbers a caller actually acts on.
	 *
	 * The four statuses say what happened. The two derived numbers say what is
	 * left, and they are not the same thing — a site counted under `failed` may
	 * still have attempts in hand, so `failed` is not a count of sites that are
	 * finished with:
	 *
	 *   - `remaining`: sites that can still be claimed. This, not `pending`, is
	 *     what decides whether the job is finished.
	 *   - `stalled`: sites neither done nor still being tried, because their
	 *     attempts are spent. Nothing will pick these up again.
	 *
	 * @since 0.11.0
	 * @return array<string, int>
	 */
	public function progress(): array {
		$rows  = new Job_Sites();
		$tally = $rows->tally( $this->row->id );

		$tally['total']     = array_sum( $tally );
		$tally['remaining'] = $rows->claimable( $this->row->id, self::MAX_ATTEMPTS );
		$tally['stalled']   = $rows->stalled( $this->row->id, self::MAX_ATTEMPTS );

		return $tally;
	}

	/**
	 * Every site row of this job, in the order they are worked through.
	 *
	 * @since 0.11.0
	 * @return array<int, Site_Row>
	 */
	public function sites(): array {
		$rows = ( new Job_Sites() )->query(
			array(
				'job_id'  => $this->row->id,
				'number'  => 0,
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Push the job's `updated_at` forward.
	 *
	 * @since 0.11.0
	 * @return void
	 */
	private function touch(): void {
		( new Jobs() )->update_item(
			$this->row->id,
			array( 'updated_at' => current_time( 'mysql' ) )
		);
	}

	/**
	 * The arguments as stored.
	 *
	 * @since 0.11.0
	 * @return array<string, mixed>
	 */
	public function arguments(): array {
		return $this->row->arguments();
	}

	/**
	 * The declared chunk list, or an empty array when unchunked.
	 *
	 * @since 0.11.0
	 * @return array<int, mixed>
	 */
	public function chunk_list(): array {
		$list = self::dig( $this->arguments(), $this->row->chunk_arg );

		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Read a dotted path out of an argument set.
	 *
	 * ## Why a path and not just a key
	 *
	 * The case this feature was built for goes through the toolset
	 * indirection, where the call is
	 * `{action: "execute", ability: "...", parameters: {plugins: [...]}}`.
	 * The list is therefore NOT a top-level argument, and a chunk that could
	 * only name top-level keys would have been unusable for the ten-plugin
	 * update that prompted the whole design — while appearing to work.
	 *
	 * Still declared rather than discovered: `parameters.plugins` is the
	 * caller saying where the list is, not the hub going looking for one.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $arguments Argument set.
	 * @param string               $path      Dot-separated path, e.g. `parameters.plugins`.
	 * @return mixed Null when the path does not resolve.
	 */
	private static function dig( array $arguments, string $path ) {
		$cursor = $arguments;

		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
				return null;
			}

			$cursor = $cursor[ $segment ];
		}

		return $cursor;
	}

	/**
	 * Write a value at a dotted path, returning the changed argument set.
	 *
	 * Only ever called for a path {@see self::normalize_chunk()} has already
	 * resolved to a list, so every segment above it exists and is an array.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $arguments Argument set.
	 * @param string               $path      Dot-separated path.
	 * @param mixed                $value     What to put there.
	 * @return array<string, mixed>
	 */
	private static function plant( array $arguments, string $path, $value ): array {
		$segments = explode( '.', $path );
		$depth    = count( $segments );
		$cursor   = &$arguments;

		while ( $depth > 1 ) {
			$segment = array_shift( $segments );
			--$depth;

			if ( ! isset( $cursor[ $segment ] ) || ! is_array( $cursor[ $segment ] ) ) {
				$cursor[ $segment ] = array();
			}

			$cursor = &$cursor[ $segment ];
		}

		$cursor[ $segments[0] ] = $value;
		unset( $cursor );

		return $arguments;
	}

	/**
	 * Does this job apply its work in slices?
	 *
	 * @since 0.11.0
	 */
	public function is_chunked(): bool {
		return '' !== $this->row->chunk_arg && $this->row->chunk_size > 0;
	}

	/**
	 * Is this job past the point where resuming is still honest?
	 *
	 * @since 0.11.0
	 */
	public function is_stale(): bool {
		return ( time() - $this->created_at() ) > self::RESUMABLE_FOR;
	}

	/**
	 * Public job handle.
	 *
	 * @since 0.11.0
	 */
	public function key(): string {
		return $this->row->job_key;
	}

	/**
	 * Tool name, relayed verbatim to every site.
	 *
	 * @since 0.11.0
	 */
	public function tool(): string {
		return $this->row->tool;
	}

	/**
	 * The {@see Risk} constant frozen at creation.
	 *
	 * @since 0.11.0
	 */
	public function risk(): string {
		return $this->row->risk;
	}

	/**
	 * Job status: one of RUNNING, DONE, CANCELLED.
	 *
	 * @since 0.11.0
	 */
	public function status(): string {
		return $this->row->status;
	}

	/**
	 * Who started it.
	 *
	 * @since 0.11.0
	 */
	public function author(): int {
		return $this->row->created_by;
	}

	/**
	 * When it was started, as a Unix timestamp.
	 *
	 * @since 0.11.0
	 */
	public function created_at(): int {
		return self::to_timestamp( $this->row->created_at );
	}

	/**
	 * When it last changed, as a Unix timestamp.
	 *
	 * @since 0.11.0
	 */
	public function updated_at(): int {
		return self::to_timestamp( $this->row->updated_at );
	}

	/**
	 * Validate a caller-declared chunk axis.
	 *
	 * Refused rather than ignored when it does not describe the arguments
	 * given. An assistant that names the wrong argument has misunderstood the
	 * request, and silently running the whole thing unchunked would hand it the
	 * timeout it was trying to avoid — while reporting success.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed                $chunk     Raw `chunk` input.
	 * @param array<string, mixed> $arguments The job's arguments.
	 * @return array{argument: string, size: int}|WP_Error
	 */
	private static function normalize_chunk( $chunk, array $arguments ) {
		$none = array(
			'argument' => '',
			'size'     => 0,
		);

		if ( null === $chunk || array() === $chunk || '' === $chunk ) {
			return $none;
		}

		if ( ! is_array( $chunk ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_chunk',
				__( 'The "chunk" option takes an object naming the argument to split and how many per round, e.g. {"argument": "plugins", "size": 3}.', 'devxpert-mcp' ),
				array( 'status' => 400 )
			);
		}

		$argument = isset( $chunk['argument'] ) ? (string) $chunk['argument'] : '';
		$size     = isset( $chunk['size'] ) ? (int) $chunk['size'] : 0;

		if ( '' === $argument || $size < 1 ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_chunk',
				__( 'Chunking needs both the name of the argument to split and a size of at least 1.', 'devxpert-mcp' ),
				array( 'status' => 400 )
			);
		}

		if ( ! is_array( self::dig( $arguments, $argument ) ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_bad_chunk',
				sprintf(
					/* translators: 1: the argument named for chunking, 2: comma-separated argument names. */
					__( 'There is no list at "%1$s" to split. Use a dotted path when the list is nested — for a toolset call it is usually "parameters.<name>". The top-level arguments given are: %2$s', 'devxpert-mcp' ),
					$argument,
					array() === $arguments ? __( '(none)', 'devxpert-mcp' ) : implode( ', ', array_keys( $arguments ) )
				),
				array( 'status' => 400 )
			);
		}

		return array(
			'argument' => $argument,
			'size'     => $size,
		);
	}

	/**
	 * A random, URL-safe handle.
	 *
	 * Also used for the per-round lease token, which needs the same property
	 * for the same reason: it must not collide with another round's.
	 *
	 * @since 0.11.0
	 */
	private static function mint_key(): string {
		return 'fj' . wp_generate_password( 18, false, false );
	}

	/**
	 * Convert a stored datetime to a Unix timestamp.
	 *
	 * These are written from `current_time( 'mysql' )` — site-local, matching
	 * the roster — so they must be read back the same way. A bare `strtotime`
	 * would read them in PHP's timezone and shift every one by the site's
	 * offset.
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
