<?php
/**
 * Ability: buddyboss/manage-profile-data
 *
 * Write and clear one member's answers to profile fields.
 *
 * Addresses a value by (field_id, user_id), which is how BuddyBoss stores it.
 * The field id comes from `list-profile-fields`, which also reports the field's
 * type and permitted options — both needed, because a value that does not match
 * the field type is accepted by the route and then renders as nothing.
 *
 * Clearing is offered here rather than in a separate destructive ability. Wiping
 * one person's answer to one field is recoverable in the way that matters: the
 * field still exists, every other member's answer is untouched, and the value
 * can be typed back. That is a different operation from deleting the field
 * itself, which destroys the same answer for everybody at once and lives in
 * `delete-profile-field` behind a gate.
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

final class Manage_Profile_Data extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-profile-data',
			'slug_label'     => __( 'BuddyBoss Manage Profile Data', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-profile-data',
			'args'           => array(
				'label'               => __( 'Set or clear a member\'s profile field answers', 'devxpert-mcp' ),
				'description'         => __( 'Writes one member\'s answers to profile fields, or clears them. Call list-profile-fields first for the field ids and, just as importantly, their types and permitted options: a value that does not match the field type is accepted without complaint and then displays as nothing. Pass several fields at once with the values array. action=clear empties an answer for this member only — the field itself and everyone else\'s answers are untouched; deleting a field for the whole community is delete-profile-field.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action', 'user_id' ),
					'properties' => array(
						'action'    => array(
							'type'        => 'string',
							'enum'        => array( 'set', 'clear' ),
							'description' => 'set writes values; clear empties them for this member.',
						),
						'user_id'   => array(
							'type'        => 'integer',
							'description' => 'Whose profile to write. See list-members.',
						),
						'values'    => array(
							'type'        => 'array',
							'description' => 'set: a list of {field_id, value} pairs. value may be a string or an array for multi-value fields.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'field_id' => array( 'type' => 'integer' ),
									'value'    => array(),
								),
							),
						),
						'field_ids' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'clear: which fields to empty for this member.',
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
			$action  = (string) ( $input['action'] ?? '' );
			$user_id = (int) ( $input['user_id'] ?? 0 );

			if ( ! in_array( $action, array( 'set', 'clear' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be set or clear.', 'devxpert-mcp' ),
					'devxpert_invalid_action'
				);
			}

			if ( $user_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'user_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_user_id'
				);
			}

			$results = array();
			$failed  = array();

			if ( 'set' === $action ) {
				$values = (array) ( $input['values'] ?? array() );

				if ( empty( $values ) ) {
					return BuddyBoss_Guard::failure(
						__( 'set needs a values array of {field_id, value} pairs.', 'devxpert-mcp' ),
						'devxpert_missing_values'
					);
				}

				foreach ( $values as $entry ) {
					$entry    = (array) $entry;
					$field_id = (int) ( $entry['field_id'] ?? 0 );

					if ( $field_id <= 0 ) {
						$failed[] = array(
							'field_id' => $field_id,
							'reason'   => __( 'field_id missing or not a positive integer.', 'devxpert-mcp' ),
						);
						continue;
					}

					$envelope = BuddyBoss_Guard::to_envelope(
						BuddyBoss_Guard::dispatch(
							'POST',
							'xprofile/' . $field_id . '/data/' . $user_id,
							array( 'value' => $entry['value'] ?? '' )
						)
					);

					if ( empty( $envelope['success'] ) ) {
						$failed[] = array(
							'field_id' => $field_id,
							'reason'   => $envelope['message'] ?? null,
						);
						continue;
					}

					$results[] = $field_id;
				}
			} else {
				$field_ids = array_values( array_map( 'intval', (array) ( $input['field_ids'] ?? array() ) ) );

				if ( empty( $field_ids ) ) {
					return BuddyBoss_Guard::failure(
						__( 'clear needs field_ids.', 'devxpert-mcp' ),
						'devxpert_missing_field_ids'
					);
				}

				foreach ( $field_ids as $field_id ) {
					$envelope = BuddyBoss_Guard::to_envelope(
						BuddyBoss_Guard::dispatch( 'DELETE', 'xprofile/' . $field_id . '/data/' . $user_id )
					);

					if ( empty( $envelope['success'] ) ) {
						$failed[] = array(
							'field_id' => $field_id,
							'reason'   => $envelope['message'] ?? null,
						);
						continue;
					}

					$results[] = $field_id;
				}
			}

			// Partial success is reported as such rather than as a flat failure:
			// with several fields in one call, "some worked" is the common case
			// and the caller needs to know precisely which.
			return BuddyBoss_Guard::success(
				array(
					'action'    => $action,
					'user_id'   => $user_id,
					'succeeded' => $results,
					'failed'    => $failed,
					'note'      => empty( $failed )
						? null
						: __( 'Some fields were not written. A value whose shape does not match the field type is the usual cause — check the type and options with list-profile-fields.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
