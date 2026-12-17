<?php
/**
 * Ability: buddyboss/delete-profile-field-group. Destructive tier.
 *
 * Separate from `delete-profile-field` on purpose, and the reason is the whole
 * justification for D20's "second gate must be differently named". A field
 * deletion destroys one answer per member; a group deletion destroys every field
 * inside it, and therefore every one of those answers, for everybody. The radius
 * is a multiple, not a variation, and a caller who has learned to satisfy
 * `confirm_data_loss` on a field should not be able to satisfy the same gate on
 * something an order of magnitude larger.
 *
 * So this gate is `confirm_field_count` — a different name asking a different
 * question, which cannot be answered by habit.
 *
 * The primary field group cannot be deleted at all. BuddyBoss stores the
 * member's name in group 1, and removing it would leave every profile on the
 * site without one. That is refused here rather than left to fail somewhere
 * further down.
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

final class Delete_Profile_Field_Group extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-profile-field-group',
			'slug_label'     => __( 'BuddyBoss Delete Profile Field Group', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/delete-profile-field-group',
			'args'           => array(
				'label'               => __( 'Delete a profile field group and every field in it', 'devxpert-pro' ),
				'description'         => __( 'DESTRUCTIVE AND PERMANENT. Deletes a profile field group together with every field inside it, and every member\'s answer to every one of those fields. This is a much larger operation than delete-profile-field, which is why it asks a different question: confirm_field_count must equal the number of fields in the group, and confirm_name must match its name. The primary field group cannot be deleted — it holds the member name that every profile on the site depends on. Call list-profile-fields first to see what the group contains.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'group_id', 'confirm_name', 'confirm_field_count' ),
					'properties' => array(
						'group_id'            => array(
							'type'        => 'integer',
							'description' => 'The field group to delete.',
						),
						'confirm_name'        => array(
							'type'        => 'string',
							'description' => 'Must exactly match the group\'s current name.',
						),
						'confirm_field_count' => array(
							'type'        => 'integer',
							'description' => 'Must equal the number of fields in the group. Deliberately a different question from delete-profile-field\'s confirm_data_loss, because this destroys far more.',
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
						'sub_group' => 'profiles-destructive',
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
			$group_id = (int) ( $input['group_id'] ?? 0 );

			if ( $group_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'group_id is required.', 'devxpert-pro' ),
					'devxpert_missing_group_id'
				);
			}

			// Refused before anything else. Group 1 carries the name fields every
			// profile on the site renders from; deleting it breaks member display
			// everywhere at once, and no confirmation should be able to authorize
			// that through an API.
			if ( 1 === $group_id ) {
				return BuddyBoss_Guard::failure(
					__( 'The primary field group cannot be deleted. It holds the name fields that every profile on this site depends on, and removing it would leave all members without a display name. Delete individual fields inside it instead, if that is really what you want.', 'devxpert-pro' ),
					'devxpert_primary_group_protected'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch(
					'GET',
					'xprofile/groups',
					array(
						'profile_group_id' => $group_id,
						'fetch_fields'     => true,
					)
				)
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$name        = (string) ( $raw['name'] ?? '' );
			$fields      = (array) ( $raw['fields'] ?? array() );
			$field_count = count( $fields );

			$mismatch = BuddyBoss_Guard::confirm_match(
				(string) ( $input['confirm_name'] ?? '' ),
				$name,
				'confirm_name'
			);

			if ( null !== $mismatch ) {
				$mismatch['data'] = array(
					'group_id'    => $group_id,
					'actual_name' => $name,
					'field_count' => $field_count,
					'field_names' => $this->field_names( $fields ),
				);

				return $mismatch;
			}

			$submitted = array_key_exists( 'confirm_field_count', $input )
				? (int) $input['confirm_field_count']
				: -1;

			if ( $submitted !== $field_count ) {
				$submitted_text = -1 === $submitted
					? __( 'not provided', 'devxpert-pro' )
					: (string) $submitted;

				return BuddyBoss_Guard::failure(
					sprintf(
						/* translators: 1: what was submitted, 2: real count, 3: group name, 4: field names */
						__( 'confirm_field_count was %1$s but "%3$s" contains %2$d field(s): %4$s. Every one of them, and every member answer to them, would be destroyed. Nothing was changed.', 'devxpert-pro' ),
						$submitted_text,
						$field_count,
						$name,
						implode( ', ', $this->field_names( $fields ) )
					),
					'delete_guardrail_mismatch'
				);
			}

			$result = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'DELETE', 'xprofile/groups/' . $group_id )
			);

			if ( empty( $result['success'] ) ) {
				return $result;
			}

			return BuddyBoss_Guard::success(
				array(
					'deleted'        => true,
					'group_id'       => $group_id,
					'name'           => $name,
					'fields_deleted' => $field_count,
					'field_names'    => $this->field_names( $fields ),
					'note'           => __( 'The group, its fields and every answer to them are gone. This cannot be undone.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Names of the fields about to be destroyed.
	 *
	 * Listed rather than counted in the refusal, because a caller recognising
	 * one field they did not expect is what stops the deletion.
	 *
	 * @param array<int, mixed> $fields Raw field records.
	 * @return array<int, string>
	 */
	private function field_names( array $fields ): array {
		$names = array();

		foreach ( $fields as $field ) {
			$field = (array) $field;
			if ( ! empty( $field['name'] ) ) {
				$names[] = (string) $field['name'];
			}
		}

		return $names;
	}
}
