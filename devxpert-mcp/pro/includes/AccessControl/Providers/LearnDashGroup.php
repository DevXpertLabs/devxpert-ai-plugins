<?php
/**
 * LearnDash Group Access Control Provider.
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
class LearnDashGroup extends AbstractProvider {

	private const POST_TYPE = 'groups';

	public function get_id(): string {
		return 'devxpert_pro_ld_group';
	}

	public function get_label(): string {
		return __( 'LearnDash Group', 'devxpert-mcp' );
	}

	public function is_available(): bool {
		return defined( 'LEARNDASH_VERSION' ) && function_exists( 'learndash_is_user_in_group' );
	}

	public function get_options(): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		$groups = \get_posts(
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
		if ( is_array( $groups ) ) {
			foreach ( $groups as $group ) {
				if ( ! isset( $group->ID ) ) {
					continue;
				}

				$title = isset( $group->post_title ) ? (string) $group->post_title : '';
				if ( '' === $title ) {
					$title = sprintf(
						/* translators: %d: group post ID */
						__( 'Group #%d', 'devxpert-mcp' ),
						(int) $group->ID
					);
				}

				$options[] = array(
					'id'    => (string) (int) $group->ID,
					'label' => $title,
				);
			}
		}

		return (array) apply_filters( 'devxpert_pro_ld_group_options', $options );
	}

	public function user_has_access( int $user_id, array $selected_options ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( empty( $selected_options ) ) {
			return false;
		}

		$result = false;
		foreach ( $selected_options as $group_id ) {
			if ( \learndash_is_user_in_group( $user_id, (int) $group_id ) ) {
				$result = true;
				break;
			}
		}

		return (bool) apply_filters( 'devxpert_pro_ld_group_has_access', $result, $user_id, $selected_options );
	}
}
