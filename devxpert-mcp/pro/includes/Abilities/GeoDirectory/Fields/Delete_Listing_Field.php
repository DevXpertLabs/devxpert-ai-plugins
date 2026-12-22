<?php
/**
 * Ability: geodirectory/delete-listing-field
 *
 * **Destructive, and the most destructive ability in this suite.** Deleting a
 * custom field does not just remove it from the add-listing form — it DROPS
 * the corresponding column from `wp_geodir_{cpt}_detail`, discarding that
 * field's value for every listing of that type at once. There is no trash and
 * no undo.
 *
 * D18 single-entity tier (`confirm_name` matching the field's `htmlvar_name`),
 * plus a deliberate second gate: because the blast radius is every listing
 * rather than one record, the caller must also pass `confirm_data_loss`. The
 * `confirm_name` guard alone proves the caller identified the right field; it
 * does not prove they understood that the data goes with it.
 *
 * Deactivating (`is_active: false` via manage-listing-field) hides a field
 * while keeping its data, and is almost always what someone actually wants.
 * The error path says so.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Fields
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Fields;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Listing_Field extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-listing-field',
			'slug_label'     => __( 'GeoDirectory Delete Listing Field (destructive)', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/delete-listing-field',
			'args'           => array(
				'label'               => __( 'Delete a GeoDirectory listing field (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete a custom field from a listing type. THIS DROPS THE DATABASE COLUMN and discards that field\'s value for every listing of this type — it is not recoverable. Requires confirm_name matching the field\'s htmlvar_name AND confirm_data_loss. To simply hide a field while keeping its data, use manage-listing-field with is_active: false instead.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name', 'confirm_data_loss' ),
					'properties' => array(
						'id'                => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Custom field id, from geodirectory/list-listing-fields.',
						),
						'confirm_name'      => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => "MUST equal the field's current htmlvar_name. Aborts otherwise.",
						),
						'confirm_data_loss' => array(
							'type'        => 'boolean',
							'description' => 'MUST be true. Acknowledges that this field\'s stored value is destroyed for every listing of this type.',
						),
						'post_type'         => array(
							'type'        => 'string',
							'description' => 'Listing type. Defaults to the site default.',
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
						'sub_group' => 'page-building-destructive',
						'tab_group' => GeoDirectory_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = GeoDirectory_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$id           = (int) ( $input['id'] ?? 0 );
			$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );

			if ( $id <= 0 || '' === $confirm_name ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive field id and a non-empty confirm_name are both required.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_delete_input',
				);
			}

			if ( empty( $input['confirm_data_loss'] ) ) {
				return array(
					'success'    => false,
					'message'    => __( 'confirm_data_loss must be true. Deleting this field drops its database column and discards the stored value for every listing of this type. If you only want to hide the field, call geodirectory/manage-listing-field with is_active: false instead.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_data_loss_unconfirmed',
				);
			}

			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			if ( ! GeoDirectory_Guard::ensure_admin_class( '\\GeoDir_Settings_Cpt_Cf' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Settings_Cpt_Cf' );
			}

			// Read the field back through the REST schema route so the guardrail
			// compares against the same source list-listing-fields reports.
			$lookup = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest(
					'GET',
					GeoDirectory_Guard::post_type_rest_base( $post_type ) . '/fields/' . $id,
					array()
				)
			);

			if ( empty( $lookup['success'] ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: field id, 2: listing post type */
						__( 'Guardrail lookup failed — could not read field %1$d for %2$s. Delete aborted.', 'devxpert-mcp' ),
						$id,
						$post_type
					),
					'error_code' => 'geodirectory_delete_guardrail_lookup_failed',
				);
			}

			$row         = (array) ( $lookup['data'] ?? array() );
			$actual_name = (string) ( $row['name'] ?? $row['htmlvar_name'] ?? '' );

			if ( '' === $actual_name ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: field id */
						__( 'Guardrail lookup returned no htmlvar_name for field %d. Delete aborted.', 'devxpert-mcp' ),
						$id
					),
					'error_code' => 'geodirectory_delete_guardrail_lookup_failed',
				);
			}

			if ( 0 !== strcasecmp( $actual_name, $confirm_name ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted confirm_name, 2: field id, 3: actual htmlvar_name */
						__( 'Guardrail mismatch: confirm_name %1$s does not match field %2$d\'s current htmlvar_name %3$s. Delete aborted.', 'devxpert-mcp' ),
						$confirm_name,
						$id,
						$actual_name
					),
					'error_code' => 'geodirectory_delete_guardrail_mismatch',
				);
			}

			$result = \GeoDir_Settings_Cpt_Cf::delete_custom_field( $id );

			if ( is_wp_error( $result ) ) {
				return array(
					'success'    => false,
					'message'    => $result->get_error_message(),
					'error_code' => (string) $result->get_error_code(),
				);
			}

			return array(
				'success' => true,
				'data'    => array(
					'action'       => 'deleted',
					'post_type'    => $post_type,
					'id'           => $id,
					'htmlvar_name' => $actual_name,
					'note'         => __( 'The database column was dropped along with any matching sort option. This cannot be undone.', 'devxpert-mcp' ),
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
