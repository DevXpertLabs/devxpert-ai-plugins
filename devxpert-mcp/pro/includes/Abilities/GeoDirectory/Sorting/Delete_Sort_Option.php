<?php
/**
 * Ability: geodirectory/delete-sort-option
 *
 * **Destructive**, but the mildest destructive ability in this suite: it
 * removes an entry from the "Sort by" dropdown. No listing data is touched and
 * the option can be recreated with manage-sort-option.
 *
 * D18 single-entity tier — `confirm_name` matching the option's current
 * `frontend_title`, looked up and compared at runtime.
 *
 * Two things the lookup has to get right:
 *
 *  - **Direction is part of identity.** A field sortable both ways has two
 *    rows with the same `htmlvar_name` and, often, near-identical titles. The
 *    guardrail therefore matches on the option's own id and reports the
 *    direction back, so deleting "Price, low to high" cannot silently remove
 *    "Price, high to low".
 *
 *  - **Deleting the default leaves the dropdown with no default.** Archives
 *    then fall back to GeoDirectory's built-in ordering, which is a visible
 *    front-end change the caller did not ask for. That case is refused unless
 *    acknowledged.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Sorting
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Sorting;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Sort_Option extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-sort-option',
			'slug_label'     => __( 'GeoDirectory Delete Sort Option (destructive)', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/delete-sort-option',
			'args'           => array(
				'label'               => __( 'Delete a GeoDirectory sort option (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Remove an entry from the "Sort by" dropdown on archive and search pages. Requires confirm_name matching the option\'s current frontend_title. No listing data is affected and the option can be recreated. Deleting the default sort option additionally requires confirm_default_removal, because archives then fall back to built-in ordering.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id'                      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Sort option id, from geodirectory/list-sort-options. Note that each direction has its own id.',
						),
						'confirm_name'            => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => "MUST equal the option's current frontend_title. Aborts otherwise.",
						),
						'post_type'               => array(
							'type'        => 'string',
							'description' => 'Listing type. Defaults to the site default.',
						),
						'confirm_default_removal' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required when deleting the option currently marked as the default sort.',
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
		if ( ! GeoDirectory_Guard::is_available() ) {
			return GeoDirectory_Guard::unavailable_envelope();
		}

		try {
			$id           = (int) ( $input['id'] ?? 0 );
			$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );

			if ( $id <= 0 || '' === $confirm_name ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive sort option id and a non-empty confirm_name are both required.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_delete_input',
				);
			}

			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			if ( ! GeoDirectory_Guard::ensure_admin_class( '\\GeoDir_Settings_Cpt_Sorting' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Settings_Cpt_Sorting' );
			}

			// Resolve through get_field(), which reads the actual row by id.
			// custom_sort_options() cannot be used here: it returns the
			// catalogue of sortable FIELDS, which carries no id at all, so a
			// lookup against it never matches and every delete was refused.
			$match = (array) GeoDirectory_Guard::normalize(
				\GeoDir_Settings_Cpt_Sorting::get_field( $id )
			);

			if ( empty( $match ) || (int) ( $match['id'] ?? 0 ) !== $id ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: sort option id, 2: listing post type */
						__( 'Guardrail lookup failed — no sort option with id %1$d exists for %2$s. Delete aborted.', 'devxpert-mcp' ),
						$id,
						$post_type
					),
					'error_code' => 'geodirectory_delete_guardrail_lookup_failed',
				);
			}

			// get_field() is not scoped by post type, so confirm the row really
			// belongs to the listing type the caller named.
			$row_post_type = (string) ( $match['post_type'] ?? '' );
			if ( '' !== $row_post_type && $row_post_type !== $post_type ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: sort option id, 2: its actual post type, 3: requested post type */
						__( 'Sort option %1$d belongs to %2$s, not %3$s. Delete aborted.', 'devxpert-mcp' ),
						$id,
						$row_post_type,
						$post_type
					),
					'error_code' => 'geodirectory_sort_option_wrong_post_type',
				);
			}

			$actual_title = (string) ( $match['frontend_title'] ?? '' );
			$direction    = strtolower( (string) ( $match['sort'] ?? 'asc' ) );
			$htmlvar_name = (string) ( $match['htmlvar_name'] ?? '' );
			$is_default   = ! empty( $match['is_default'] );

			if ( 0 !== strcasecmp( $actual_title, $confirm_name ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted confirm_name, 2: option id, 3: actual title, 4: sort direction */
						__( 'Guardrail mismatch: confirm_name %1$s does not match sort option %2$d\'s current title %3$s (%4$s). Delete aborted. Remember that each sort direction is a separate option — check you have the right id.', 'devxpert-mcp' ),
						$confirm_name,
						$id,
						$actual_title,
						$direction
					),
					'error_code' => 'geodirectory_delete_guardrail_mismatch',
				);
			}

			if ( $is_default && empty( $input['confirm_default_removal'] ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %s: the sort option title */
						__( '%s is the default sort option. Deleting it leaves archives with no default and they fall back to built-in ordering, which changes what visitors see. Set another option as the default first, or pass confirm_default_removal: true.', 'devxpert-mcp' ),
						$actual_title
					),
					'error_code' => 'geodirectory_default_sort_removal_unconfirmed',
				);
			}

			$result = \GeoDir_Settings_Cpt_Sorting::delete_custom_field( $id );

			if ( is_wp_error( $result ) ) {
				return array(
					'success'    => false,
					'message'    => $result->get_error_message(),
					'error_code' => (string) $result->get_error_code(),
				);
			}

			// delete_custom_field() returns 0 rather than an error when nothing
			// matched, so an unchecked caller would report a phantom success.
			if ( empty( $result ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: sort option id */
						__( 'GeoDirectory reported no rows removed for sort option %d. Nothing was deleted.', 'devxpert-mcp' ),
						$id
					),
					'error_code' => 'geodirectory_sort_option_not_deleted',
				);
			}

			if ( method_exists( '\\GeoDir_Settings_Cpt_Sorting', 'clear_sort_cache' ) ) {
				\GeoDir_Settings_Cpt_Sorting::clear_sort_cache( $post_type );
			}

			return array(
				'success' => true,
				'data'    => array(
					'action'         => 'deleted',
					'post_type'      => $post_type,
					'id'             => $id,
					'frontend_title' => $actual_title,
					'htmlvar_name'   => $htmlvar_name,
					'sort'           => $direction,
					'was_default'    => $is_default,
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
