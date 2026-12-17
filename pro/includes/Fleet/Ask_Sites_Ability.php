<?php
/**
 * `fleet/ask-sites` — run one tool across several managed sites.
 *
 * The shape the feature exists for: ask once, every selected site answers, one
 * table comes back. Three things happen before any request goes out, in this
 * order, because each is cheaper than the one after it:
 *
 *   1. the selection resolves to named sites, so an unknown key is an error
 *      rather than a site quietly left out;
 *   2. a tool that changes anything is described and refused until the person
 *      has agreed to it;
 *   3. only then does the fan-out begin.
 *
 * ## Separate from {@see Call_Site_Ability}
 *
 * They are both "run a tool", but only this one needs job keys, resume and
 * chunking, and only this one can affect thirty sites from one sentence. Put
 * together they would be a single schema whose fields are meaningless half the
 * time, and a single-site call would carry the weight of the fan-out machinery
 * it never uses.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.3
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Ask_Sites_Ability {

	/**
	 * Ability name.
	 *
	 * @since 0.11.3
	 * @var   string
	 */
	public const SLUG = 'fleet/ask-sites';

	/**
	 * Register the ability. Loader-wired from Main.php.
	 *
	 * @since  0.11.3
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			self::SLUG,
			array(
				'label'               => __( 'Run a tool across several managed sites', 'devxpert-pro' ),
				'description'         => __( 'Run the same tool on several managed sites at once and return one answer. Name the sites with a list of site keys from "fleet/list-sites", or "all". Anything that changes a site is refused on the first call and answered with the list of sites it would affect — show that to the person, then repeat with confirmed=true. Sites do not all offer the same tools, so check with "fleet/site-tools" before assuming. For a single site, "fleet/call-site" is simpler.', 'devxpert-pro' ),
				'category'            => Ability_Support::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'tool'            => array(
							'type'        => 'string',
							'description' => 'Tool name as the managed sites advertise it, e.g. "toolset-database".',
						),
						'sites'           => array(
							'description' => 'A list of site keys from "fleet/list-sites", or "all". Defaults to all connected sites.',
							'oneOf'       => array(
								array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								array( 'type' => 'string' ),
							),
						),
						'arguments'       => array(
							'type'        => 'object',
							'description' => 'Passed to the tool unchanged. This hub does not inspect it. Get the shape from "fleet/tool-info".',
						),
						'confirmed'       => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required for anything that changes a site. Call without it first: the reply names every site that would be affected, and you repeat the call with confirmed=true only after the person has agreed.',
						),
						'idempotency_key' => array(
							'type'        => 'string',
							'maxLength'   => 64,
							'description' => 'Optional, and worth setting on anything that changes a site. Pick a string for this request and reuse it if the call has to be retried: a retry carrying the same key carries on the SAME job instead of starting a second one over the same sites. A call that times out on your side may well have started — without a key, retrying it runs the change twice.',
						),
						'job'             => array(
							'type'        => 'string',
							'description' => 'Carry on an unfinished run. A reply that is not finished hands back a "resume" object — send it back exactly as given. Everything else is ignored when this is set, and no site already done is touched again.',
						),
						'chunk'           => array(
							'type'        => 'object',
							'description' => 'Optional, for work too large for one call to a single site: name one list argument to apply in slices, e.g. {"argument": "plugins", "size": 3}. Each site then advances through its own list a slice per round. Only set this for an argument where applying a subset is meaningful — splitting a list that REPLACES something (a user\'s roles, say) would leave each site holding only the last slice.',
							'properties'  => array(
								'argument' => array(
									'type'        => 'string',
									'description' => 'Where the list is. A dotted path when it is nested — for a toolset call that is usually "parameters.<name>", e.g. "parameters.plugins".',
								),
								'size'     => array(
									'type'        => 'integer',
									'minimum'     => 1,
									'description' => 'How many of that list to apply per round, per site.',
								),
							),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( Ability_Support::class, 'can_dispatch' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'meta'                => Ability_Support::meta(
					// Cautious for the same reason as its single-site sibling:
					// what this does is decided by the tool it forwards.
					array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					)
				),
			)
		);
	}

	/**
	 * Run one tool across several sites.
	 *
	 * @since  0.11.3
	 * @param  mixed $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute( $input ) {
		$refused = Ability_Support::gate();

		if ( null !== $refused ) {
			return $refused;
		}

		return self::run( is_array( $input ) ? $input : array() );
	}

	/**
	 * Run one tool across several sites.
	 *
	 * Split from {@see self::execute()} so the behaviour can be tested without
	 * routing around the enablement gate, which a bare test site cannot pass.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function run( array $input ) {

		// A job key means "carry on", and everything else in the input is
		// ignored: the tool, the sites, the arguments and the consent were all
		// settled when the job was opened. Reading them from the input again
		// would let a resume quietly change what was agreed to.
		if ( ! empty( $input['job'] ) ) {
			$job = Job::find( (string) $input['job'] );

			if ( is_wp_error( $job ) ) {
				return $job;
			}

			return Job_Runner::advance( $job );
		}

		$tool = isset( $input['tool'] ) ? trim( (string) $input['tool'] ) : '';

		if ( '' === $tool ) {
			return new WP_Error(
				'devxpert_pro_fleet_no_tool',
				__( 'Name the tool to run. Call "fleet/site-tools" for the names a site offers — this hub does not know what any site can do.', 'devxpert-pro' ),
				array( 'status' => 400 )
			);
		}

		$sites = Site_Selection::resolve( $input['sites'] ?? null );

		if ( is_wp_error( $sites ) ) {
			return $sites;
		}

		$arguments = isset( $input['arguments'] ) && is_array( $input['arguments'] ) ? $input['arguments'] : array();
		$risk      = Risk::of( $tool, $arguments );

		if ( Risk::READ !== $risk && empty( $input['confirmed'] ) ) {
			return Ability_Support::confirmation_required( $tool, $risk, $sites, $arguments );
		}

		// Every fan-out is a job, including a read that will finish in one
		// round. One path rather than two is worth the rows: a hundred-site
		// read outruns the budget exactly as a write does, and a feature whose
		// resume only exists on the risky half is a feature nobody trusts.
		$job = Job::open(
			$sites,
			$tool,
			$arguments,
			array(
				'risk'            => $risk,
				'chunk'           => $input['chunk'] ?? null,
				'idempotency_key' => isset( $input['idempotency_key'] ) ? (string) $input['idempotency_key'] : '',
			)
		);

		if ( is_wp_error( $job ) ) {
			return $job;
		}

		return Job_Runner::advance( $job );
	}
}
