<?php
/**
 * Working one round of a job, and saying where it got to.
 *
 * ## The division of labour
 *
 * {@see Job} owns what is written down. {@see Fan_Out} owns talking to sites —
 * the budget, the refusal detection, the difference between a failed write and
 * one whose outcome nobody knows. This class is the join: it claims the next
 * few sites, hands them to the fan-out, writes each answer back as it arrives,
 * and reports what remains.
 *
 * Keeping it separate is what lets `Fan_Out` stay a pure function of its
 * inputs — it has no idea a table exists — so every behaviour already pinned
 * about it stays pinned.
 *
 * ## Why the AI is the scheduler, and why that is better than a queue
 *
 * MainWP and Laravel both need background workers for this: MainWP's batch
 * updater does three sites per WP-Cron tick, Laravel's `Bus::batch()` hands
 * jobs to a queue worker. Both need one because nobody is waiting — the person
 * asked for it hours ago and has gone.
 *
 * Here somebody IS waiting, and it is an assistant that will call again
 * immediately and for nothing. So there is no cron, no queue and no worker:
 * the response says `resume`, and the next round is the next tool call. What is
 * borrowed from MainWP is the part that is genuinely hard — the ledger, the
 * lease, the bounded retry — and not the scheduling, which we get for free.
 *
 * The cost of that choice is honest and worth stating: if the conversation ends
 * mid-job, nothing finishes it by itself. The job stays readable under
 * `Devxpert → Fleet`, and finishing it is a decision somebody makes rather than
 * something that happens unattended to other people's websites.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use Devxpert_Pro\Includes\Database\FleetJobSites\Row as Site_Row;

defined( 'ABSPATH' ) || exit;

final class Job_Runner {

	/**
	 * How many sites one claim takes.
	 *
	 * Not the round's size — the round is bounded by the budget, and claims
	 * repeatedly until that runs out. This is only how coarsely it asks.
	 *
	 * Claiming the whole remainder in one go would be wrong: the claim
	 * increments `attempt_count`, so a hundred-site job would burn every
	 * site's attempts on round one while calling five of them. Claiming one at
	 * a time would be exact but asks the database twice per site. Five is the
	 * compromise, and {@see Job::release()} refunds the attempt for any site
	 * the budget never reached, so the coarseness costs nothing but queries.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	public const BATCH = 5;

	/**
	 * Work at one job for as long as the budget allows.
	 *
	 * @since 0.11.0
	 *
	 * @param Job                  $job  The job to advance.
	 * @param array<string, mixed> $opts `budget`, `clock` and `caller`, all
	 *                                   passed through to {@see Fan_Out::run()}.
	 * @return array<string, mixed>
	 */
	public static function advance( Job $job, array $opts = array() ): array {
		$budget  = isset( $opts['budget'] ) ? max( 1, (int) $opts['budget'] ) : Fan_Out::BUDGET;
		$clock   = isset( $opts['clock'] ) && is_callable( $opts['clock'] ) ? $opts['clock'] : 'time';
		$started = (int) call_user_func( $clock );

		$results  = array();
		$warnings = array();
		$called   = 0;

		// Row ids already attempted this round, so the loop cannot come back
		// round and spend a site's whole retry budget in one go. See the note
		// on the exclusion in `FleetJobSites\Query::claim()`.
		$attempted = array();

		while ( true ) {
			// Checked BEFORE claiming, which is what actually enforces the
			// budget across several claims. `Fan_Out` guarantees one call per
			// invocation even past its budget — correct on its own, so that a
			// round always makes progress, but it would mean a free extra site
			// per batch if this loop kept claiming.
			$elapsed = (int) call_user_func( $clock ) - $started;

			if ( $elapsed >= $budget && $called > 0 ) {
				break;
			}

			$claimed = $job->claim( self::BATCH, $attempted );

			if ( array() === $claimed ) {
				break;
			}

			foreach ( $claimed as $row ) {
				$attempted[] = $row->id;
			}

			$batch = self::pair_with_roster( $job, $claimed );

			if ( array() === $batch['sites'] ) {
				// Every site in this claim has gone from the roster. They are
				// recorded as abandoned, so the next claim cannot return them
				// and this loop cannot spin.
				continue;
			}

			$outcome = Fan_Out::run(
				$batch['sites'],
				$job->tool(),
				$job->arguments(),
				array(
					'budget'        => $budget,
					'started'       => $started,
					'clock'         => $clock,
					'risk'          => $job->risk(),
					'caller'        => $opts['caller'] ?? null,
					'arguments_for' => static function ( array $site ) use ( $job, $batch ): array {
						$row = $batch['rows'][ (string) $site['key'] ] ?? null;

						return $row instanceof Site_Row ? $job->arguments_for( $row ) : $job->arguments();
					},
					'on_result'     => static function ( array $site, array $row ) use ( $job, $batch ): void {
						$claimed_row = $batch['rows'][ (string) $site['key'] ] ?? null;

						if ( $claimed_row instanceof Site_Row ) {
							self::persist( $job, $claimed_row, $row );
						}
					},
					'on_skip'       => static function ( array $site ) use ( $job, $batch ): void {
						$claimed_row = $batch['rows'][ (string) $site['key'] ] ?? null;

						if ( $claimed_row instanceof Site_Row ) {
							$job->release( $claimed_row );
						}
					},
				)
			);

			$results = array_merge( $results, $outcome['results'] );
			$called += count( $outcome['results'] );

			foreach ( array( 'warning', 'note' ) as $key ) {
				if ( isset( $outcome[ $key ] ) ) {
					$warnings[] = (string) $outcome[ $key ];
				}
			}
		}

		$job->settle();

		return self::report( $job, $results, $warnings );
	}

	/**
	 * Match claimed rows to the roster entries they name.
	 *
	 * A site detached while a job was part-way through is the case worth
	 * handling rather than crashing on: the job is still a true record of what
	 * was asked, and the site simply cannot be part of the rest of it.
	 *
	 * @since 0.11.0
	 *
	 * @param Job                  $job     Job being advanced.
	 * @param array<int, Site_Row> $claimed Rows just leased.
	 * @return array{sites: array<int, array<string, mixed>>, rows: array<string, Site_Row>}
	 */
	private static function pair_with_roster( Job $job, array $claimed ): array {
		$sites = array();
		$rows  = array();

		foreach ( $claimed as $row ) {
			$site = Roster::find( $row->site_key );

			if ( null === $site ) {
				$job->abandon(
					$row,
					__( 'This site was disconnected from the fleet while the job was running, so the rest of it was not applied here.', 'devxpert-mcp' )
				);

				continue;
			}

			$sites[]                = $site;
			$rows[ $row->site_key ] = $row;
		}

		return array(
			'sites' => $sites,
			'rows'  => $rows,
		);
	}

	/**
	 * Translate one fan-out result row into a stored site status.
	 *
	 * The three outcomes are not interchangeable and the whole retry policy
	 * turns on telling them apart:
	 *
	 *   - done: it worked. Terminal — or, in a chunked job, terminal for this
	 *     slice, and {@see Job::record()} puts the site back to pending with
	 *     its place kept.
	 *   - unknown: a write whose reply never came. Terminal, and never retried.
	 *   - failed: it refused, or could not be reached. Retried to the cap.
	 *
	 * @since 0.11.0
	 *
	 * @param Job      $job  Job being advanced.
	 * @param Site_Row $row  The claimed row.
	 * @param array    $result One of `Fan_Out::run()`'s result rows.
	 * @return void
	 */
	private static function persist( Job $job, Site_Row $row, array $result ): void {
		if ( ! empty( $result['indeterminate'] ) ) {
			$job->record( $row, Job::SITE_UNKNOWN, null, (string) ( $result['error'] ?? '' ) );

			return;
		}

		if ( empty( $result['ok'] ) ) {
			$job->record( $row, Job::SITE_FAILED, null, (string) ( $result['error'] ?? '' ) );

			return;
		}

		// A success whose payload the hub could not read still happened, so it
		// is not a failure — but saying nothing would let the job's own record
		// show a clean result where there is an unusable one.
		$note = empty( $result['unreadable'] )
			? ''
			: __( 'The site answered and the answer could not be read — usually a PHP notice or database error printed into the response.', 'devxpert-mcp' );

		$job->record( $row, Job::SITE_DONE, $result['result'] ?? null, $note );
	}

	/**
	 * What this round did, and what the caller should do next.
	 *
	 * `resume` is the literal argument set for the next call rather than a
	 * sentence describing it. An assistant that has to compose the follow-up
	 * from prose gets it wrong eventually, and getting it wrong here means a
	 * write starting again from the first site.
	 *
	 * @since 0.11.0
	 *
	 * @param Job                              $job      Job just advanced.
	 * @param array<int, array<string, mixed>> $results  This round's rows.
	 * @param array<int, string>               $warnings Carried up from the fan-out.
	 * @return array<string, mixed>
	 */
	private static function report( Job $job, array $results, array $warnings ): array {
		$progress = $job->progress();
		$finished = Job::DONE === $job->status();

		$out = array(
			'job'      => $job->key(),
			'tool'     => $job->tool(),
			'risk'     => $job->risk(),
			'progress' => $progress,
			'results'  => $results,
			'finished' => $finished,
		);

		if ( array() !== $warnings ) {
			$out['warnings'] = array_values( array_unique( $warnings ) );
		}

		if ( ! $finished ) {
			$out['resume'] = array(
				'action'    => 'ask',
				'job'       => $job->key(),
				'confirmed' => true,
			);
			// Describes the STATE rather than guessing the cause. An earlier
			// version said the remaining sites "were not reached before the
			// time ran out", which was false for the case that actually turned
			// up live: a site that answered instantly with a refusal and is
			// waiting for its next attempt. Naming the wrong reason sends an
			// assistant looking in the wrong place.
			$out['note'] = sprintf(
				/* translators: 1: sites done so far, 2: total sites, 3: sites left, 4: the attempt cap. */
				__( '%1$d of %2$d sites are done, %3$d still to do. Call again with the "resume" arguments exactly as given. A site that is already done is never contacted again, and one that failed gets up to %4$d attempts in total — so carrying on cannot apply anything twice.', 'devxpert-mcp' ),
				$progress['done'],
				$progress['total'],
				$progress['remaining'],
				Job::MAX_ATTEMPTS
			);

			return $out;
		}

		if ( $progress['stalled'] > 0 ) {
			$out['note'] = sprintf(
				/* translators: 1: how many sites, 2: the attempt cap. */
				__( '%1$d sites were tried %2$d times without success, so the job stopped there. Each is listed with its own error — they need looking at rather than asking again.', 'devxpert-mcp' ),
				$progress['stalled'],
				Job::MAX_ATTEMPTS
			);
		}

		return $out;
	}
}
