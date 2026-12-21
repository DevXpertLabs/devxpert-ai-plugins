<?php
/**
 * The "Devxpert AI" role: administrator powers, Devxpert app instead of wp-admin.
 *
 * @package Devxpert_MCP
 * @subpackage Devxpert_MCP/includes/Utilities
 * @since   0.5.0
 */

namespace Devxpert_MCP\Includes\Utilities;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, removes and recognises the role.
 *
 * The role holds the administrator's capabilities. Keeping its users out of
 * wp-admin (see Public\Partials\AppPage) is about what they see. It does not
 * take any capability away, so grant the role as carefully as Administrator.
 */
final class AppRole {

	/** Role slug. */
	public const ROLE = 'devxpert_ai';

	/** Capabilities kept while the plugin is inactive. */
	public const CAPS_OPTION = 'devxpert_mcp_app_role_caps';

	/**
	 * Create the role when it is missing. Runs on activation and on `init`,
	 * because a plugin update does not fire the activation hook.
	 *
	 * An existing role is left alone, so an owner can remove capabilities from
	 * it with a role editor and they stay removed.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public static function ensure(): void {
		if ( null !== get_role( self::ROLE ) ) {
			return;
		}
		$administrator = get_role( 'administrator' );
		$saved         = get_option( self::CAPS_OPTION );
		$caps          = is_array( $saved ) && array() !== $saved
			? $saved
			: ( null !== $administrator ? $administrator->capabilities : array() );

		if ( array() !== $caps ) {
			add_role( self::ROLE, __( 'Devxpert AI', 'devxpert-mcp' ), $caps );
		}
	}

	/**
	 * Remove the role on deactivation.
	 *
	 * Without the plugin nothing keeps these users out of wp-admin, so the role
	 * must not stay behind. Users keep their assignment and get it back when the
	 * plugin is activated again, with the same capabilities as before.
	 *
	 * @since  0.5.0
	 * @return void
	 */
	public static function remove(): void {
		$role = get_role( self::ROLE );
		if ( null !== $role ) {
			update_option( self::CAPS_OPTION, $role->capabilities, false );
			remove_role( self::ROLE );
		}
	}

	/**
	 * Whether the user gets the app in place of wp-admin.
	 *
	 * Someone who is also an administrator keeps wp-admin.
	 *
	 * @since  0.5.0
	 * @param  \WP_User|null $user User, or null for the current one.
	 * @return bool
	 */
	public static function is_app_only( ?\WP_User $user = null ): bool {
		$roles = (array) ( $user ?? wp_get_current_user() )->roles;
		return in_array( self::ROLE, $roles, true ) && ! in_array( 'administrator', $roles, true );
	}
}
