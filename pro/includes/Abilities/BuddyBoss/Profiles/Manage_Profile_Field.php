<?php
/**
 * Ability: buddyboss/manage-profile-field
 *
 * Create and update xProfile fields and field groups.
 *
 * Both live here because they are the same operation at two levels of the same
 * tree, and splitting them would mean two abilities whose parameters differ by
 * one id. Their DELETIONS are split, though — into two separate destructive
 * abilities — because their blast radii genuinely differ: removing a field wipes
 * one answer from every member, while removing a group wipes every field inside
 * it from every member.
 *
 * `type` cannot be changed after creation, and this refuses to pretend
 * otherwise. BuddyBoss accepts a differing type on update and ignores it,
 * leaving the caller believing a text field is now a dropdown while existing
 * answers remain in the old format. A field whose type must change has to be
 * created afresh.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Profiles
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Profiles;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Profile_Field extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-profile-field',
			'slug_label'     => __( 'BuddyBoss Manage Profile Field', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-profile-field',
			'args'           => array(
				'label'               => __( 'Create or update a profile field or field group', 'devxpert-pro' ),
				'description'         => __( 'Creates and updates xProfile fields and the groups that contain them. Use target=field with group_id to add a field, or target=group to add a group. A field\'s type CANNOT be changed after it is created — BuddyBoss quietly ignores a differing type on update, so this refuses it rather than let you believe a text field became a dropdown while the stored answers stayed in the old format; create a new field instead. Fields with options (selectbox, radio, checkbox, multiselectbox) need the options array. Deleting is handled by delete-profile-field and delete-profile-field-group, which are separate because their consequences differ.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action', 'target' ),
					'properties' => array(
						'action'      => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'What to do.',
						),
						'target'      => array(
							'type'        => 'string',
							'enum'        => array( 'field', 'group' ),
							'description' => 'Whether this is a field or a field group.',
						),
						'field_id'    => array(
							'type'        => 'integer',
							'description' => 'Required to update a field.',
						),
						'group_id'    => array(
							'type'        => 'integer',
							'description' => 'Which field group a field belongs to (required to create a field), or the group to update.',
						),
						'name'        => array(
							'type'        => 'string',
							'description' => 'The field or group name.',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'Help text shown under the field.',
						),
						'type'        => array(
							'type'        => 'string',
							'enum'        => array( 'textbox', 'textarea', 'selectbox', 'multiselectbox', 'radio', 'checkbox', 'datebox', 'url', 'telephone', 'number' ),
							'description' => 'Field type. Settable only on create — it cannot be changed later.',
						),
						'is_required' => array(
							'type'        => 'boolean',
							'description' => 'Whether members must answer.',
						),
						'options'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'The permitted choices, for selectbox, multiselectbox, radio and checkbox.',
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
						'sub_group' => 'profiles',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'xprofile' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$action = (string) ( $input['action'] ?? '' );
			$target = (string) ( $input['target'] ?? '' );

			if ( ! in_array( $action, array( 'create', 'update' ), true ) || ! in_array( $target, array( 'field', 'group' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be create or update, and target must be field or group.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			return 'group' === $target
				? $this->handle_group( $action, $input )
				: $this->handle_field( $action, $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Create or update a field group.
	 *
	 * @param string               $action create|update.
	 * @param array<string, mixed> $input  Ability input.
	 * @return array<string, mixed>
	 */
	private function handle_group( string $action, array $input ): array {
		$params = array();

		foreach ( array( 'name', 'description' ) as $key ) {
			$value = (string) ( $input[ $key ] ?? '' );
			if ( '' !== $value ) {
				$params[ $key ] = $value;
			}
		}

		if ( 'create' === $action ) {
			if ( '' === (string) ( $input['name'] ?? '' ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Creating a field group needs a name.', 'devxpert-pro' ),
					'devxpert_missing_name'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'POST', 'xprofile/groups', $params )
			);
		} else {
			$group_id = (int) ( $input['group_id'] ?? 0 );

			if ( $group_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'Updating a field group needs group_id.', 'devxpert-pro' ),
					'devxpert_missing_group_id'
				);
			}

			if ( empty( $params ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Nothing to update — pass name or description.', 'devxpert-pro' ),
					'devxpert_nothing_to_update'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'PUT', 'xprofile/groups/' . $group_id, $params )
			);
		}

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return BuddyBoss_Guard::success(
			array(
				'action' => $action,
				'target' => 'group',
				'group'  => array(
					'id'   => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'name' => $raw['name'] ?? null,
				),
			)
		);
	}

	/**
	 * Create or update a field.
	 *
	 * @param string               $action create|update.
	 * @param array<string, mixed> $input  Ability input.
	 * @return array<string, mixed>
	 */
	private function handle_field( string $action, array $input ): array {
		$params = array();

		foreach ( array( 'name', 'description' ) as $key ) {
			$value = (string) ( $input[ $key ] ?? '' );
			if ( '' !== $value ) {
				$params[ $key ] = $value;
			}
		}

		if ( array_key_exists( 'is_required', $input ) ) {
			$params['required'] = (bool) $input['is_required'];
		}

		if ( ! empty( $input['options'] ) ) {
			$params['options'] = array_values( array_map( 'strval', (array) $input['options'] ) );
		}

		if ( 'create' === $action ) {
			$group_id = (int) ( $input['group_id'] ?? 0 );
			$type     = (string) ( $input['type'] ?? '' );

			if ( $group_id <= 0 || '' === (string) ( $input['name'] ?? '' ) || '' === $type ) {
				return BuddyBoss_Guard::failure(
					__( 'Creating a field needs group_id, name and type. Use list-profile-fields for the group ids.', 'devxpert-pro' ),
					'devxpert_missing_parameters'
				);
			}

			$params['group_id'] = $group_id;
			$params['type']     = $type;

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'POST', 'xprofile/fields', $params )
			);
		} else {
			$field_id = (int) ( $input['field_id'] ?? 0 );

			if ( $field_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'Updating a field needs field_id.', 'devxpert-pro' ),
					'devxpert_missing_field_id'
				);
			}

			// Refused rather than passed through. BuddyBoss accepts a changed
			// type and ignores it, so letting it through would report success for
			// a change that never happened and leave stored answers in the old
			// format under a field the caller believes is a different shape.
			if ( ! empty( $input['type'] ) ) {
				$current = $this->field_type( $field_id );

				if ( null !== $current && (string) $input['type'] !== $current ) {
					return BuddyBoss_Guard::failure(
						sprintf(
							/* translators: 1: field id, 2: current type, 3: requested type */
							__( 'Field %1$d is of type %2$s and its type cannot be changed to %3$s. BuddyBoss ignores a changed type on update rather than rejecting it, so this would appear to succeed while the field and every stored answer stayed as they were. Create a new field of the type you need, migrate the values with manage-profile-data, then delete the old one.', 'devxpert-pro' ),
							$field_id,
							$current,
							(string) $input['type']
						),
						'devxpert_field_type_immutable'
					);
				}
			}

			if ( ! empty( $input['group_id'] ) ) {
				$params['group_id'] = (int) $input['group_id'];
			}

			if ( empty( $params ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Nothing to update — pass name, description, is_required, options or group_id.', 'devxpert-pro' ),
					'devxpert_nothing_to_update'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'PUT', 'xprofile/fields/' . $field_id, $params )
			);
		}

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return BuddyBoss_Guard::success(
			array(
				'action' => $action,
				'target' => 'field',
				'field'  => array(
					'id'          => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'name'        => $raw['name'] ?? null,
					'type'        => $raw['type'] ?? null,
					'group_id'    => isset( $raw['group_id'] ) ? (int) $raw['group_id'] : null,
					'is_required' => ! empty( $raw['is_required'] ),
				),
			)
		);
	}

	/**
	 * The current type of one field.
	 *
	 * @param int $field_id Field id.
	 * @return string|null
	 */
	private function field_type( int $field_id ): ?string {
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'GET', 'xprofile/fields/' . $field_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return null;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return isset( $raw['type'] ) ? (string) $raw['type'] : null;
	}
}
