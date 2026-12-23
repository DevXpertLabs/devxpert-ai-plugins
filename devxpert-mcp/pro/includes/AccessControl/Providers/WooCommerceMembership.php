<?php
/**
 * WooCommerce Memberships Access Control Provider.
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
class WooCommerceMembership extends AbstractProvider {

	private const POST_TYPE = 'wc_membership_plan';

	public function get_id(): string {
		return 'devxpert_pro_wc';
	}

	public function get_label(): string {
		return __( 'WooCommerce Membership', 'devxpert-mcp' );
	}

	public function is_available(): bool {
		return function_exists( 'wc_memberships_is_user_active_or_delayed_member' );
	}

	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$plans = \get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);

		$options = array();
		if ( is_array( $plans ) ) {
			foreach ( $plans as $plan ) {
				if ( ! isset( $plan->ID ) ) {
					continue;
				}

				$title = isset( $plan->post_title ) ? (string) $plan->post_title : '';
				if ( '' === $title ) {
					$title = sprintf(
						/* translators: %d: WooCommerce Membership plan ID */
						__( 'Plan #%d', 'devxpert-mcp' ),
						(int) $plan->ID
					);
				}

				$options[] = array(
					'id'    => (string) (int) $plan->ID,
					'label' => $title,
				);
			}
		}

		return (array) apply_filters( 'devxpert_pro_wc_options', $options );
	}

	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$result = false;
		foreach ( $selected_options as $plan_id ) {
			if ( \wc_memberships_is_user_active_or_delayed_member( $user_id, (int) $plan_id ) ) {
				$result = true;
				break;
			}
		}

		return (bool) apply_filters( 'devxpert_pro_wc_has_access', $result, $user_id, $selected_options );
	}
}
