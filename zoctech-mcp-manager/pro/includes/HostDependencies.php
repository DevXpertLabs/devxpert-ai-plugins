<?php
/**
 * HostDependencies — minimum-version floors for OPTIONAL sibling plugins.
 *
 * This plugin never *requires* a sibling: it activates cleanly and keeps
 * working when one is absent. This class supplies the other half of that
 * contract — when a sibling IS installed, it must be new enough for the
 * integrations that target it.
 *
 *   absent            → `is_usable()` is TRUE; nothing is gated, nothing is
 *                       reported. The "MCP Manager missing" notice (spec 012)
 *                       remains the sole owner of the absent case.
 *   present, >= floor → normal operation.
 *   present, <  floor → `is_usable()` is FALSE; that sibling's integrations
 *                       stay dormant and `Main::render_outdated_dependency_notice()`
 *                       renders an Update CTA. Never wp_die/deactivate_plugins
 *                       (DEC-DEPENDENCY-NOTICE-NOT-DIE).
 *
 * Deliberately NOT folded into `HostCapabilities`: that class is a pure
 * capability prober by design (F040), and a test asserts it contains no
 * `version_compare()`. Capability probing and version flooring are different
 * jobs and stay in different files.
 *
 * Versions are read from each sibling's own constant, which is defined during
 * that plugin's file-load — before `plugins_loaded`, and before this plugin's
 * file loads (alphabetical plugin order). Every read is `defined()`-guarded so
 * the unit suite, which runs with no siblings present, cannot fatal.
 *
 * @package Zoctech_Pro
 * @subpackage Includes
 */

declare( strict_types = 1 );

namespace Zoctech_Pro\Includes;

defined( 'ABSPATH' ) || exit;

final class HostDependencies {

	/**
	 * Registry key for the MCP Manager host plugin.
	 */
	public const MCP_MANAGER = 'mcp-manager';

	/**
	 * Registry key for the Abilities Manager host plugin.
	 */
	public const ABILITIES_MANAGER = 'abilities-manager';

	/**
	 * Optional sibling plugins and their floors.
	 *
	 * `min_version` of '' means: tracked, but no floor enforced yet — such an
	 * entry is never reported outdated. Raising a floor later is a one-string
	 * change here; no call site moves.
	 *
	 * @var array<string, array{constant: string, min_version: string, label: string, basename: string}>
	 */
	private const REGISTRY = array(
		self::MCP_MANAGER       => array(
			'constant'    => 'ZOCTECH_MCP_MANAGER_VERSION',
			'min_version' => '0.4.8',
			'label'       => 'Zoctech MCP Manager',
			'basename'    => 'zoctech-mcp-manager/zoctech-mcp-manager.php',
		),
		self::ABILITIES_MANAGER => array(
			'constant'    => 'ZOCTECH_ABILITIES_MANAGER_VERSION',
			'min_version' => '0.0.34',
			'label'       => 'Zoctech Abilities Manager',
			'basename'    => 'zoctech-abilities-manager/zoctech-abilities-manager.php',
		),
	);

	/**
	 * Installed version of a sibling, or '' when it is not loaded.
	 *
	 * @param string $key Registry key.
	 * @return string
	 */
	public static function version( string $key ): string {
		$entry = self::REGISTRY[ $key ] ?? null;
		if ( null === $entry ) {
			return '';
		}

		return defined( $entry['constant'] )
			? (string) constant( $entry['constant'] )
			: '';
	}

	/**
	 * Whether the sibling is loaded on this request.
	 *
	 * @param string $key Registry key.
	 * @return bool
	 */
	public static function is_present( string $key ): bool {
		return '' !== self::version( $key );
	}

	/**
	 * Whether the sibling is present but below its floor.
	 *
	 * @param string $key Registry key.
	 * @return bool
	 */
	public static function is_outdated( string $key ): bool {
		$entry = self::REGISTRY[ $key ] ?? null;
		if ( null === $entry || '' === $entry['min_version'] ) {
			return false;
		}

		$installed = self::version( $key );
		if ( '' === $installed ) {
			return false;
		}

		return version_compare( $installed, $entry['min_version'], '<' );
	}

	/**
	 * Whether integrations targeting this sibling may register.
	 *
	 * TRUE when the sibling is absent — a soft dependency imposes nothing on
	 * a site that does not have it.
	 *
	 * @param string $key Registry key.
	 * @return bool
	 */
	public static function is_usable( string $key ): bool {
		return ! self::is_outdated( $key );
	}

	/**
	 * Minimum version required for a sibling ('' when no floor is set).
	 *
	 * @param string $key Registry key.
	 * @return string
	 */
	public static function min_version( string $key ): string {
		return (string) ( self::REGISTRY[ $key ]['min_version'] ?? '' );
	}

	/**
	 * Every sibling that is present but below its floor.
	 *
	 * Shape per entry: label, basename, installed, required.
	 *
	 * @return array<int, array{key: string, label: string, basename: string, installed: string, required: string}>
	 */
	public static function outdated(): array {
		$out = array();

		foreach ( array_keys( self::REGISTRY ) as $key ) {
			if ( ! self::is_outdated( $key ) ) {
				continue;
			}

			$out[] = array(
				'key'       => $key,
				'label'     => self::REGISTRY[ $key ]['label'],
				'basename'  => self::REGISTRY[ $key ]['basename'],
				'installed' => self::version( $key ),
				'required'  => self::REGISTRY[ $key ]['min_version'],
			);
		}

		return $out;
	}
}
