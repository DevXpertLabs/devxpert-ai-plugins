<?php
/**
 * MemberPress Access Control Provider.
 *
 * Restricts access to users who hold one or more selected MemberPress
 * memberships. Administrators always bypass this check (handled by
 * AccessControlManager in the base library).
 *
 * Dependency: MemberPress active. Plugin installation IS the opt-in.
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
class MemberPress extends AbstractProvider {

	private const POST_TYPE = 'memberpressproduct';

	public function get_id(): string {
		return 'devxpert_pro_mepr';
	}

	public function get_label(): string {
		return __( 'MemberPress Membership', 'devxpert-pro' );
	}

	public function is_available(): bool {
		return defined( 'MEPR_VERSION' ) && class_exists( 'MeprUser' );
	}

	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$memberships = \get_posts(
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
		if ( is_array( $memberships ) ) {
			foreach ( $memberships as $membership ) {
				if ( ! isset( $membership->ID ) ) {
					continue;
				}

				$title = isset( $membership->post_title ) ? (string) $membership->post_title : '';
				if ( '' === $title ) {
					$title = sprintf(
						/* translators: %d: membership post ID */
						__( 'Membership #%d', 'devxpert-pro' ),
						(int) $membership->ID
					);
				}

				$options[] = array(
					'id'    => (string) (int) $membership->ID,
					'label' => $title,
				);
			}
		}

		return (array) apply_filters( 'devxpert_pro_mepr_options', $options );
	}

	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$result = false;

		$user                 = new \MeprUser( $user_id );
		$active_subscriptions = $user->active_product_subscriptions();

		if ( is_array( $active_subscriptions ) && ! empty( $active_subscriptions ) ) {
			$active_ids = array_map( 'strval', $active_subscriptions );
			$result     = ! empty( array_intersect( $selected_options, $active_ids ) );
		}

		return (bool) apply_filters( 'devxpert_pro_mepr_has_access', $result, $user_id, $selected_options );
	}
}
