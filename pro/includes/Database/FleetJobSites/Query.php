<?php
/**
 * BerlinDB Query for a job's per-site rows.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Database\FleetJobSites
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Database\FleetJobSites;

defined( 'ABSPATH' ) || exit;

/**
 * Queries `{prefix}devxpert_pro_fleet_job_sites`.
 *
 * Everything inherited from BerlinDB is used as-is. The two bespoke methods
 * are {@see self::claim()} and {@see self::tally()}, and both bypass BerlinDB
 * on purpose — see their docblocks.
 */
class Query extends \BerlinDB\Database\Kern\Query {

	/**
	 * How long a claimed row stays claimed.
	 *
	 * Longer than one round can take — the fan-out budget plus one child
	 * timeout — so a round that is merely slow does not have its own rows
	 * stolen from under it. Short enough that a round killed outright
	 * (PHP fatal, worker reaped) frees its sites in a couple of minutes
	 * rather than wedging the job until somebody notices.
	 *
	 * MainWP's equivalent stall guard is four HOURS, which is right for a
	 * cron job nobody is watching and wrong here: a person is waiting, and a
	 * job they cannot resume for four hours reads as broken.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	public const LEASE = 120;

	/**
	 * Table name, without the wpdb prefix.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_name = 'devxpert_pro_fleet_job_sites';

	/**
	 * Table alias.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_alias = 'apfjs';

	/**
	 * Schema class for this query.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $table_schema = Schema::class;

	/**
	 * Singular item name.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_name = 'fleet_job_site';

	/**
	 * Plural item name.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_name_plural = 'fleet_job_sites';

	/**
	 * Row class for results.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $item_shape = Row::class;

	/**
	 * Object-cache group.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	protected $cache_group = 'devxpert_pro_fleet_job_sites';

	/**
	 * The states a site can still be worked from.
	 *
	 * `failed` is in here as well as `pending`, which is the whole retry
	 * policy: a site that refused or could not be reached is worth another go
	 * within the attempt cap, and keeping it visible as `failed` meanwhile is
	 * more use to a person watching than folding it back into `pending`.
	 *
	 * `done` and `unknown` are absent deliberately. `done` is finished;
	 * `unknown` is a write whose reply never came, and re-sending that is the
	 * one thing that can apply a change twice.
	 *
	 * Named once because {@see self::claim()} and {@see self::claimable()}
	 * must agree — if the count said there was work and the claim disagreed,
	 * a job would spin; if the claim said so and the count disagreed, a job
	 * would be closed with sites still to do.
	 *
	 * Held as the two values rather than a ready-made SQL fragment, so the
	 * `IN` list goes through `prepare()` as placeholders like every other
	 * value here. A constant containing SQL reads as safe and teaches the next
	 * person that interpolating one is normal.
	 *
	 * @since 0.11.0
	 * @var   array<int, string>
	 */
	private const CLAIMABLE = array( 'pending', 'failed' );

	/**
	 * `status IN (%s, %s)` with one placeholder per claimable state.
	 *
	 * @since 0.11.0
	 */
	private static function claimable_clause(): string {
		return 'status IN ( ' . implode( ', ', array_fill( 0, count( self::CLAIMABLE ), '%s' ) ) . ' )';
	}

	/**
	 * Take a lease on up to `$limit` of a job's claimable sites.
	 *
	 * ## Why this is a hand-written statement
	 *
	 * The whole value of a lease is that two rounds cannot take the same row.
	 * BerlinDB offers no conditional update — `update_item()` reads, then
	 * writes — so a claim built from it has a window between the read and the
	 * write in which a second round reads the same rows. For a read that
	 * wastes a request. For an install it applies the change twice. The
	 * condition has to be inside the UPDATE, so the UPDATE is written here.
	 *
	 * Two statements, and the ORDER matters: the UPDATE stamps this round's
	 * token on the rows it won, and the SELECT then asks which rows carry that
	 * token. Because the token is unique to this round, the SELECT cannot pick
	 * up a row another round claimed — so the pair is atomic in effect even
	 * though it is not one statement.
	 *
	 * `attempt_count` is incremented HERE, by the claim, rather than when a
	 * failure is recorded. A round that dies without recording anything has
	 * still spent an attempt, and counting only recorded failures would let a
	 * site that reliably kills PHP be retried for ever.
	 *
	 * Reads go direct too, not through `query()`: BerlinDB would serve the
	 * SELECT from a cache this class has just invalidated behind its back, and
	 * every cache-clearing method on the parent is private.
	 *
	 * @since 0.11.0
	 *
	 * @param int             $job_id       Job to claim from.
	 * @param int             $limit        Most rows to take.
	 * @param string          $owner        This round's token.
	 * @param int             $max_attempts Rows at or above this many attempts are left alone.
	 * @param array<int, int> $exclude      Row ids already attempted this round.
	 * @return array<int, Row> Claimed rows, in id order.
	 */
	public function claim( int $job_id, int $limit, string $owner, int $max_attempts, array $exclude = array() ): array {
		global $wpdb;

		if ( $job_id <= 0 || $limit <= 0 || '' === $owner ) {
			return array();
		}

		$table = $wpdb->prefix . $this->table_name;
		$now   = current_time( 'mysql' );

		// Site-local, matching every other datetime in this feature, so that
		// comparing `locked_until` against `current_time()` is a comparison of
		// like with like. `gmdate` on a local string looks wrong and is not:
		// `strtotime` reads it in PHP's timezone and `gmdate` writes it back in
		// the same one, so the pair is plain arithmetic on the string and never
		// shifts it by an offset.
		$until = gmdate( 'Y-m-d H:i:s', (int) strtotime( $now ) + self::LEASE );

		$claimable = self::claimable_clause();

		// A site already attempted in THIS round is skipped for the rest of
		// it. Without this the loop re-claims a site that failed instantly and
		// spends its whole attempt budget in one round — measured against a
		// real unreachable site, which burnt all three in under a second. The
		// retry then happens on the next round, which for an assistant-driven
		// job is the next tool call: a natural gap, and no column to store it
		// in. It also stops one dead site consuming the round's budget three
		// times over, which is the starvation `Fan_Out::healthy_first()`
		// exists to prevent.
		$skip = '';

		if ( array() !== $exclude ) {
			$skip = ' AND id NOT IN ( ' . implode( ', ', array_map( 'intval', $exclude ) ) . ' )';
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}`
				 SET locked_by = %s, locked_until = %s, attempt_count = attempt_count + 1, updated_at = %s
				 WHERE job_id = %d
				   AND {$claimable}
				   AND attempt_count < %d
				   AND ( locked_until IS NULL OR locked_until < %s )
				   {$skip}
				 ORDER BY id ASC
				 LIMIT %d",
				array_merge(
					array( $owner, $until, $now, $job_id ),
					self::CLAIMABLE,
					array( $max_attempts, $now, $limit )
				)
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE job_id = %d AND locked_by = %s ORDER BY id ASC",
				$job_id,
				$owner
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$claimed = array();

		foreach ( (array) $rows as $row ) {
			$claimed[] = new Row( $row );
		}

		return $claimed;
	}

	/**
	 * How many of a job's sites can still be claimed.
	 *
	 * @since 0.11.0
	 *
	 * @param int $job_id       Job to count.
	 * @param int $max_attempts Rows at or above this many attempts are spent.
	 * @return int
	 */
	public function claimable( int $job_id, int $max_attempts ): int {
		return $this->count_attempts( $job_id, false, $max_attempts );
	}

	/**
	 * How many of a job's sites are unfinished and out of attempts.
	 *
	 * The honest name for neither-done-nor-still-trying. Nothing will pick
	 * these up again, so a job holding only these is finished — but reporting
	 * them as finished work would be a lie, which is why they are counted
	 * apart.
	 *
	 * @since 0.11.0
	 *
	 * @param int $job_id       Job to count.
	 * @param int $max_attempts Rows at or above this many attempts are spent.
	 * @return int
	 */
	public function stalled( int $job_id, int $max_attempts ): int {
		return $this->count_attempts( $job_id, true, $max_attempts );
	}

	/**
	 * Count a job's unfinished sites, either side of the attempt cap.
	 *
	 * Takes a flag rather than a SQL fragment. An earlier version passed the
	 * `attempt_count` clause in as a string, which worked and was a bad idea:
	 * the number of placeholders in the statement then depended on an
	 * argument, so neither a reader nor the sniff could check that the
	 * replacements matched.
	 *
	 * Direct, for the same reason as {@see self::claim()}: this class writes
	 * behind BerlinDB's cache, so a cached count could disagree with the rows
	 * it is meant to describe.
	 *
	 * @since 0.11.0
	 *
	 * @param int  $job_id       Job to count.
	 * @param bool $spent        True for rows at or above the cap, false for below.
	 * @param int  $max_attempts The cap.
	 * @return int
	 */
	private function count_attempts( int $job_id, bool $spent, int $max_attempts ): int {
		global $wpdb;

		if ( $job_id <= 0 ) {
			return 0;
		}

		$table      = $wpdb->prefix . $this->table_name;
		$claimable  = self::claimable_clause();
		$comparison = $spent ? '>=' : '<';

		// `ignore` would not do here: it covers only the line after it, and the
		// statement below spans five. The interpolations are the table name,
		// the generated placeholder clause and a comparison operator chosen
		// from a boolean — no caller value reaches the SQL unprepared.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE job_id = %d AND {$claimable} AND attempt_count {$comparison} %d",
				array_merge( array( $job_id ), self::CLAIMABLE, array( $max_attempts ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return $count;
	}

	/**
	 * Count a job's sites by status, in one query.
	 *
	 * Asked on every round and on every admin page load, so the alternative —
	 * loading every row to count them — would mean reading a hundred result
	 * blobs to produce four integers.
	 *
	 * Direct for the same reason as the claim: this class writes behind
	 * BerlinDB's cache, so a cached tally could disagree with the rows it is
	 * meant to describe. A disagreement here reads as "9 done" beside nine
	 * rows that say otherwise, which is worse than a query.
	 *
	 * @since 0.11.0
	 *
	 * @param int $job_id Job to tally.
	 * @return array<string, int> Status => count, including statuses at zero.
	 */
	public function tally( int $job_id ): array {
		global $wpdb;

		$counts = array(
			'pending' => 0,
			'done'    => 0,
			'failed'  => 0,
			'unknown' => 0,
		);

		if ( $job_id <= 0 ) {
			return $counts;
		}

		$table = $wpdb->prefix . $this->table_name;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) AS n FROM `{$table}` WHERE job_id = %d GROUP BY status",
				$job_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( (array) $rows as $row ) {
			$counts[ (string) $row->status ] = (int) $row->n;
		}

		return $counts;
	}
}
