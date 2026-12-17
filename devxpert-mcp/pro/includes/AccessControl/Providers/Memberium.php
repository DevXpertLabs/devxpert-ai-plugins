<?php
/**
 * Memberium (Infusionsoft / Keap) Access Control Provider.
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
class Memberium extends AbstractProvider {

	public function get_id(): string {
		return 'devxpert_pro_memberium';
	}

	public function get_label(): string {
		return __( 'Memberium Membership', 'devxpert-pro' );
	}

	public function is_available(): bool {
		return defined( 'MEMBERIUM_SKU' )
			&& function_exists( 'memb_hasAnyTags' )
			&& function_exists( 'memb_getContactIdByUserId' );
	}

	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$levels = array();

		// Two option stores depending on the flavour (mirrors BuddyBoss reference).
		if ( defined( 'MEMBERIUM_SKU' ) && 'm4ac' === (string) \MEMBERIUM_SKU
			&& defined( 'MEMBERIUM_MEMBERSHIP_SETTINGS' )
		) {
			$levels = \get_option( \MEMBERIUM_MEMBERSHIP_SETTINGS, array() );
		} else {
			$settings = \get_option( 'memberium', array() );
			if ( is_array( $settings ) && ! empty( $settings['memberships'] ) && is_array( $settings['memberships'] ) ) {
				$levels = $settings['memberships'];
			}
		}

		$options = array();
		if ( is_array( $levels ) ) {
			foreach ( $levels as $level_id => $level ) {
				$name = '';
				if ( is_array( $level ) && isset( $level['name'] ) ) {
					$name = (string) $level['name'];
				} elseif ( is_object( $level ) && isset( $level->name ) ) {
					$name = (string) $level->name;
				}

				if ( '' === $name ) {
					$name = sprintf(
						/* translators: %d: Memberium membership tag ID */
						__( 'Membership #%d', 'devxpert-pro' ),
						(int) $level_id
					);
				}

				$options[] = array(
					'id'    => (string) (int) $level_id,
					'label' => $name,
				);
			}
		}

		return (array) apply_filters( 'devxpert_pro_memberium_options', $options );
	}

	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$result     = false;
		$contact_id = \memb_getContactIdByUserId( $user_id );

		if ( ! empty( $contact_id ) ) {
			foreach ( $selected_options as $tag_id ) {
				if ( \memb_hasAnyTags( (int) $tag_id, (int) $contact_id ) ) {
					$result = true;
					break;
				}
			}
		}

		return (bool) apply_filters( 'devxpert_pro_memberium_has_access', $result, $user_id, $selected_options );
	}
}
