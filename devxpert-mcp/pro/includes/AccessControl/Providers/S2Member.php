<?php
/**
 * s2Member Level Access Control Provider.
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
class S2Member extends AbstractProvider {

	public function get_id(): string {
		return 'devxpert_pro_s2';
	}

	public function get_label(): string {
		return __( 's2Member Level', 'devxpert-mcp' );
	}

	public function is_available(): bool {
		return defined( 'WS_PLUGIN__S2MEMBER_VERSION' ) && function_exists( 'user_is' );
	}

	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$options = array();
		$max     = isset( $GLOBALS['WS_PLUGIN__']['s2member']['c']['levels'] )
			? (int) $GLOBALS['WS_PLUGIN__']['s2member']['c']['levels']
			: 0;

		for ( $n = 0; $n <= $max; $n++ ) {
			$label_key = 'level' . $n . '_label';
			$label     = isset( $GLOBALS['WS_PLUGIN__']['s2member']['o'][ $label_key ] )
				? (string) $GLOBALS['WS_PLUGIN__']['s2member']['o'][ $label_key ]
				: '';

			if ( '' === $label ) {
				$label = sprintf(
					/* translators: %d: s2Member level number */
					__( 'Level %d', 'devxpert-mcp' ),
					$n
				);
			}

			$options[] = array(
				'id'    => (string) $n,
				'label' => $label,
			);
		}

		return (array) apply_filters( 'devxpert_pro_s2_options', $options );
	}

	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$result = false;
		foreach ( $selected_options as $level ) {
			if ( \user_is( $user_id, 's2member_level' . (int) $level ) ) {
				$result = true;
				break;
			}
		}

		return (bool) apply_filters( 'devxpert_pro_s2_has_access', $result, $user_id, $selected_options );
	}
}
