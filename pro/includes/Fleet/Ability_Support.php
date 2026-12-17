<?php
/**
 * What every Fleet ability shares.
 *
 * Fleet used to be one ability with an `action` enum. It is now seven, which
 * would mean seven copies of the same permission check, the same enablement
 * check, the same site lookup and the same pair of declaration filters. This
 * holds the one copy.
 *
 * ## Why several abilities and not one
 *
 * The original argued for a single tool, and the argument was about one tool
 * PER MANAGED SITE: a client's tool list is fixed when it connects, so a tool
 * per site would mean reconnecting every assistant each time an agency took on
 * a client, and a fleet of thirty would bury the hub's own tools.
 *
 * That reasoning is untouched here. Seven is a fixed number whatever the fleet
 * does, and the shape now matches the one an assistant already meets on every
 * managed site — discover, read the schema, execute — rather than asking it to
 * learn a bespoke `action` convention that existed only here.
 *
 * ## Not a base class
 *
 * The abilities are registered by name on core's Abilities API and share no
 * state, so inheritance would buy nothing and would make each one harder to
 * read on its own. These are functions they call.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.3
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Ability_Support {

	/**
	 * Ability category every Fleet ability declares.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const CATEGORY = 'devxpert-fleet';

	/**
	 * Tab the Fleet abilities group under on Devxpert → Abilities.
	 *
	 * A tab is how an operator finds these on a screen listing four hundred
	 * abilities.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const TAB_GROUP = 'fleet';

	/**
	 * The host's slug for its own MCP server type.
	 *
	 * A cross-plugin contract: devxpert-mcp owns this string and this
	 * plugin repeats it. Named rather than inlined so the next person renaming
	 * it has somewhere to look — a mismatch here is silent, and shows up only
	 * as Fleet missing from "Reset to Type Defaults".
	 *
	 * @since 0.12.0
	 * @var   string
	 */
	public const HOST_SERVER_TYPE = 'devxpert';

	/**
	 * Filter governing who may use the fleet.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const CAP_FILTER = 'devxpert_pro_fleet_can_dispatch';

	/**
	 * Every Fleet ability, in the order an assistant meets them.
	 *
	 * Declared in one place because both declaration filters below need the
	 * same list, and because a slug missing from it is an ability that
	 * registers and can then never be called — a failure that does not look
	 * like a missing list entry from the outside.
	 *
	 * @since 0.11.3
	 * @var   array<int, string>
	 */
	public const SLUGS = array(
		List_Sites_Ability::SLUG,
		Site_Tools_Ability::SLUG,
		Tool_Info_Ability::SLUG,
		Call_Site_Ability::SLUG,
		Ask_Sites_Ability::SLUG,
		Add_Site_Ability::SLUG,
		Remove_Site_Ability::SLUG,
	);

	/**
	 * Register the category the abilities file under.
	 *
	 * @since  0.11.0
	 * @return void
	 */
	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Fleet', 'devxpert-pro' ),
				'description' => __( 'Run abilities on other WordPress sites this one manages.', 'devxpert-pro' ),
			)
		);
	}

	/**
	 * Whether the current user may use the fleet.
	 *
	 * @since  0.11.0
	 * @return bool
	 */
	public static function can_dispatch(): bool {
		/**
		 * Filter whether the current user may dispatch to the fleet.
		 *
		 * @since 0.11.0
		 *
		 * @param bool $allowed Whether dispatch is permitted.
		 */
		return (bool) apply_filters( self::CAP_FILTER, current_user_can( 'manage_options' ) );
	}

	/**
	 * The two checks every Fleet ability makes before doing anything.
	 *
	 * They answer DIFFERENTLY and in this order on purpose. A caller without
	 * permission and a site with the feature switched off need different
	 * fixes, so they must not collapse into one message — and neither may do
	 * any work first, including reading the roster, since which error came
	 * back would then describe what the call would have done.
	 *
	 * Called from `execute()` as well as being the permission callback,
	 * because a gate that exists in only one of the two is a gate with a
	 * bypass waiting to be found.
	 *
	 * @since  0.11.3
	 * @return WP_Error|null Null when the call may proceed.
	 */
	public static function gate(): ?WP_Error {
		if ( ! self::can_dispatch() ) {
			return new WP_Error(
				'devxpert_pro_fleet_forbidden',
				__( 'You do not have permission to use the fleet.', 'devxpert-pro' ),
				array( 'status' => 403 )
			);
		}

		if ( ! Fleet::is_enabled() ) {
			return new WP_Error(
				'devxpert_pro_fleet_disabled',
				__( 'Fleet is switched off on this site.', 'devxpert-pro' ),
				array( 'status' => 403 )
			);
		}

		return null;
	}

	/**
	 * Look up one managed site by key.
	 *
	 * @since  0.11.3
	 * @param  mixed $raw Site key as given.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function resolve_site( $raw ) {
		$key = is_scalar( $raw ) ? sanitize_key( (string) $raw ) : '';

		if ( '' === $key ) {
			return new WP_Error(
				'devxpert_pro_fleet_incomplete',
				__( 'Name the site. Call "fleet/list-sites" to see the keys.', 'devxpert-pro' ),
				array( 'status' => 400 )
			);
		}

		$site = Roster::find( $key );

		if ( null === $site ) {
			return new WP_Error(
				'devxpert_pro_fleet_unknown_site',
				sprintf(
					/* translators: %s: the site key that was asked for. */
					__( 'No managed site called "%s". Call "fleet/list-sites" to see the keys.', 'devxpert-pro' ),
					$key
				),
				array( 'status' => 404 )
			);
		}

		return $site;
	}

	/**
	 * Ask a managed site for its tool list.
	 *
	 * Shared by {@see Site_Tools_Ability} and {@see Tool_Info_Ability}: the
	 * child publishes names, descriptions, annotations and full input schemas
	 * in one `tools/list` answer, and the two abilities differ only in how
	 * much of it they keep.
	 *
	 * @since  0.11.3
	 * @param  array<string, mixed> $site Roster row.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function fetch_tools( array $site ) {
		$answer = Child_Client::tools( $site );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$listed = $answer['result']['result']['tools'] ?? null;

		if ( ! is_array( $listed ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_unreadable_tools',
				sprintf(
					/* translators: %s: site label. */
					__( '%s answered, but not with a tool list this hub could read. It may be running an older adapter — call a tool on it directly if you know the name.', 'devxpert-pro' ),
					(string) $site['label']
				),
				array( 'status' => 502 )
			);
		}

		return $listed;
	}

	/**
	 * What the child says about a tool's risk, in this plugin's vocabulary.
	 *
	 * ## Absent is not false
	 *
	 * A child publishes MCP's hints — `readOnlyHint`, `destructiveHint`,
	 * `idempotentHint` — and some tools publish none at all: the server guide
	 * on a real child answers `annotations: null` while its siblings answer
	 * all three. Defaulting a missing hint to `false` would put a claim in the
	 * child's mouth, and the direction of that lie is the dangerous one: the
	 * server guide only reads, and reporting `readonly: false` would warn an
	 * assistant off the one tool it should always call first.
	 *
	 * So only the hints actually published are returned, and a tool that said
	 * nothing carries no `flags` key — which an assistant can read as "this
	 * site did not say", because that is what happened.
	 *
	 * Translated to `readonly`/`destructive`/`idempotent` because that is the
	 * vocabulary {@see Risk} and the ability annotations already use here. The
	 * hub speaks one language about risk, whatever the wire called it.
	 *
	 * @since  0.11.2
	 * @param  array<string, mixed> $tool One entry from the child's `tools/list`.
	 * @return array<string, bool>
	 */
	public static function annotation_flags( array $tool ): array {
		$annotations = isset( $tool['annotations'] ) && is_array( $tool['annotations'] )
			? $tool['annotations']
			: array();

		$flags = array();

		foreach (
			array(
				'readOnlyHint'    => 'readonly',
				'destructiveHint' => 'destructive',
				'idempotentHint'  => 'idempotent',
			) as $hint => $ours
		) {
			if ( array_key_exists( $hint, $annotations ) && is_bool( $annotations[ $hint ] ) ) {
				$flags[ $ours ] = $annotations[ $hint ];
			}
		}

		return $flags;
	}

	/**
	 * Describe what would happen, and decline to do it yet.
	 *
	 * Returned as a successful result rather than a `WP_Error` on purpose: it
	 * is not a failure, it is the hub asking. An error would invite the
	 * assistant to retry around it, and some will.
	 *
	 * Every affected site is NAMED. A count is the one thing a person cannot
	 * check — "install this on 5 sites" reads fine whether or not they are the
	 * five that were meant.
	 *
	 * @since  0.11.0
	 * @param  string                           $tool      Tool name.
	 * @param  string                           $risk      A {@see Risk} constant.
	 * @param  array<int, array<string, mixed>> $sites     Resolved rows.
	 * @param  array<string, mixed>             $arguments Arguments as given.
	 * @return array<string, mixed>
	 */
	public static function confirmation_required( string $tool, string $risk, array $sites, array $arguments ): array {
		// What the PERSON is approving, which is rarely the tool name:
		// "toolset/updates" tells them nothing, "plugins/install-plugin" tells
		// them what is about to happen.
		$subject = Risk::subject( $tool, $arguments );
		$targets = array();

		foreach ( $sites as $site ) {
			$targets[] = array(
				'site'  => (string) $site['key'],
				'label' => (string) $site['label'],
				'url'   => (string) $site['url'],
			);
		}

		$names = wp_list_pluck( $targets, 'label' );

		return array(
			'status'          => 'confirmation_required',
			'tool'            => $tool,
			'will_run'        => $subject,
			'risk'            => $risk,
			'arguments'       => $arguments,
			'sites'           => $targets,
			// Stated plainly because it is the honest description of what is
			// about to happen, and because an operator deserves to know a
			// question costs thirty requests to somebody else's servers.
			'estimated_calls' => count( $targets ),
			'message'         => Risk::DESTRUCTIVE === $risk
				? sprintf(
					/* translators: 1: tool name, 2: list of site names. */
					__( '"%1$s" removes or replaces things, and would run on: %2$s. Show this list to the person and repeat the call with confirmed=true only if they agree.', 'devxpert-pro' ),
					$subject,
					implode( ', ', $names )
				)
				: sprintf(
					/* translators: 1: tool name, 2: list of site names. */
					__( '"%1$s" changes these sites: %2$s. Show this list to the person and repeat the call with confirmed=true only if they agree.', 'devxpert-pro' ),
					$subject,
					implode( ', ', $names )
				),
		);
	}

	/**
	 * The `meta` block every Fleet ability registers.
	 *
	 * @since  0.11.3
	 * @param  array<string, bool> $annotations Honest annotations for this one.
	 * @return array<string, mixed>
	 */
	public static function meta( array $annotations ): array {
		return array(
			'annotations' => $annotations,
			'devxpert'    => array( 'tab_group' => self::TAB_GROUP ),
			'mcp'         => array(
				// Tool-level promotion through
				// `devxpert_mcp_tool_abilities` is what exposes these.
				// Setting `public` as well would advertise them a second time
				// through discover-abilities.
				'public' => false,
				'type'   => 'tool',
			),
		);
	}

	/**
	 * Declare every Fleet ability tool-level to the host.
	 *
	 * Without this an ability registers but can never be ticked on, so the
	 * host's curation gate refuses every call.
	 *
	 * @since  0.11.3
	 * @param  mixed $slugs Slugs accumulated by the host and other plugins.
	 * @return array<int, string>
	 */
	public static function filter_tool_abilities( $slugs ): array {
		// ONLY the dispatcher. The seven members are reached through it, the
		// way every other group on this server is reached through its toolset.
		//
		// A client's tool list is fixed when it connects and cannot be
		// refreshed, so every entry is paid for by every assistant for ever.
		// Seven is not unbounded, but it was seven slots spent on one feature
		// beside `toolset-content` and `toolset-users`, which each take one
		// while covering dozens of abilities. Fleet was the only thing here
		// not following the convention it asks managed sites to follow.
		//
		// The members stay registered, individually annotated and individually
		// gated — they are simply not advertised as tools of their own.
		$slugs = is_array( $slugs ) ? $slugs : array();

		if ( ! in_array( Toolset_Fleet_Ability::SLUG, $slugs, true ) ) {
			$slugs[] = Toolset_Fleet_Ability::SLUG;
		}

		return $slugs;
	}

	/**
	 * Keep them in the Fleet tab despite being protected.
	 *
	 * Tool-level promotion marks a slug protected, and protected slugs are
	 * excluded from toolset grouping. This opts the Fleet ones back in, so the
	 * tab lists them instead of dropping them into the catch-all.
	 *
	 * @since  0.11.3
	 * @param  mixed $slugs Slugs accumulated by the sibling and other plugins.
	 * @return array<int, string>
	 */
	public static function filter_groupable_protected_slugs( $slugs ): array {
		// The dispatcher is the only one that needs this: tool-level promotion
		// marks a slug protected, and a protected slug is excluded from
		// grouping unless it opts in. The members were never promoted, so they
		// were never protected, so they land on the Fleet tab unaided.
		$slugs = is_array( $slugs ) ? $slugs : array();

		if ( ! in_array( Toolset_Fleet_Ability::SLUG, $slugs, true ) ) {
			$slugs[] = Toolset_Fleet_Ability::SLUG;
		}

		return $slugs;
	}


	/**
	 * Tell a server's instructions that this hub manages other sites.
	 *
	 * @since  0.11.0
	 * @param  mixed $instructions Instructions accumulated so far.
	 * @param  mixed $type         Server type, unused.
	 * @param  mixed $server       Server row.
	 * @return string
	 */
	public static function filter_server_instructions( $instructions, $type = null, $server = null ): string {
		unset( $type );

		$instructions = is_string( $instructions ) ? $instructions : '';

		if ( ! Fleet::is_enabled() || ! self::server_serves_fleet( $server ) ) {
			return $instructions;
		}

		$count = count( Roster::all() );
		if ( 0 === $count ) {
			return $instructions;
		}

		$extra = sprintf(
			/* translators: %d: number of managed sites. */
			_n(
				'This site also manages %d other WordPress site. Call "fleet/list-sites" to see it, then "fleet/site-tools" for what it can do and "fleet/call-site" to run one of those tools on it.',
				'This site also manages %d other WordPress sites. Call "fleet/list-sites" to list them, then "fleet/site-tools" for what one can do and "fleet/call-site" to run one of those tools on it.',
				$count,
				'devxpert-pro'
			),
			$count
		);

		return '' === $instructions ? $extra : $instructions . "\n\n" . $extra;
	}

	/**
	 * Offer the Fleet tool on the Devxpert server type by default.
	 *
	 * "Reset to Type Defaults" writes the type's declared list over a
	 * server's curated tools, so a tool missing from that list is one an
	 * operator has to re-tick by hand every time they reset — and Fleet, on a
	 * hub, is not an extra. It is the reason the hub exists.
	 *
	 * ## Why it is safe to add unconditionally
	 *
	 * Two things keep this off sites it has no business on. The filter is
	 * added by THIS plugin, so it never runs where Pro is absent; and the
	 * host applies `registered_only()` to the result, so a slug with no
	 * registered ability behind it is dropped. A managed site running only
	 * the free plugin therefore cannot pick this up by resetting.
	 *
	 * On a hub where Fleet is switched off the tool IS still offered, which
	 * is deliberate and matches {@see Toolset_Fleet_Ability}: the ability
	 * registers unconditionally so a curated row keeps meaning the same thing
	 * across a toggle. A tool that vanished from the defaults when the
	 * feature was paused would silently stop coming back on reset.
	 *
	 * ## The type slug is a cross-plugin contract
	 *
	 * `devxpert` is the host's slug for its own server type, named here as a
	 * constant for the same reason the ability names are: this plugin repeats
	 * a string another plugin owns, nothing can verify it from here, and a
	 * silent mismatch shows up as "the reset button does not add Fleet"
	 * rather than as an error.
	 *
	 * @since 0.12.0
	 *
	 * @param  mixed $tools Declared tool slugs, in order.
	 * @param  mixed $slug  Server type slug.
	 * @return mixed Untouched for any other type, or a non-array from a
	 *               misbehaving filter — the host ignores both.
	 */
	public static function filter_server_type_tools( $tools, $slug = '' ) {
		if ( ! is_array( $tools ) || self::HOST_SERVER_TYPE !== $slug ) {
			return $tools;
		}

		if ( ! in_array( Toolset_Fleet_Ability::SLUG, $tools, true ) ) {
			$tools[] = Toolset_Fleet_Ability::SLUG;
		}

		return $tools;
	}

	/**
	 * Whether a given server actually has a fleet tool curated on it.
	 *
	 * Read from the host's curated rows rather than assumed, so a hub with
	 * several servers only advertises the fleet on the one that serves it.
	 *
	 * Any one of the Fleet slugs counts. An operator who ticked only
	 * `fleet/call-site` still has a fleet on that server, and the instructions
	 * are what tell an assistant the others exist.
	 *
	 * @since  0.11.0
	 * @param  mixed $server Server row from the host.
	 * @return bool
	 */
	private static function server_serves_fleet( $server ): bool {
		$query = '\\Devxpert_MCP\\Includes\\Database\\MCPServerTool\\Query';

		if ( ! is_object( $server ) || ! isset( $server->id ) || ! class_exists( $query ) ) {
			return false;
		}

		// An INSTANCE method on the host, not static — calling it statically
		// would fatal rather than degrade.
		if ( ! method_exists( $query, 'instance' ) || ! method_exists( $query, 'get_added_slugs' ) ) {
			return false;
		}

		$added = (array) $query::instance()->get_added_slugs( (int) $server->id );

		foreach ( self::SLUGS as $slug ) {
			if ( in_array( $slug, $added, true ) ) {
				return true;
			}
		}

		return false;
	}
}
