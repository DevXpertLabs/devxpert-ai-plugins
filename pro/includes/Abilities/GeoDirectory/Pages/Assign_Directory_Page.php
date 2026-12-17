<?php
/**
 * Ability: geodirectory/assign-directory-page
 *
 * Points a GeoDirectory role (Add Listing, Search, Details, Archive…) at a
 * different WordPress page. This is how a custom-built page becomes the live
 * one: create the page with the blocks from list-display-blocks, then assign it
 * here.
 *
 * Not REST-exposed — the ids live in the serialized `geodir_settings` option
 * and are written with `geodir_update_option()`.
 *
 * **Site-wide vs per-listing-type.** Four roles (add, details, archive,
 * archive_item) can be overridden per listing type, stored separately under
 * `geodir_settings['post_types'][{cpt}]`. On a site that uses an override,
 * changing only the site-wide value has no visible effect at all — the
 * override still wins. This ability writes whichever level the caller asks for
 * and reports the effective result, so that failure mode is visible rather
 * than mysterious.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Pages
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Pages;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Assign_Directory_Page extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'assign-directory-page',
			'slug_label'     => __( 'GeoDirectory Assign Directory Page', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/assign-directory-page',
			'args'           => array(
				'label'               => __( 'Assign a GeoDirectory directory page', 'devxpert-pro' ),
				'description'         => __( 'Point a GeoDirectory role — Add Listing, Search, Location, Details, Archive, or Archive Item — at a different WordPress page. Use this after building a custom page to make it the live one. Call geodirectory/list-directory-pages first to see current assignments. Note that add/details/archive/archive_item can be set per listing type, and a per-type override beats the site-wide value.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'role', 'page_id' ),
					'properties' => array(
						'role'      => array(
							'type'        => 'string',
							'enum'        => array( 'add', 'search', 'location', 'archive', 'archive_item', 'details', 'terms_conditions' ),
							'description' => 'Which directory role to re-point.',
						),
						'page_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The WordPress page id to assign. Must be an existing, non-trashed page.',
						),
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Set a per-listing-type override instead of the site-wide value. Only valid for add, details, archive, and archive_item.',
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
						'sub_group' => 'page-building',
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
			$role    = trim( (string) ( $input['role'] ?? '' ) );
			$page_id = (int) ( $input['page_id'] ?? 0 );

			$option_key = array_search( $role, GeoDirectory_Guard::PAGE_KEYS, true );
			if ( false === $option_key ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted role, 2: comma-separated list of valid roles */
						__( '%1$s is not a GeoDirectory page role. Valid roles: %2$s.', 'devxpert-pro' ),
						'' === $role ? '(empty)' : $role,
						implode( ', ', array_values( GeoDirectory_Guard::PAGE_KEYS ) )
					),
					'error_code' => 'geodirectory_unknown_page_role',
				);
			}

			if ( $page_id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive page_id is required.', 'devxpert-pro' ),
					'error_code' => 'geodirectory_invalid_page_id',
				);
			}

			// Assigning a nonexistent or trashed page silently breaks the role —
			// the front end just stops working — so validate before writing.
			$page = get_post( $page_id );
			if ( ! $page instanceof \WP_Post ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: page id */
						__( 'No post with id %d exists, so assigning it would silently break this directory role.', 'devxpert-pro' ),
						$page_id
					),
					'error_code' => 'geodirectory_page_not_found',
				);
			}
			if ( 'trash' === $page->post_status ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: page title, 2: page id */
						__( 'Page %1$s (%2$d) is in the trash. Restore it before assigning it to a directory role.', 'devxpert-pro' ),
						(string) $page->post_title,
						$page_id
					),
					'error_code' => 'geodirectory_page_trashed',
				);
			}

			$post_type = trim( (string) ( $input['post_type'] ?? '' ) );
			$scope     = 'site';

			if ( '' !== $post_type ) {
				if ( ! GeoDirectory_Guard::is_post_type( $post_type ) ) {
					return GeoDirectory_Guard::unknown_post_type_envelope( $post_type );
				}
				if ( ! in_array( (string) $option_key, GeoDirectory_Guard::PER_CPT_PAGE_KEYS, true ) ) {
					return array(
						'success'    => false,
						'message'    => sprintf(
							/* translators: 1: page role, 2: comma-separated list of roles that support overrides */
							__( 'The %1$s page is site-wide only and has no per-listing-type override. Overrides exist for: %2$s. Re-run without post_type to set the site-wide page.', 'devxpert-pro' ),
							$role,
							implode(
								', ',
								array_map(
									static function ( $key ) {
										return GeoDirectory_Guard::PAGE_KEYS[ $key ] ?? $key;
									},
									GeoDirectory_Guard::PER_CPT_PAGE_KEYS
								)
							)
						),
						'error_code' => 'geodirectory_role_not_overridable',
					);
				}
				$scope = 'post_type';
			}

			if ( ! function_exists( 'geodir_update_option' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'geodir_update_option()' );
			}

			$previous = GeoDirectory_Guard::page_id( $role, 'post_type' === $scope ? $post_type : '' );

			if ( 'site' === $scope ) {
				\geodir_update_option( (string) $option_key, $page_id );
			} else {
				// Per-CPT pages live in a nested structure under `post_types`;
				// read-modify-write so sibling settings survive.
				$post_types = (array) GeoDirectory_Guard::get_option( 'post_types', array() );
				$existing   = (array) ( $post_types[ $post_type ] ?? array() );

				$existing[ (string) $option_key ] = $page_id;
				$post_types[ $post_type ]         = $existing;

				\geodir_update_option( 'post_types', $post_types );
			}

			$effective = GeoDirectory_Guard::page_id( $role, 'post_type' === $scope ? $post_type : '' );

			$data = array(
				'action'            => 'assigned',
				'role'              => $role,
				'option_key'        => (string) $option_key,
				'scope'             => $scope,
				'previous_page_id'  => $previous,
				'page_id'           => $page_id,
				'page_title'        => (string) $page->post_title,
				'effective_page_id' => $effective,
			);

			if ( 'post_type' === $scope ) {
				$data['post_type'] = $post_type;
			} else {
				// Warn when a per-type override will keep shadowing the value
				// that was just written — otherwise the change looks applied
				// but nothing on the front end moves.
				$shadowed = array();
				if ( in_array( (string) $option_key, GeoDirectory_Guard::PER_CPT_PAGE_KEYS, true ) ) {
					foreach ( GeoDirectory_Guard::post_types() as $type ) {
						$override = GeoDirectory_Guard::page_id( $role, $type );
						if ( $override > 0 && $override !== $page_id ) {
							$shadowed[] = $type;
						}
					}
				}
				if ( ! empty( $shadowed ) ) {
					$data['warning'] = sprintf(
						/* translators: 1: comma-separated listing types, 2: page role */
						__( 'These listing types have their own %2$s page override and will ignore this site-wide change: %1$s. Re-run with post_type set to change them.', 'devxpert-pro' ),
						implode( ', ', $shadowed ),
						$role
					);
				}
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
}
