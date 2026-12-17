<?php
/**
 * Absorbed ability class scaffolded from devxpert-core-abilities (Feature 046).
 *
 * @license    GPL-2.0-or-later
 * @package    Devxpert_Abilities_Manager
 * @subpackage Includes\Abilities\Users
 * @since      0.1.0
 */

namespace Devxpert_Abilities_Manager\Includes\Abilities\Users;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Abilities_Manager\Includes\Abilities\Utilities\User_Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Retrieve a single user. Optionally include user_meta (replacing the
 * dropped user-meta-get ability — pass include_meta=true or meta_keys=[...]).
 */
class Get_User extends Ability_Definition {

	/**
	 * Full ability spec for wp_register_ability().
	 *
	 * @return array
	 */
	protected function ability(): array {
		return array(
			'name' => 'users/get-user',
			'args' => array(
				'label'               => __( 'Get User', 'devxpert-abilities-manager' ),
				'description'         => __( 'Retrieve a single WordPress user by ID, login, email, or slug. Optionally attach user_meta via include_meta (all keys) or meta_keys (specific keys). Pass include_sessions to attach the user\'s active login sessions (login time, expiration, IP, UA).', 'devxpert-abilities-manager' ),
				'category'            => 'devxpert-users',
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'user'             => array(
							'type'        => array( 'string', 'integer' ),
							'description' => __( 'User ID, login, email, or slug.', 'devxpert-abilities-manager' ),
						),
						'include_meta'     => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Attach a "meta" map of all user_meta values to the response.', 'devxpert-abilities-manager' ),
						),
						'meta_keys'        => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Restrict the attached meta map to these keys. Implies include_meta=true.', 'devxpert-abilities-manager' ),
						),
						'include_sessions' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Attach the user\'s active login sessions to the response.', 'devxpert-abilities-manager' ),
						),
					),
					'required'             => array( 'user' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'message' => array( 'type' => 'string' ),
						'user'    => array( 'type' => 'object' ),
					),
				),
				'meta'                => array(
					'devxpert'     => array(
						'tab_group'       => 'users',
						'sub_group'       => 'users',
						'sub_group_label' => __( 'Users', 'devxpert-abilities-manager' ),
					),
					'show_in_rest' => true,
					'mcp'          => array(
						'public' => false,
						'type'   => 'tool',
					),
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			),
		);
	}

	/**
	 * Execute the ability.
	 *
	 * @param array $input Ability input payload.
	 * @return array
	 */
	public function execute( array $input = array() ): array {
		if ( ! isset( $input['user'] ) || '' === $input['user'] ) {
			return array(
				'success' => false,
				'message' => __( 'No user specified.', 'devxpert-abilities-manager' ),
			);
		}

		$user = User_Helpers::resolve_user( $input['user'] );

		if ( null === $user ) {
			return array(
				'success' => false,
				/* translators: %s: user identifier */
				'message' => sprintf( __( 'No user found matching "%s".', 'devxpert-abilities-manager' ), (string) $input['user'] ),
			);
		}

		$meta_keys    = isset( $input['meta_keys'] ) && is_array( $input['meta_keys'] ) ? $input['meta_keys'] : array();
		$include_meta = ! empty( $input['include_meta'] ) || ! empty( $meta_keys );

		return array(
			'success' => true,
			'message' => __( 'User retrieved.', 'devxpert-abilities-manager' ),
			'user'    => User_Helpers::format_user(
				$user,
				array(
					'include_meta'     => $include_meta,
					'meta_keys'        => $meta_keys,
					'include_sessions' => ! empty( $input['include_sessions'] ),
				)
			),
		);
	}
}
