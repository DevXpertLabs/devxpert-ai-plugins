<?php
/**
 * Ability: geodirectory/list-sort-options
 *
 * Returns the sort options for a listing type — the entries in the "Sort by"
 * dropdown on archive and search pages.
 *
 * Not REST-exposed. Sort options live in `{prefix}geodir_custom_sort_fields`
 * (note: NOT `geodir_sort_fields`) and are read here with a direct query,
 * because GeoDirectory ships no accessor for them and reads them the same way
 * itself (`post-types-functions.php:761`).
 *
 * The obvious-looking candidate is a trap: despite its name,
 * the `custom_sort_options()` helper on GeoDir_Settings_Cpt_Sorting returns the CATALOGUE of
 * fields a site could sort by — `post_type, data_type, field_type,
 * frontend_title, htmlvar_name, field_icon, description` — with no `id`, no
 * `sort` direction, no `is_active` and no `is_default`. It can neither
 * enumerate the configured options nor resolve one by id.
 *
 * **Direction is part of a row's identity, not a property of it.** A sort
 * option is keyed by `(htmlvar_name, sort)`, so "Price, low to high" and
 * "Price, high to low" are two independent records with two ids — not one
 * record with a toggle. `field_exists()` takes the direction as a third
 * argument for exactly this reason. Callers that assume one row per field will
 * update the wrong one, so the response reports `sort` on every row and pairs
 * them up under `by_field`.
 *
 * Exactly one row should carry `is_default`; that is the option preselected
 * when a visitor lands on an archive with no explicit sort.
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

final class List_Sort_Options extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'list-sort-options',
			'slug_label'     => __( 'GeoDirectory List Sort Options', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/list-sort-options',
			'args'           => array(
				'label'               => __( 'List GeoDirectory sort options', 'devxpert-pro' ),
				'description'         => __( 'Returns the "Sort by" dropdown entries for a listing type, with ids, sort direction, and which one is the default. Call this before adding, reordering, or removing a sort option. Note that each direction is its own record: sorting a field ascending and descending are two separate options with two ids.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'   => array(
							'type'        => 'string',
							'description' => 'Listing type, e.g. `gd_place`. Defaults to the site default.',
						),
						'active_only' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Only return options currently shown to visitors.',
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
			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			if ( ! GeoDirectory_Guard::ensure_admin_class( '\\GeoDir_Settings_Cpt_Sorting' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Settings_Cpt_Sorting' );
			}

			// NOT custom_sort_options(): despite the name that returns the
			// CATALOGUE of fields a site could sort by — no id, no sort
			// direction, no is_default — so it can neither be listed as
			// configured options nor used to resolve one by id. The configured
			// options only exist as rows, and GeoDirectory reads them the same
			// way (post-types-functions.php:761).
			global $wpdb;

			$table = defined( 'GEODIR_CUSTOM_SORT_FIELDS_TABLE' )
				? GEODIR_CUSTOM_SORT_FIELDS_TABLE
				: $wpdb->prefix . 'geodir_custom_sort_fields';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is constant-derived; value is prepared.
			$rows        = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_type = %s ORDER BY sort_order ASC, id ASC", $post_type ), ARRAY_A );
			$active_only = ! empty( $input['active_only'] );

			$options  = array();
			$by_field = array();
			$default  = null;

			foreach ( $rows as $row ) {
				$row       = (array) $row;
				$is_active = ! empty( $row['is_active'] );

				if ( $active_only && ! $is_active ) {
					continue;
				}

				$htmlvar   = (string) ( $row['htmlvar_name'] ?? '' );
				$direction = strtolower( (string) ( $row['sort'] ?? 'asc' ) );
				$id        = (int) ( $row['id'] ?? 0 );

				$option = array(
					'id'             => $id,
					'htmlvar_name'   => $htmlvar,
					'frontend_title' => (string) ( $row['frontend_title'] ?? '' ),
					'field_type'     => (string) ( $row['field_type'] ?? '' ),
					'data_type'      => (string) ( $row['data_type'] ?? '' ),
					'sort'           => $direction,
					'sort_order'     => (int) ( $row['sort_order'] ?? 0 ),
					'is_active'      => $is_active,
					'is_default'     => ! empty( $row['is_default'] ),
					// The value an archive URL / list-listings `orderby` uses.
					'orderby_value'  => '' !== $htmlvar ? $htmlvar . '_' . $direction : '',
				);

				$options[] = $option;

				if ( '' !== $htmlvar ) {
					$by_field[ $htmlvar ][ $direction ] = $id;
				}
				if ( $option['is_default'] ) {
					$default = $option;
				}
			}

			return array(
				'success' => true,
				'data'    => array(
					'post_type'      => $post_type,
					'sort_options'   => $options,
					'count'          => count( $options ),
					// Grouped so a caller can see at a glance which fields are
					// sortable in one direction only.
					'by_field'       => $by_field,
					'default_option' => $default,
					'notes'          => array(
						__( 'Each sort direction is a separate record with its own id — a field sortable both ways has two.', 'devxpert-pro' ),
						__( 'Pass orderby_value as the `orderby` argument to geodirectory/list-listings to sort by that option.', 'devxpert-pro' ),
					),
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
