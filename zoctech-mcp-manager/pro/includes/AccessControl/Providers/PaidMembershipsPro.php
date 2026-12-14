<?php
/**
 * Paid Memberships Pro Access Control Provider.
 *
 * @package Zoctech_Pro\Includes\AccessControl
 * @since   1.0.0
 */

namespace Zoctech_Pro\Includes\AccessControl\Providers;

defined( 'ABSPATH' ) || exit;

use WPBoilerplate\AccessControl\AbstractProvider;

/**
 * @since 1.0.0
 */
class PaidMembershipsPro extends AbstractProvider {

	public function get_id(): string {
		return 'zoctech_pro_pmpro';
	}

	public function get_label(): string {
		return __( 'Paid Memberships Pro', 'zoctech-pro' );
	}

	public function is_available(): bool {
		return defined( 'PMPRO_VERSION' ) && function_exists( 'pmpro_getAllLevels' );
	}

	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$levels = \pmpro_getAllLevels( false, true );

		$options = array();
		if ( is_array( $levels ) ) {
			foreach ( $levels as $level ) {
				if ( ! is_object( $level ) || ! isset( $level->id ) ) {
					continue;
				}

				$name = isset( $level->name ) ? (string) $level->name : '';
				if ( '' === $name ) {
					$name = sprintf(
						/* translators: %d: PMPro level ID */
						__( 'Level #%d', 'zoctech-pro' ),
						(int) $level->id
					);
				}

				$options[] = array(
					'id'    => (string) (int) $level->id,
					'label' => $name,
				);
			}
		}

		return (array) apply_filters( 'zoctech_pro_pmpro_options', $options );
	}

	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$result = false;
		foreach ( $selected_options as $level_id ) {
			if ( \pmpro_hasMembershipLevel( (int) $level_id, $user_id ) ) {
				$result = true;
				break;
			}
		}

		return (bool) apply_filters( 'zoctech_pro_pmpro_has_access', $result, $user_id, $selected_options );
	}
}
