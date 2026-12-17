<?php
/**
 * How dangerous is this, and does it need saying out loud first?
 *
 * ## Read from the ability, not from a list here
 *
 * Every ability in devxpert-abilities-manager declares
 * `meta.annotations.readonly`, `destructive` and `idempotent` — all 413 of
 * them, with none missing, and `destructive` genuinely separating
 * `uninstall-plugin` from `install-plugin`. So the hub does not need to
 * maintain its own catalogue of what counts as a write, and should not: a
 * hardcoded list goes stale the moment an ability is added, and goes stale
 * silently in the direction of running things without asking.
 *
 * ## Unknown means dangerous
 *
 * The hub can only read annotations for abilities registered on the hub
 * itself. A managed site may run abilities this one has never heard of — that
 * is deliberate, and the point of forwarding tool names the hub does not
 * understand. When the annotation cannot be read, the answer is WRITE, which
 * costs a confirmation nobody needed. Guessing the other way costs a change
 * nobody approved.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Fleet
 * @since      0.11.0
 */

declare( strict_types = 1 );

namespace Devxpert_Pro\Includes\Fleet;

defined( 'ABSPATH' ) || exit;

final class Risk {

	/**
	 * Reads nothing and changes nothing. Runs without confirmation.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const READ = 'read';

	/**
	 * Changes something recoverable. Needs confirmation.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const WRITE = 'write';

	/**
	 * Removes or replaces something. Needs confirmation that names what goes.
	 *
	 * @since 0.11.0
	 * @var   string
	 */
	public const DESTRUCTIVE = 'destructive';

	/**
	 * Classify one call.
	 *
	 * ## The tool name is usually not the thing being run
	 *
	 * Almost every call forwarded through Fleet names a TOOLSET —
	 * `toolset-database`, `toolset/content` — and a toolset is neither a read
	 * nor a write. It takes an `action`:
	 *
	 *   - `discover` lists what the group holds;
	 *   - `info` returns one ability's schemas;
	 *   - `execute` runs the ability named in `arguments.ability`.
	 *
	 * Classifying the toolset itself therefore answers the wrong question. Its
	 * own annotation is `readonly => false`, honestly, because what it does
	 * depends on the action — so taking it at face value would demand a
	 * confirmation to LIST things, and an operator asked to approve a listing
	 * learns to approve without reading.
	 *
	 * @since 0.11.0
	 *
	 * @param string               $tool      Ability or tool name, as written.
	 * @param array<string, mixed> $arguments The arguments the call carries.
	 * @return string One of the constants above.
	 */
	public static function of( string $tool, array $arguments = array() ): string {
		$action = isset( $arguments['action'] ) && is_string( $arguments['action'] )
			? strtolower( trim( $arguments['action'] ) )
			: '';

		// Metadata only. Nothing on the far side changes, whatever group it is.
		if ( 'discover' === $action || 'info' === $action ) {
			return self::READ;
		}

		// The ability being executed is the thing to judge — not its envelope.
		if ( 'execute' === $action && isset( $arguments['ability'] ) && is_string( $arguments['ability'] ) ) {
			return self::classify( (string) $arguments['ability'] );
		}

		return self::classify( $tool );
	}

	/**
	 * Whether running this needs the operator to say yes first.
	 *
	 * @since 0.11.0
	 *
	 * @param string               $tool      Ability or tool name.
	 * @param array<string, mixed> $arguments The arguments the call carries.
	 * @return bool
	 */
	public static function needs_confirmation( string $tool, array $arguments = array() ): bool {
		return self::READ !== self::of( $tool, $arguments );
	}

	/**
	 * The thing a person should be shown as "what will run".
	 *
	 * The tool name is the envelope — `toolset/updates` tells nobody what is
	 * about to happen. When the call executes a named ability, that name is
	 * the honest answer, and it is the one worth putting in front of someone
	 * being asked to approve it.
	 *
	 * @since 0.11.0
	 *
	 * @param string               $tool      Ability or tool name.
	 * @param array<string, mixed> $arguments The arguments the call carries.
	 * @return string
	 */
	public static function subject( string $tool, array $arguments = array() ): string {
		if ( isset( $arguments['action'] ) && 'execute' === strtolower( trim( (string) $arguments['action'] ) )
			&& isset( $arguments['ability'] ) && is_string( $arguments['ability'] ) && '' !== trim( $arguments['ability'] ) ) {
			return trim( (string) $arguments['ability'] );
		}

		return $tool;
	}

	/**
	 * Classify one ability by its declared annotations.
	 *
	 * @since 0.11.0
	 *
	 * @param string $name Ability name.
	 * @return string One of the constants above.
	 */
	private static function classify( string $name ): string {
		$annotations = self::annotations( $name );

		if ( array() === $annotations ) {
			return self::WRITE;
		}

		if ( ! empty( $annotations['destructive'] ) ) {
			return self::DESTRUCTIVE;
		}

		if ( ! empty( $annotations['readonly'] ) ) {
			return self::READ;
		}

		return self::WRITE;
	}

	/**
	 * The annotations for a tool, as this site understands it.
	 *
	 * A tool name arrives in MCP form, where `/` has been rewritten to `-`
	 * because `/` is not legal in a tool name. The ability registry knows the
	 * original, so both spellings are tried — otherwise every forwarded call
	 * would look unknown and every read would demand a confirmation.
	 *
	 * @since 0.11.0
	 *
	 * @param string $tool Ability or tool name.
	 * @return array<string, mixed> Empty when this site cannot say.
	 */
	private static function annotations( string $tool ): array {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}

		$tool = trim( $tool );

		if ( '' === $tool ) {
			return array();
		}

		$candidates = array( $tool );

		// `toolset-database` as registered is `toolset/database`. Only the
		// FIRST `-` can be the rewritten separator, so this does not mangle
		// `devxpert/check-wp-core-update` into something unrecognisable.
		if ( false === strpos( $tool, '/' ) && false !== strpos( $tool, '-' ) ) {
			$candidates[] = preg_replace( '/-/', '/', $tool, 1 );
		}

		foreach ( (array) wp_get_abilities() as $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_name' ) ) {
				continue;
			}

			$name = (string) $ability->get_name();

			if ( ! in_array( $name, $candidates, true ) ) {
				continue;
			}

			if ( ! method_exists( $ability, 'get_meta' ) ) {
				return array();
			}

			$meta = (array) $ability->get_meta();

			return isset( $meta['annotations'] ) && is_array( $meta['annotations'] )
				? $meta['annotations']
				: array();
		}

		return array();
	}
}
