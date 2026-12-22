<?php
/**
 * Ability: buddyboss/get-member
 *
 * One member in full: the core record plus their profile field values.
 *
 * Profile data is fetched separately because BuddyBoss keeps it in xProfile,
 * not on the member record — and it is the half an operator usually wants.
 * When the xProfile component is off the member still returns, with the
 * profile section reporting why it is absent rather than silently omitting it.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Members
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Members;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Member extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-member',
			'slug_label'     => __( 'BuddyBoss Get Member', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-member',
			'args'           => array(
				'label'               => __( 'Get one BuddyBoss member', 'devxpert-mcp' ),
				'description'         => __( 'Fetch a single member by id: their name, login, registration date, last activity and avatar, plus their profile field values from xProfile. Profile fields are returned only when the Profile Fields component is active; if it is off the member record still comes back and the profile section says so. Use list-members to find an id.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user_id' ),
					'properties' => array(
						'user_id'         => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The member id. See list-members.',
						),
						'include_profile' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Include xProfile field values.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'data'    => array( 'type' => 'object' ),
					),
				),
				'meta'                => array(
					'devxpert' => array(
						'sub_group' => 'members',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'members' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$user_id = (int) ( $input['user_id'] ?? 0 );

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'members/' . $user_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$member = $envelope['data'];
			$member = is_array( $member ) && isset( $member[0] ) ? $member[0] : $member;

			$data = array( 'member' => $member );

			if ( $input['include_profile'] ?? true ) {
				// xProfile is a separate component and a separate controller, so
				// its absence must not take the member record down with it.
				if ( ! BuddyBoss_Guard::component_active( 'xprofile' ) ) {
					$data['profile'] = array(
						'available' => false,
						'reason'    => BuddyBoss_Guard::component_inactive_envelope( 'xprofile' )['message'],
					);
				} else {
					$profile = BuddyBoss_Guard::to_envelope(
						BuddyBoss_Guard::dispatch(
							'GET',
							'xprofile/fields',
							array(
								'user_id'          => $user_id,
								'fetch_field_data' => true,
							)
						)
					);

					$data['profile'] = array(
						'available' => ! empty( $profile['success'] ),
						'fields'    => ! empty( $profile['success'] ) ? $this->trim_fields( (array) $profile['data'] ) : null,
						'reason'    => empty( $profile['success'] ) ? ( $profile['message'] ?? null ) : null,
					);
				}
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Reduce xProfile field records to what an agent can act on.
	 *
	 * BuddyBoss returns each field with a `_links` block, a rendered-HTML copy
	 * of every value, and a nested `data` envelope — and the member record it
	 * sits beside ALREADY carries the values inline. Passing all of that
	 * through would make a single member cost several kilobytes of mostly
	 * duplicated text.
	 *
	 * What survives is the half the inline copy lacks and a write needs: the
	 * field id to address, its type, whether it is required, and the options a
	 * value must be chosen from.
	 *
	 * @param array<int, mixed> $fields Raw field records.
	 * @return array<int, array<string, mixed>>
	 */
	private function trim_fields( array $fields ): array {
		$rows = array();

		foreach ( $fields as $field ) {
			$field = (array) $field;

			$options = array();
			foreach ( (array) ( $field['options'] ?? array() ) as $option ) {
				$option = (array) $option;
				if ( isset( $option['name'] ) ) {
					$options[] = (string) $option['name'];
				}
			}

			$rows[] = array(
				'id'          => isset( $field['id'] ) ? (int) $field['id'] : null,
				'group_id'    => isset( $field['group_id'] ) ? (int) $field['group_id'] : null,
				'name'        => $field['name'] ?? null,
				'type'        => $field['type'] ?? null,
				'is_required' => ! empty( $field['is_required'] ),
				'options'     => $options,
				// The raw value only — the rendered copy is the same string
				// wrapped in markup, and the caller writing it back needs raw.
				'value'       => $field['data']['value']['raw'] ?? null,
			);
		}

		return $rows;
	}
}
