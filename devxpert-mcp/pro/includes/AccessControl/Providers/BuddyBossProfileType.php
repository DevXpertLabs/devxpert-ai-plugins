<?php
/**
 * BuddyBoss Profile Type Access Control Provider.
 *
 * Restricts access to users assigned to one or more selected BuddyBoss
 * profile types (member types). Administrators always bypass this check
 * (handled by AccessControlManager in the base library).
 *
 * Dependency
 * ----------
 * Requires the BuddyBoss Platform plugin to be active. When inactive,
 * `is_available()` returns false — the REST `/providers` payload surfaces
 * this to the React UI, which hides the option in the dropdown automatically.
 *
 * Stored format
 * -------------
 * Profile type slugs are stored as plain strings, one per row:
 *   access_control_key = 'devxpert_pro_bb_profile_type', access_control_value = 'customer'
 *
 * @package Devxpert_Pro\Includes\AccessControl
 * @since   1.0.0
 */

namespace Devxpert_Pro\Includes\AccessControl\Providers;

defined( 'ABSPATH' ) || exit;

use WPBoilerplate\AccessControl\AbstractProvider;

/**
 * @since 1.0.0
 */
class BuddyBossProfileType extends AbstractProvider {

	/**
	 * @since 1.0.0
	 */
	public function get_id(): string {
		return 'devxpert_pro_bb_profile_type';
	}

	/**
	 * @since 1.0.0
	 */
	public function get_label(): string {
		return __( 'BuddyBoss Profile Type', 'devxpert-mcp' );
	}

	/**
	 * BuddyBoss active ⇒ provider available. Plugin installation IS the opt-in.
	 *
	 * @since 1.0.0
	 */
	public function is_available(): bool {
		return function_exists( 'bp_get_member_type' ) && function_exists( 'bp_get_member_types' );
	}

	/**
	 * @since 1.0.0
	 *
	 * @return array<int, array{id: string, label: string}>
	 */
	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$types = \bp_get_member_types( array(), 'objects' );

		$options = array();
		if ( is_array( $types ) ) {
			foreach ( $types as $slug => $type ) {
				$label = '';
				if ( is_object( $type ) && isset( $type->labels ) && is_array( $type->labels ) ) {
					if ( ! empty( $type->labels['singular_name'] ) ) {
						$label = (string) $type->labels['singular_name'];
					}
				}
				if ( '' === $label ) {
					$label = (string) $slug;
				}

				$options[] = array(
					'id'    => (string) $slug,
					'label' => $label,
				);
			}
		}

		usort(
			$options,
			static function ( array $a, array $b ): int {
				return strcasecmp( $a['label'], $b['label'] );
			}
		);

		/**
		 * Filter the BuddyBoss profile-type options shown in the access control UI.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, array{id: string, label: string}> $options List of profile-type options.
		 */
		return (array) apply_filters( 'devxpert_pro_bb_profile_type_options', $options );
	}

	/**
	 * @since 1.0.0
	 */
	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$user_types = \bp_get_member_type( $user_id, false );

		$result = false;
		if ( is_array( $user_types ) && ! empty( $user_types ) ) {
			$result = ! empty( array_intersect( $selected_options, $user_types ) );
		}

		/**
		 * Filter the final access decision for a BuddyBoss profile-type check.
		 *
		 * @since 1.0.0
		 *
		 * @param bool     $has_access       Result before the filter.
		 * @param int      $user_id          User being checked.
		 * @param string[] $selected_options Allowed profile-type slugs.
		 */
		return (bool) apply_filters( 'devxpert_pro_bb_profile_type_has_access', $result, $user_id, $selected_options );
	}
}
