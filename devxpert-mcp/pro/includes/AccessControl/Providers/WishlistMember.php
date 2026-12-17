<?php
/**
 * Wishlist Member Access Control Provider.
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
class WishlistMember extends AbstractProvider {

	public function get_id(): string {
		return 'devxpert_pro_wlm';
	}

	public function get_label(): string {
		return __( 'Wishlist Member Level', 'devxpert-pro' );
	}

	public function is_available(): bool {
		return function_exists( 'wlmapi_get_levels' ) && function_exists( 'wlmapi_get_level_members' );
	}

	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$response = \wlmapi_get_levels();
		$options  = array();

		if ( is_array( $response )
			&& ! empty( $response['success'] )
			&& ! empty( $response['levels']['level'] )
			&& is_array( $response['levels']['level'] )
		) {
			foreach ( $response['levels']['level'] as $level ) {
				if ( ! is_array( $level ) || ! isset( $level['id'] ) ) {
					continue;
				}

				$name = isset( $level['name'] ) ? (string) $level['name'] : '';
				if ( '' === $name ) {
					$name = sprintf(
						/* translators: %d: Wishlist Member level ID */
						__( 'Level #%d', 'devxpert-pro' ),
						(int) $level['id']
					);
				}

				$options[] = array(
					'id'    => (string) (int) $level['id'],
					'label' => $name,
				);
			}
		}

		return (array) apply_filters( 'devxpert_pro_wlm_options', $options );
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
			$response = \wlmapi_get_level_members( (int) $level_id );

			if ( ! is_array( $response )
				|| empty( $response['success'] )
				|| empty( $response['members']['member'] )
				|| ! is_array( $response['members']['member'] )
			) {
				continue;
			}

			foreach ( $response['members']['member'] as $member ) {
				$member_id = 0;
				if ( is_array( $member ) && isset( $member['id'] ) ) {
					$member_id = (int) $member['id'];
				} elseif ( is_object( $member ) && isset( $member->id ) ) {
					$member_id = (int) $member->id;
				}
				if ( $member_id === $user_id ) {
					$result = true;
					break 2;
				}
			}
		}

		return (bool) apply_filters( 'devxpert_pro_wlm_has_access', $result, $user_id, $selected_options );
	}
}
