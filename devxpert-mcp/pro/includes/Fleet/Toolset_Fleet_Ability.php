<?php
/**
 * `toolset/fleet` — the one tool a client sees, over the seven Fleet abilities.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.12.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * `toolset/fleet` — the one tool a client sees, over the seven Fleet abilities.
 *
 * ## Why a Toolset and not seven tools
 *
 * The seven abilities are right: each carries its own annotations, its own
 * permission check and its own confirmation gate, and each appears on the
 * Abilities screen where an operator can reason about it. What was wrong was
 * putting all seven in the CLIENT's tool list.
 *
 * A client's tool list is fixed when it connects and cannot be refreshed, so
 * every tool in it is paid for by every assistant, for ever. Seven is not
 * unbounded — but it is seven slots spent on one feature, beside
 * `toolset-content`, `toolset-users` and the rest, which each occupy one while
 * covering dozens of abilities. Fleet was the only thing on the server not
 * following the convention it was asking managed sites to follow.
 *
 * So the abilities stay seven and the tool becomes one, which is what every
 * other group here already does.
 *
 * ## It dispatches over a list it owns
 *
 * `Base_Toolset_Ability` in devxpert-abilities-manager resolves its members by
 * reading `meta.devxpert.tab_group` from the registry. This does not extend it
 * and does not need to: Fleet knows its own members —
 * {@see Ability_Support::SLUGS} is the single list everything else is declared
 * from — and a hub is not required to run that plugin. Extending it would make
 * Fleet depend on a plugin it otherwise has no use for, to learn something it
 * already knows.
 *
 * The three actions and their argument names are matched exactly, because the
 * point is that an assistant which has used any other Toolset already knows
 * how to use this one.
 *
 * ## The gates are not here
 *
 * `execute` calls the member ability's own `execute()`, so the confirmation
 * gate on {@see Call_Site_Ability}, the capability check and the enablement
 * gate all still run where they are defined. This routes; it does not decide.
 */
final class Toolset_Fleet_Ability {

	/**
	 * Ability name. Clients see it sanitized, as `toolset-fleet`.
	 *
	 * @since 0.12.0
	 * @var   string
	 */
	public const SLUG = 'toolset/fleet';

	/**
	 * Register the dispatcher. Hooked on `wp_abilities_api_init`.
	 *
	 * @since 0.12.0
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			self::SLUG,
			array(
				'label'               => __( 'Fleet', 'devxpert-mcp' ),
				'description'         => self::description(),
				'category'            => Ability_Support::CATEGORY,
				'input_schema'        => self::input_schema(),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( Ability_Support::class, 'can_dispatch' ),
				'execute_callback'    => array( self::class, 'execute' ),
				'meta'                => array(
					// Deliberately not readonly. What this does depends on the
					// ability it is asked to run, and the honest annotation for
					// "it depends" is the cautious one. The real decision is
					// made per ability, by `Risk`, inside the member.
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'devxpert'    => array(
						'tab_group' => Ability_Support::TAB_GROUP,
					),
					'mcp'         => array(
						// Transport, like every other dispatcher. Exposing it
						// through discover-abilities would make the exposure
						// surfaces reason about a tool that only routes.
						'public' => false,
						'type'   => 'tool',
					),
				),
			)
		);
	}

	/**
	 * What a client reads before it calls anything.
	 *
	 * Written for an assistant that has never seen Fleet: it names the shape,
	 * says what the thing manages, and says plainly that the hub does not know
	 * what any managed site can do — which is the single most common way to
	 * waste a call here.
	 *
	 * @since 0.12.0
	 * @return string
	 */
	private static function description(): string {
		return __(
			'Manage OTHER WordPress sites from this one. This site is the hub; the sites it manages are paired separately and keep their own plugins, themes and users. Three actions, the same as every other toolset: action=discover lists what Fleet can do, action=info returns one ability\'s input schema, action=execute runs it. Work in this order: "fleet/list-sites" for the site keys, then "fleet/site-tools" to see what a given site offers, then "fleet/tool-info" for that tool\'s arguments, then "fleet/call-site" to run it on one site or "fleet/ask-sites" to run it across several and get one answer. This hub does not know what any managed site can do and the tools differ between sites, so do not guess a tool name — ask the site. Anything that changes a managed site is refused on the first call and answered with what would run and where; show that to the person and repeat with confirmed=true only once they agree.',
			'devxpert-mcp'
		);
	}

	/**
	 * The toolset contract, matched to the letter.
	 *
	 * @since 0.12.0
	 * @return array<string, mixed>
	 */
	private static function input_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'action'     => array(
					'type'        => 'string',
					'enum'        => array( 'discover', 'info', 'execute' ),
					'description' => 'discover: list Fleet\'s abilities. info: return one ability\'s input schema. execute: run one ability.',
				),
				'search'     => array(
					'type'        => 'string',
					'description' => 'discover only. Case-insensitive substring match against name, label and description.',
				),
				'ability'    => array(
					'type'        => 'string',
					'description' => 'info or execute. The ability name exactly as returned by discover, e.g. "fleet/list-sites". Required for execute.',
				),
				'parameters' => array(
					'type'        => 'object',
					'description' => 'execute only. The named ability\'s own input, as returned by action=info.',
				),
			),
			'required'             => array( 'action' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Route one call to a member ability.
	 *
	 * @since 0.12.0
	 *
	 * @param  mixed $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute( $input ) {
		$refused = Ability_Support::gate();

		if ( null !== $refused ) {
			return $refused;
		}

		return self::route( is_array( $input ) ? $input : array() );
	}

	/**
	 * Route a call, with the enablement gate already passed.
	 *
	 * Split from {@see self::execute()} the same way the members are, so the
	 * routing can be tested without a host plugin that a bare
	 * test site has no way to provide.
	 *
	 * @since 0.12.0
	 *
	 * @param  array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function route( array $input ) {
		$action = isset( $input['action'] ) ? strtolower( trim( (string) $input['action'] ) ) : '';

		if ( 'discover' === $action ) {
			return self::discover( isset( $input['search'] ) ? (string) $input['search'] : '' );
		}

		$name = isset( $input['ability'] ) ? trim( (string) $input['ability'] ) : '';

		if ( 'info' === $action ) {
			return self::info( $name );
		}

		if ( 'execute' === $action ) {
			return self::run( $name, isset( $input['parameters'] ) && is_array( $input['parameters'] ) ? $input['parameters'] : array() );
		}

		return new WP_Error(
			'devxpert_pro_fleet_bad_action',
			__( 'Unknown action. Use "discover" to list Fleet\'s abilities, "info" for one ability\'s input schema, or "execute" to run one.', 'devxpert-mcp' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * List the members, with what each is for and whether it changes anything.
	 *
	 * The annotations are carried through rather than summarised: an assistant
	 * choosing between these needs to know which of them write before it picks
	 * one, not after it is refused.
	 *
	 * @since 0.12.0
	 *
	 * @param  string $search Optional substring filter.
	 * @return array<string, mixed>
	 */
	private static function discover( string $search ): array {
		$search    = strtolower( trim( $search ) );
		$abilities = array();

		foreach ( Ability_Support::SLUGS as $slug ) {
			$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $slug ) : null;

			if ( null === $ability ) {
				continue;
			}

			$label       = (string) $ability->get_label();
			$description = (string) $ability->get_description();

			if ( '' !== $search
				&& false === strpos( strtolower( $slug ), $search )
				&& false === strpos( strtolower( $label ), $search )
				&& false === strpos( strtolower( $description ), $search ) ) {
				continue;
			}

			$meta = (array) $ability->get_meta();

			$abilities[] = array(
				'ability'     => $slug,
				'label'       => $label,
				'description' => $description,
				'annotations' => isset( $meta['annotations'] ) ? $meta['annotations'] : null,
			);
		}

		return array(
			'action'    => 'discover',
			'group'     => Ability_Support::TAB_GROUP,
			'count'     => count( $abilities ),
			'abilities' => $abilities,
			'hint'      => __( 'Start with "fleet/list-sites". Call action=info with one of these names for its input schema, then action=execute with that name and its parameters.', 'devxpert-mcp' ),
		);
	}

	/**
	 * One member's schemas.
	 *
	 * @since 0.12.0
	 *
	 * @param  string $name Ability name.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function info( string $name ) {
		$ability = self::member( $name );

		if ( is_wp_error( $ability ) ) {
			return $ability;
		}

		$meta = (array) $ability->get_meta();

		return array(
			'action'        => 'info',
			'ability'       => $name,
			'label'         => (string) $ability->get_label(),
			'description'   => (string) $ability->get_description(),
			'annotations'   => isset( $meta['annotations'] ) ? $meta['annotations'] : null,
			'input_schema'  => $ability->get_input_schema(),
			'output_schema' => $ability->get_output_schema(),
		);
	}

	/**
	 * Run one member.
	 *
	 * Calls the ability's own `execute()`, so its capability check, its
	 * enablement gate and — for {@see Call_Site_Ability} and
	 * {@see Ask_Sites_Ability} — its confirmation gate all still run. A
	 * dispatcher that re-implemented any of those would be a second place for
	 * them to drift.
	 *
	 * @since 0.12.0
	 *
	 * @param  string               $name       Ability name.
	 * @param  array<string, mixed> $parameters The ability's own input.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function run( string $name, array $parameters ) {
		$ability = self::member( $name );

		if ( is_wp_error( $ability ) ) {
			return $ability;
		}

		return $ability->execute( $parameters );
	}

	/**
	 * Resolve a member by name, naming the real ones when it cannot.
	 *
	 * An assistant that guessed is holding a wrong name; the answer that helps
	 * is the list it should have had, not "not found".
	 *
	 * @since 0.12.0
	 *
	 * @param  string $name Ability name.
	 * @return \WP_Ability|WP_Error
	 */
	private static function member( string $name ) {
		if ( '' === $name ) {
			return new WP_Error(
				'devxpert_pro_fleet_no_ability',
				sprintf(
					/* translators: %s: comma-separated ability names. */
					__( 'Name the ability. Fleet offers: %s', 'devxpert-mcp' ),
					implode( ', ', Ability_Support::SLUGS )
				),
				array( 'status' => 400 )
			);
		}

		if ( ! in_array( $name, Ability_Support::SLUGS, true ) ) {
			return new WP_Error(
				'devxpert_pro_fleet_unknown_ability',
				sprintf(
					/* translators: 1: the name asked for, 2: comma-separated ability names. */
					__( 'Fleet has no ability called "%1$s". It offers: %2$s', 'devxpert-mcp' ),
					$name,
					implode( ', ', Ability_Support::SLUGS )
				),
				array( 'status' => 404 )
			);
		}

		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;

		if ( null === $ability ) {
			return new WP_Error(
				'devxpert_pro_fleet_unknown_ability',
				sprintf(
					/* translators: %s: ability name. */
					__( '"%s" is part of Fleet but is not registered on this site.', 'devxpert-mcp' ),
					$name
				),
				array( 'status' => 500 )
			);
		}

		return $ability;
	}
}
