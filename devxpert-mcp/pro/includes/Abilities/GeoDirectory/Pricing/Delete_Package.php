<?php
/**
 * Ability: geodirectory/delete-package
 *
 * **Requires the Pricing Manager add-on. Destructive.**
 *
 * D18 single-entity tier — `confirm_name` matching the package's current name.
 *
 * **Listings on the deleted package are orphaned, not deleted.** Each listing
 * stores its `package_id` as a plain integer column on its detail row, with no
 * foreign key. Deleting the package leaves those listings pointing at an id
 * that resolves to nothing, which affects what fields they expose and how
 * renewal behaves. The count is reported before the delete so the caller sees
 * the blast radius, and the operation is refused when listings are attached
 * unless explicitly acknowledged.
 *
 * `GeoDir_Pricing_Package::delete()` **silently refuses to delete a package
 * marked `is_default`** — it returns without error. That would read as success,
 * so the default case is caught here first and reported properly.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Pricing
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Pricing;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Package extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-package',
			'slug_label'     => __( 'GeoDirectory Delete Pricing Package (destructive)', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/delete-package',
			'args'           => array(
				'label'               => __( 'Delete a GeoDirectory pricing package (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete a pricing package and its settings. Requires the Pricing Manager add-on and confirm_name matching the package name. Listings on the package are NOT deleted but are left pointing at a package that no longer exists, so that case requires confirm_orphan_listings. The default package cannot be deleted — set another as default first.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'package_id', 'confirm_name' ),
					'properties' => array(
						'package_id'              => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Package id, from geodirectory/list-packages.',
						),
						'confirm_name'            => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the package's current name. Aborts otherwise.",
						),
						'confirm_orphan_listings' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required when listings are still assigned to this package.',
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
						'sub_group' => 'pricing-destructive',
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

		if ( ! GeoDirectory_Guard::has_pricing() ) {
			return GeoDirectory_Guard::addon_required_envelope( 'Pricing Manager' );
		}

		try {
			if ( ! class_exists( '\\GeoDir_Pricing_Package' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Pricing_Package' );
			}

			$package_id   = (int) ( $input['package_id'] ?? 0 );
			$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );

			if ( $package_id <= 0 || '' === $confirm_name ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive package_id and a non-empty confirm_name are both required.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_delete_input',
				);
			}

			$package = (array) GeoDirectory_Guard::normalize( \GeoDir_Pricing_Package::get_package( $package_id ) );

			$actual_name = (string) ( $package['name'] ?? '' );
			if ( '' === $actual_name ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: package id */
						__( 'Guardrail lookup failed — no pricing package with id %d exists. Delete aborted.', 'devxpert-mcp' ),
						$package_id
					),
					'error_code' => 'geodirectory_delete_guardrail_lookup_failed',
				);
			}

			if ( 0 !== strcasecmp( $actual_name, $confirm_name ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted confirm_name, 2: package id, 3: actual package name */
						__( 'Guardrail mismatch: confirm_name %1$s does not match package %2$d\'s current name %3$s. Delete aborted.', 'devxpert-mcp' ),
						$confirm_name,
						$package_id,
						$actual_name
					),
					'error_code' => 'geodirectory_delete_guardrail_mismatch',
				);
			}

			// Pricing Manager refuses to delete the default package but returns
			// without an error, which would otherwise read as success.
			if ( ! empty( $package['is_default'] ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %s: package name */
						__( '%s is the default package and cannot be deleted. Make another package the default with geodirectory/manage-package (action=set_default) first.', 'devxpert-mcp' ),
						$actual_name
					),
					'error_code' => 'geodirectory_default_package_undeletable',
				);
			}

			$post_type = (string) ( $package['post_type'] ?? '' );
			$attached  = $this->count_listings( $package_id, $post_type );

			if ( null !== $attached && $attached > 0 && empty( $input['confirm_orphan_listings'] ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: number of listings, 2: package name */
						__( '%1$d listing(s) are still on package %2$s. Deleting it leaves them pointing at a package that no longer exists, which changes which fields they expose and how renewal behaves. Move them to another package first, or pass confirm_orphan_listings: true.', 'devxpert-mcp' ),
						$attached,
						$actual_name
					),
					'error_code' => 'geodirectory_package_has_listings',
				);
			}

			$result = \GeoDir_Pricing_Package::delete( $package_id );

			if ( is_wp_error( $result ) ) {
				return array(
					'success'    => false,
					'message'    => $result->get_error_message(),
					'error_code' => (string) $result->get_error_code(),
				);
			}

			$data = array(
				'action'     => 'deleted',
				'package_id' => $package_id,
				'name'       => $actual_name,
				'post_type'  => $post_type,
			);

			if ( null !== $attached ) {
				$data['orphaned_listings'] = $attached;
			}

			return array(
				'success' => true,
				'data'    => $data,
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Count listings still assigned to a package.
	 *
	 * Best-effort: returns null when the count cannot be established, so the
	 * caller is not shown a misleading zero.
	 *
	 * @param int    $package_id Package id.
	 * @param string $post_type  Listing type the package belongs to.
	 * @return int|null
	 */
	private function count_listings( int $package_id, string $post_type ): ?int {
		$types = GeoDirectory_Guard::is_post_type( $post_type )
			? array( $post_type )
			: GeoDirectory_Guard::post_types();

		if ( empty( $types ) ) {
			return null;
		}

		$total = 0;
		foreach ( $types as $type ) {
			$query  = new \WP_Query(
				array(
					'post_type'              => $type,
					'post_status'            => 'any',
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'gd_location'            => false,
					'meta_query'             => array(
						array(
							'key'     => 'package_id',
							'value'   => $package_id,
							'compare' => '=',
							'type'    => 'NUMERIC',
						),
					),
				)
			);
			$total += (int) $query->found_posts;
		}

		return $total;
	}
}
