<?php
/**
 * Asking the same question of many sites, and answering even when some do not.
 *
 * ## Partial results are the feature, not the error path
 *
 * One site after another stops being usable at about five sites, and the
 * reason is not speed — it is that a single slow or dead site decides the
 * outcome for every site behind it. Thirty sites at a second each is inside
 * PHP's limit; one site hanging for its full timeout is not.
 *
 * So there is a budget, and when it runs out the sites already answered are
 * RETURNED rather than discarded. "27 answered, 3 not reached" is something an
 * assistant can act on and an operator can read. A timeout is neither — it
 * throws away the work that succeeded and says nothing about which sites are
 * in what state.
 *
 * ## Sequential, deliberately, for now
 *
 * `WpOrg\Requests\Requests::request_multiple()` would run these in parallel and
 * is bundled with WordPress. It also bypasses the entire `WP_Http` filter
 * stack — `pre_http_request`, `https_ssl_verify`, every proxy and
 * header filter a host or security plugin installs. Buying concurrency at the
 * price of silently ignoring a site's own HTTP configuration is a trade worth
 * making explicitly, with the signing logic extracted so both paths share it,
 * and not as a side effect of wanting this faster.
 *
 * Sequential with session reuse costs one request per site — measured at about
 * 110 ms of child-side work — so a thirty-site read lands in a few seconds.
 * The budget is what keeps that true when one site misbehaves.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

defined( 'ABSPATH' ) || exit;

final class Fan_Out {

	/**
	 * Seconds to spend before returning what has been gathered.
	 *
	 * Checked BEFORE each site rather than enforced mid-request, so a site
	 * already being called always gets its full `Child_Client` timeout. The
	 * worst case is therefore the budget plus one timeout, which is honest and
	 * bounded; interrupting a call in flight would leave the far side having
	 * done work this side then discarded.
	 *
	 * @since 0.11.0
	 * @var   int
	 */
	public const BUDGET = 45;

	/**
	 * Run one tool across several sites.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int, array<string, mixed>> $sites     Roster rows, already resolved.
	 * @param string                           $tool      Tool name, relayed verbatim.
	 * @param array<string, mixed>             $arguments Arguments, sent to every site.
	 * @param array<string, mixed>             $opts      `budget` (int seconds),
	 *                                                    `clock` (callable returning a
	 *                                                    monotonic-ish timestamp) and
	 *                                                    `caller` (callable replacing
	 *                                                    Child_Client, for tests),
	 *                                                    `risk` (a {@see Risk} constant —
	 *                                                    a write that times out is not a
	 *                                                    failure, see `lost_write()`),
	 *                                                    `started` (a clock reading to
	 *                                                    measure the budget from, so
	 *                                                    several calls can share one
	 *                                                    budget), `arguments_for`
	 *                                                    (callable( site ): array, for a
	 *                                                    job whose sites are each at a
	 *                                                    different point in a chunked
	 *                                                    list), `on_result`
	 *                                                    (callable( site, row ): void,
	 *                                                    fired as each site resolves) and
	 *                                                    `on_skip` (callable( site ): void,
	 *                                                    fired for each site the budget
	 *                                                    did not reach).
	 * @return array<string, mixed>
	 */
	public static function run( array $sites, string $tool, array $arguments, array $opts = array() ): array {
		$budget = isset( $opts['budget'] ) ? max( 1, (int) $opts['budget'] ) : self::BUDGET;
		$clock  = isset( $opts['clock'] ) && is_callable( $opts['clock'] ) ? $opts['clock'] : 'time';
		$caller = isset( $opts['caller'] ) && is_callable( $opts['caller'] )
			? $opts['caller']
			: static function ( array $site, string $tool, array $arguments ) {
				return Child_Client::call( $site, $tool, $arguments );
			};

		$risk = isset( $opts['risk'] ) ? (string) $opts['risk'] : Risk::READ;

		// Per-site arguments, for a chunked job where each site is at its own
		// point in the list. Defaults to the one argument set for everybody,
		// which is the ordinary case.
		$args_for = isset( $opts['arguments_for'] ) && is_callable( $opts['arguments_for'] )
			? $opts['arguments_for']
			: static function ( array $site ) use ( $arguments ): array {
				unset( $site );

				return $arguments;
			};

		// Fired as each site resolves rather than at the end, so a caller
		// persisting outcomes has them written down before the next site is
		// contacted. A round killed half way through then leaves the sites that
		// answered recorded as answered.
		$on_result = isset( $opts['on_result'] ) && is_callable( $opts['on_result'] ) ? $opts['on_result'] : null;
		$on_skip   = isset( $opts['on_skip'] ) && is_callable( $opts['on_skip'] ) ? $opts['on_skip'] : null;

		$sites = self::healthy_first( $sites );

		// Taken from the caller when given, so a job that claims its sites in
		// batches and calls this once per batch still spends ONE budget across
		// the round rather than a fresh one per batch.
		$started = isset( $opts['started'] ) ? (int) $opts['started'] : (int) call_user_func( $clock );

		$results       = array();
		$succeeded     = 0;
		$failed        = 0;
		$skipped       = array();
		$unreadable    = array();
		$indeterminate = array();

		foreach ( $sites as $site ) {
			$elapsed = (int) call_user_func( $clock ) - $started;

			// Not reached, and recorded as exactly that. A site that was never
			// contacted is a different fact from one that refused, and
			// flattening the two is how "done" comes to mean nothing.
			if ( $elapsed >= $budget && array() !== $results ) {
				$skipped[] = (string) $site['key'];

				if ( null !== $on_skip ) {
					call_user_func( $on_skip, $site );
				}

				continue;
			}

			$answer = call_user_func( $caller, $site, $tool, call_user_func( $args_for, $site ) );

			if ( is_wp_error( $answer ) ) {
				++$failed;

				$row = array(
					'site'   => (string) $site['key'],
					'label'  => (string) $site['label'],
					'ok'     => false,
					'reason' => $answer->get_error_code(),
					'error'  => $answer->get_error_message(),
				);

				// A WRITE that timed out did not necessarily fail.
				if ( self::lost_write( $risk, $answer ) ) {
					$row['reason']        = 'outcome_unknown';
					$row['indeterminate'] = true;
					$row['error']         = sprintf(
						/* translators: %s: the transport error. */
						__( 'The reply never arrived (%s), so whether this site applied the change is unknown. Check it before trying again — repeating a change that already happened can do harm.', 'devxpert-mcp' ),
						$answer->get_error_message()
					);
					$indeterminate[]      = (string) $site['key'];
				}

				$results[] = $row;

				if ( null !== $on_result ) {
					call_user_func( $on_result, $site, $row );
				}

				continue;
			}

			// A reply arrived, which is not the same as the thing having worked.
			// The transport succeeded; the child may still have refused.
			$refusal = self::refusal( $answer );

			if ( null !== $refusal ) {
				++$failed;

				$row = array(
					'site'   => (string) $site['key'],
					'label'  => (string) $site['label'],
					'ok'     => false,
					'reason' => 'refused_by_site',
					'error'  => $refusal,
				);

				$results[] = $row;

				if ( null !== $on_result ) {
					call_user_func( $on_result, $site, $row );
				}

				continue;
			}

			++$succeeded;

			$payload = self::unwrap( $answer );

			$row = array(
				'site'   => (string) $site['key'],
				'label'  => (string) $site['label'],
				'ok'     => true,
				'result' => $payload['value'],
			);

			// The call worked and the answer came back unreadable. Observed on
			// a live site that printed a database error into its own response:
			// the JSON-RPC envelope was valid, the payload inside it was not,
			// and the row counted as a clean success with an HTML blob where
			// the data should have been. The action DID happen — so this is
			// not a failure — but saying nothing would let `succeeded=3` stand
			// for an answer nobody can use.
			if ( ! $payload['parsed'] ) {
				$row['unreadable'] = true;
				$unreadable[]      = (string) $site['key'];
			}

			$results[] = $row;

			if ( null !== $on_result ) {
				call_user_func( $on_result, $site, $row );
			}
		}

		$out = array(
			'tool'      => $tool,
			'asked'     => count( $sites ),
			'succeeded' => $succeeded,
			'failed'    => $failed,
			'results'   => $results,
		);

		if ( array() !== $indeterminate ) {
			$out['indeterminate'] = $indeterminate;
			$out['warning']       = sprintf(
				/* translators: %d: how many sites. */
				__( 'On %d sites the reply never arrived, so it is NOT known whether the change was applied. Observed for real: a ten-plugin update outran the timeout, was reported as failed, and had in fact completed. Re-read those sites rather than repeating the call.', 'devxpert-mcp' ),
				count( $indeterminate )
			);
		}

		if ( array() !== $unreadable ) {
			$out['unreadable'] = $unreadable;
			$out['warning']    = sprintf(
				/* translators: %d: how many sites. */
				__( '%d sites answered with something this hub could not read — usually a PHP notice or database error printed into the response. The action may well have succeeded; the answer is not trustworthy. Check those sites\' error logs.', 'devxpert-mcp' ),
				count( $unreadable )
			);
		}

		if ( array() !== $skipped ) {
			$out['not_reached'] = $skipped;
			$out['note']        = sprintf(
				/* translators: 1: how many sites, 2: the budget in seconds. */
				__( '%1$d sites were not contacted: the %2$d-second budget for one call ran out. Ask again naming just those sites.', 'devxpert-mcp' ),
				count( $skipped ),
				$budget
			);
		}

		return $out;
	}

	/**
	 * Put sites that answered last time ahead of sites that did not.
	 *
	 * ## Why this matters more than it looks
	 *
	 * Measured: one site that accepts the connection and then says nothing
	 * held the request for ten seconds, the budget tripped, and the other FOUR
	 * sites were never contacted. `succeeded=0`. The budget had done its job —
	 * the request did not die — and the operator still got nothing useful,
	 * because a single bad site had spent everybody else's turn.
	 *
	 * The roster already knows which sites failed last time. Asking those last
	 * means a known-bad site can no longer starve the healthy ones: the worst
	 * it can do is consume the tail of the budget, by which point the sites
	 * that work have already answered.
	 *
	 * This is a mitigation, not a fix. Only concurrency stops a slow site
	 * costing anyone else anything at all, and a site that fails for the FIRST
	 * time in a given call still gets its full timeout ahead of the rest. What
	 * this removes is the repeat offender — which, on a fleet with one dead
	 * site, is the case that actually happens.
	 *
	 * Stable within each group, so the roster's own ordering still decides and
	 * two calls in a row ask in the same sequence.
	 *
	 * Public because {@see Job::open()} applies the same ordering ONCE, when it
	 * writes a job's per-site rows, which is what makes the claim's
	 * `ORDER BY id` already the right order on every later round.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int, array<string, mixed>> $sites Resolved rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function healthy_first( array $sites ): array {
		$healthy = array();
		$suspect = array();

		foreach ( $sites as $site ) {
			$status = isset( $site['last_status'] ) ? (string) $site['last_status'] : '';

			// A site never called is treated as healthy. It has not earned
			// suspicion, and demoting the unknown would put every freshly
			// paired site behind every established one.
			if ( '' === $status || 'ok' === $status ) {
				$healthy[] = $site;
			} else {
				$suspect[] = $site;
			}
		}

		return array_merge( $healthy, $suspect );
	}

	/**
	 * Whether a failed call is a write whose outcome nobody can know.
	 *
	 * ## The distinction, which cost nothing to learn and would have cost a lot
	 *
	 * Updating ten plugins on one site outran `Child_Client`'s timeout. The
	 * hub reported `FAILED — cURL error 28: Operation timed out`. All ten
	 * updates had in fact been applied: checked afterwards, every version was
	 * at its target.
	 *
	 * So for a write, a timeout does not mean "it did not happen" — it means
	 * "I stopped listening". Reporting that as a failure invites a retry, and
	 * retrying a change that already happened is how an operator does damage
	 * while following instructions.
	 *
	 * Only a TIMEOUT counts. A DNS or connection failure means nothing was
	 * ever delivered, and calling that indeterminate would make every genuinely
	 * dead site look ambiguous. Matched on cURL's own wording because
	 * `WP_Http` surfaces no machine-readable code for it.
	 *
	 * Reads are exempt: nothing changed, so there is nothing to be uncertain
	 * about, and asking again is free.
	 *
	 * @since 0.11.0
	 *
	 * @param string    $risk  A {@see Risk} constant.
	 * @param \WP_Error $error The transport failure.
	 * @return bool
	 */
	private static function lost_write( string $risk, $error ): bool {
		if ( Risk::READ === $risk ) {
			return false;
		}

		$message = strtolower( $error->get_error_message() );

		return false !== strpos( $message, 'timed out' )
			|| false !== strpos( $message, 'timeout' )
			|| false !== strpos( $message, 'operation too slow' );
	}

	/**
	 * Why the child refused, or null when it did not.
	 *
	 * ## The distinction this exists for
	 *
	 * `Child_Client` returns a `WP_Error` when it could not get an answer. It
	 * returns an ARRAY when it did — including when that answer is "no". Those
	 * are not the same thing, and counting them alike produced the worst
	 * possible report: a write across every site answering `succeeded=2` while
	 * both sites had rejected it outright. On thirty sites that reads as
	 * "installed everywhere" when nothing was installed anywhere.
	 *
	 * Found by running a real write with the arguments in the wrong place. The
	 * arguments were my mistake; being told it had worked was not.
	 *
	 * Three signals, because the child has three ways of saying no:
	 *   - `isError` on the MCP result — a malformed or rejected call;
	 *   - `structuredContent.success === false` — the ability ran and failed;
	 *   - a JSON-RPC `error` member — the request never reached an ability.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $answer A `Child_Client::call()` return value.
	 * @return string|null The child's own wording, or null when it succeeded.
	 */
	private static function refusal( array $answer ): ?string {
		$result = isset( $answer['result'] ) && is_array( $answer['result'] ) ? $answer['result'] : array();

		if ( isset( $result['error'] ) ) {
			$message = is_array( $result['error'] ) && isset( $result['error']['message'] )
				? (string) $result['error']['message']
				: 'The site returned an error.';

			return mb_substr( $message, 0, 300 );
		}

		$inner = isset( $result['result'] ) && is_array( $result['result'] ) ? $result['result'] : array();

		$structured = isset( $inner['structuredContent'] ) && is_array( $inner['structuredContent'] )
			? $inner['structuredContent']
			: array();

		// TWO levels of success, and the outer one is not the answer.
		//
		// A toolset call reports `success: true` when it DISPATCHED, and nests
		// the ability's own verdict under `data`. So a refusal looks like
		// `{"success":true,"data":{"success":false,"blocked_reason":"plugin_active"}}`
		// — outwardly fine. Checking only the outer flag reported three
		// refusals as `succeeded=3`, which on a thirty-site write would read
		// as "done everywhere" when nothing was done anywhere.
		$nested = isset( $structured['data'] ) && is_array( $structured['data'] )
			? $structured['data']
			: array();

		$rejected = ! empty( $inner['isError'] )
			|| ( isset( $structured['success'] ) && false === $structured['success'] )
			|| ( isset( $nested['success'] ) && false === $nested['success'] );

		if ( ! $rejected ) {
			return null;
		}

		// The child's own words, preferred over anything invented here: it
		// knows whether the ability was unknown, the input was wrong, or the
		// operation failed, and each needs a different response. The nested
		// message comes first, because the nested verdict is the real one.
		foreach (
			array(
				$nested['message'] ?? null,
				$nested['error_message'] ?? null,
				$structured['error_message'] ?? null,
				$inner['content'][0]['text'] ?? null,
			) as $candidate
		) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return mb_substr( trim( $candidate ), 0, 300 );
			}
		}

		return __( 'The site refused the call but did not say why.', 'devxpert-mcp' );
	}

	/**
	 * Pull the useful payload out of one child's JSON-RPC envelope.
	 *
	 * An assistant reading thirty of these does not need thirty copies of
	 * `jsonrpc: "2.0"` and a request id. The structured content is what it
	 * asked for; the envelope is transport.
	 *
	 * Anything unrecognised is passed through untouched rather than dropped —
	 * a child is free to answer in a shape this hub has never seen, and the
	 * hub deliberately does not understand what it forwards.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string, mixed> $answer A `Child_Client::call()` return value.
	 * @return array{value: mixed, parsed: bool} `parsed` is false when the hub
	 *         had to hand back something it did not understand.
	 */
	private static function unwrap( array $answer ): array {
		$result = isset( $answer['result'] ) && is_array( $answer['result'] ) ? $answer['result'] : array();
		$inner  = isset( $result['result'] ) && is_array( $result['result'] ) ? $result['result'] : array();

		if ( isset( $inner['structuredContent'] ) ) {
			return array(
				'value'  => $inner['structuredContent'],
				'parsed' => true,
			);
		}

		// The text block is JSON more often than not; decode it when it is, so
		// the assistant gets data rather than a string containing data.
		if ( isset( $inner['content'][0]['text'] ) && is_string( $inner['content'][0]['text'] ) ) {
			$text    = $inner['content'][0]['text'];
			$decoded = json_decode( $text, true );

			if ( null !== $decoded ) {
				return array(
					'value'  => $decoded,
					'parsed' => true,
				);
			}

			// Plain prose is a legitimate answer from some abilities, so text
			// that merely is not JSON is still readable. Text carrying MARKUP
			// is not: no ability returns HTML, so its presence means something
			// printed into the response that should not have.
			$looks_like_output = (bool) preg_match( '/<\s*(\?php|div|p|br|b|strong|html|script)\b/i', $text );

			return array(
				'value'  => $text,
				'parsed' => ! $looks_like_output,
			);
		}

		if ( isset( $result['error'] ) ) {
			return array(
				'value'  => array( 'error' => $result['error'] ),
				'parsed' => true,
			);
		}

		// Neither structured content nor a text block: the envelope arrived
		// but held nothing this hub recognises as an answer.
		return array(
			'value'  => array() !== $inner ? $inner : $result,
			'parsed' => array() !== $inner,
		);
	}
}
