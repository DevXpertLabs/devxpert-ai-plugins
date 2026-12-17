<?php
/**
 * LifterLMS Membership Access Control Provider.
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
class LifterLmsMembership extends AbstractProvider {

	private const POST_TYPE = 'llms_membership';

	public function get_id(): string {
		return 'devxpert_pro_llms';
	}

	public function get_label(): string {
		return __( 'LifterLMS Membership', 'devxpert-pro' );
	}

	public function is_available(): bool {
		return defined( 'LLMS_VERSION' ) && function_exists( 'llms_is_user_enrolled' );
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

		return (array) apply_filters( 'devxpert_pro_llms_options', $options );
	}

	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$result = false;
		foreach ( $selected_options as $membership_id ) {
			if ( \llms_is_user_enrolled( $user_id, (int) $membership_id ) ) {
				$result = true;
				break;
			}
		}

		return (bool) apply_filters( 'devxpert_pro_llms_has_access', $result, $user_id, $selected_options );
	}
}
