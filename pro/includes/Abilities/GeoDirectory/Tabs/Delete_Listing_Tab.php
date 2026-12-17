<?php
/**
 * Ability: geodirectory/delete-listing-tab
 *
 * **Destructive.** Removes a tab from a listing type's single-page layout.
 * D18 single-entity tier: requires `confirm_name` matching the tab's current
 * name, looked up and compared at runtime.
 *
 * `GeoDir_Settings_Cpt_Tabs::delete_tab()` **cascades to child tabs**. Deleting
 * a top-level tab silently takes its children with it, so this ability counts
 * the children first, refuses when there are any unless `include_children` is
 * set, and reports how many went.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Tabs
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Tabs;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Listing_Tab extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-listing-tab',
			'slug_label'     => __( 'GeoDirectory Delete Listing Tab (destructive)', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/delete-listing-tab',
			'args'           => array(
				'label'               => __( 'Delete a GeoDirectory listing tab (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Permanently remove a tab from a listing type\'s single-page layout. Requires `confirm_name` matching the tab\'s current name. Deleting a parent tab also deletes its child tabs, so that case additionally requires include_children.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id'               => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Tab id, from geodirectory/list-listing-tabs.',
						),
						'confirm_name'     => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => "MUST equal the tab's current tab_name. Aborts otherwise.",
						),
						'post_type'        => array(
							'type'        => 'string',
							'description' => 'Listing type. Defaults to the site default.',
						),
						'include_children' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required to delete a tab that has child tabs, because the delete cascades to them.',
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
					'message'    => __( 'A positive tab id and a non-empty confirm_name are both required.', 'devxpert-pro' ),
					'error_code' => 'geodirectory_invalid_delete_input',
				);
			}

			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			if ( ! GeoDirectory_Guard::ensure_admin_class( '\\GeoDir_Settings_Cpt_Tabs' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Settings_Cpt_Tabs' );
			}

			$rows = (array) GeoDirectory_Guard::normalize(
				\GeoDir_Settings_Cpt_Tabs::get_tabs_fields( $post_type, 'post' )
			);

			$actual_name = '';
			$children    = 0;
			foreach ( $rows as $row ) {
				$row = (array) $row;
				if ( (int) ( $row['id'] ?? 0 ) === $id ) {
					$actual_name = (string) ( $row['tab_name'] ?? '' );
				}
				if ( (int) ( $row['tab_parent'] ?? 0 ) === $id ) {
					++$children;
				}
			}

			if ( '' === $actual_name ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: tab id, 2: listing post type */
						__( 'Guardrail lookup failed — no tab with id %1$d exists for %2$s. Delete aborted.', 'devxpert-pro' ),
						$id,
						$post_type
					),
					'error_code' => 'geodirectory_delete_guardrail_lookup_failed',
				);
			}

			if ( 0 !== strcasecmp( $actual_name, $confirm_name ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted confirm_name, 2: tab id, 3: actual tab name */
						__( 'Guardrail mismatch: confirm_name %1$s does not match tab %2$d\'s current name %3$s. Delete aborted.', 'devxpert-pro' ),
						$confirm_name,
						$id,
						$actual_name
					),
					'error_code' => 'geodirectory_delete_guardrail_mismatch',
				);
			}

			if ( $children > 0 && empty( $input['include_children'] ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: actual tab name, 2: number of child tabs */
						__( 'Tab %1$s has %2$d child tab(s), and deleting it deletes them too. Pass include_children: true to confirm, or move the children to another parent first.', 'devxpert-pro' ),
						$actual_name,
						$children
					),
					'error_code' => 'geodirectory_tab_has_children',
				);
			}

			$result = \GeoDir_Settings_Cpt_Tabs::delete_tab( $id, $post_type );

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
					'action'           => 'deleted',
					'post_type'        => $post_type,
					'id'               => $id,
					'tab_name'         => $actual_name,
					'children_deleted' => $children,
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
