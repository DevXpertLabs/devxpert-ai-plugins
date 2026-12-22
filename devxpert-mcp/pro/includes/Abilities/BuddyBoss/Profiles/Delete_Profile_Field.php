<?php
/**
 * Ability: buddyboss/delete-profile-field. Destructive tier.
 *
 * Deleting a profile field is not a schema change with a tidy migration path —
 * it is a bulk data deletion wearing one. Every member's answer to that field
 * goes with it, and on a community of a few thousand that is a few thousand rows
 * destroyed by a request whose parameters mention one field id.
 *
 * Hence the D20 second gate, `confirm_data_loss`, which maps onto BuddyBoss's
 * own `delete_data` parameter. The count of members who have answered is
 * resolved live and quoted in the refusal, because "delete the Favourite Colour
 * field" sounds harmless right up until somebody says that 812 people filled it
 * in.
 *
 * Keeping the answers is possible and is the default. With `confirm_data_loss`
 * absent the field is removed while its stored values remain in the database —
 * invisible, but recoverable by recreating the field.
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

final class Delete_Profile_Field extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-profile-field',
			'slug_label'     => __( 'BuddyBoss Delete Profile Field', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/delete-profile-field',
			'args'           => array(
				'label'               => __( 'Delete a profile field, optionally with every member\'s answer', 'devxpert-mcp' ),
				'description'         => __( 'DESTRUCTIVE. Removes a profile field from the community. confirm_name must match the field name exactly. By default the stored answers are LEFT in the database — the field disappears but its values survive and return if the field is recreated. Passing confirm_data_loss with the number of members who have answered additionally destroys every one of those answers, permanently. Get that number wrong and the refusal tells you the real one, which is the point: a field that sounds disposable often is not. To delete a whole field group use delete-profile-field-group, which is a larger operation again.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'field_id', 'confirm_name' ),
					'properties' => array(
						'field_id'          => array(
							'type'        => 'integer',
							'description' => 'The field to delete. See list-profile-fields.',
						),
						'confirm_name'      => array(
							'type'        => 'string',
							'description' => 'Must exactly match the field\'s current name.',
						),
						'confirm_data_loss' => array(
							'type'        => 'integer',
							'description' => 'Omit to keep members\' answers. Pass the exact number of members who have answered to destroy them too.',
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
			$field_id = (int) ( $input['field_id'] ?? 0 );

			if ( $field_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'field_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_field_id'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'xprofile/fields/' . $field_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw  = (array) $envelope['data'];
			$raw  = isset( $raw[0] ) ? (array) $raw[0] : $raw;
			$name = (string) ( $raw['name'] ?? '' );

			$answered = $this->answer_count( $field_id );

			$mismatch = BuddyBoss_Guard::confirm_match(
				(string) ( $input['confirm_name'] ?? '' ),
				$name,
				'confirm_name'
			);

			if ( null !== $mismatch ) {
				$mismatch['data'] = array(
					'field_id'         => $field_id,
					'actual_name'      => $name,
					'type'             => $raw['type'] ?? null,
					'members_answered' => $answered,
				);

				return $mismatch;
			}

			$delete_data = array_key_exists( 'confirm_data_loss', $input );

			if ( $delete_data ) {
				$submitted = (int) $input['confirm_data_loss'];

				if ( $submitted !== $answered ) {
					return BuddyBoss_Guard::failure(
						sprintf(
							/* translators: 1: submitted count, 2: real count, 3: field name */
							__( 'confirm_data_loss was %1$d but %2$d member(s) have answered "%3$s". Nothing was changed. Pass %2$d to destroy those answers, or omit confirm_data_loss entirely to remove the field while keeping them.', 'devxpert-mcp' ),
							$submitted,
							$answered,
							$name
						),
						'delete_guardrail_mismatch'
					);
				}
			}

			$result = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch(
					'DELETE',
					'xprofile/fields/' . $field_id,
					array( 'delete_data' => $delete_data )
				)
			);

			if ( empty( $result['success'] ) ) {
				return $result;
			}

			return BuddyBoss_Guard::success(
				array(
					'deleted'          => true,
					'field_id'         => $field_id,
					'name'             => $name,
					'data_destroyed'   => $delete_data,
					'answers_affected' => $delete_data ? $answered : 0,
					'note'             => $delete_data
						? __( 'The field and every member answer to it are gone permanently.', 'devxpert-mcp' )
						: sprintf(
							/* translators: %d: number of retained answers */
							__( 'The field is gone but %d stored answer(s) remain in the database. They are invisible now and would reappear if a field with the same id were recreated.', 'devxpert-mcp' ),
							$answered
						),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * How many members have a non-empty answer to this field.
	 *
	 * Counted straight from the xProfile data table. There is no REST route that
	 * answers "how many people filled this in", and the number is the entire
	 * basis of the second gate — a gate quoting an unknown quantity would be
	 * theatre.
	 *
	 * @param int $field_id Field id.
	 * @return int
	 */
	private function answer_count( int $field_id ): int {
		global $wpdb;

		if ( ! function_exists( 'buddypress' ) ) {
			return 0;
		}

		$bp = \buddypress();

		if ( empty( $bp->profile->table_name_data ) ) {
			return 0;
		}

		// The table name comes from BuddyBoss's own component registry, never
		// from input, and SQL has no placeholder for an identifier — only the
		// field id is user-supplied, and that IS prepared.
		$table = esc_sql( $bp->profile->table_name_data );

		$count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No REST route reports how many members answered a field, and this count gates a destructive write, so it must not be served from cache.
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier, escaped above; the only value is a placeholder.
				"SELECT COUNT(*) FROM {$table} WHERE field_id = %d AND value != ''",
				$field_id
			)
		);

		return (int) $count;
	}
}
