<?php
/**
 * Restrict Content Pro Access Control Provider.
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
class RestrictContentPro extends AbstractProvider {

	public function get_id(): string {
		return 'devxpert_pro_rcp';
	}

	public function get_label(): string {
		return __( 'Restrict Content Pro', 'devxpert-pro' );
	}

	public function is_available(): bool {
		return defined( 'RCP_PLUGIN_VERSION' )
			&& function_exists( 'rcp_get_customer_by_user_id' )
			&& function_exists( 'rcp_get_subscription_levels' );
	}

	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$levels = \rcp_get_subscription_levels();

		$options = array();
		if ( is_array( $levels ) ) {
			foreach ( $levels as $level ) {
				if ( ! is_object( $level ) || ! isset( $level->id ) ) {
					continue;
				}

				$name = isset( $level->name ) ? (string) $level->name : '';
				if ( '' === $name ) {
					$name = sprintf(
						/* translators: %d: RCP subscription level ID */
						__( 'Level #%d', 'devxpert-pro' ),
						(int) $level->id
					);
				}

				$options[] = array(
					'id'    => (string) (int) $level->id,
					'label' => $name,
				);
			}
		}

		return (array) apply_filters( 'devxpert_pro_rcp_options', $options );
	}

	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$result   = false;
		$customer = \rcp_get_customer_by_user_id( $user_id );

		if ( is_object( $customer ) ) {
			$memberships = $customer->get_memberships();

			if ( is_array( $memberships ) ) {
				foreach ( $memberships as $membership ) {
					if ( ! is_object( $membership ) ) {
						continue;
					}
					if ( ! method_exists( $membership, 'get_object_id' ) || ! method_exists( $membership, 'is_active' ) ) {
						continue;
					}
					if ( ! $membership->is_active() ) {
						continue;
					}
					if ( in_array( (string) (int) $membership->get_object_id(), $selected_options, true ) ) {
						$result = true;
						break;
					}
				}
			}
		}

		return (bool) apply_filters( 'devxpert_pro_rcp_has_access', $result, $user_id, $selected_options );
	}
}
