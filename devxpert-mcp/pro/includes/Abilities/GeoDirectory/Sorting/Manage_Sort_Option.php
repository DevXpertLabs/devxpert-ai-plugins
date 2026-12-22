<?php
/**
 * Ability: geodirectory/manage-sort-option
 *
 * Omnibus create/update/reorder for the "Sort by" dropdown on archive and
 * search pages (D17). Sibling of `Manage_Listing_Tab`; the destructive delete
 * lives in its own ability.
 *
 * Not REST-exposed — writes go through
 * `GeoDir_Settings_Cpt_Sorting::save_custom_field()` and `::set_field_orders()`.
 *
 * Three traps in that API this ability absorbs:
 *
 *  1. **`save_custom_field()` returns `''` on a duplicate rather than an
 *     error.** A sort option that already exists for the same
 *     `(htmlvar_name, sort)` pair is silently skipped, and a caller checking
 *     only `is_wp_error()` reads that empty string as success. It is caught
 *     here and reported as a real failure.
 *
 *  2. **`set_field_orders()` is an INSTANCE method**, unlike its namesakes on
 *     the tabs and custom-fields classes, which are static. Calling it
 *     statically is a fatal.
 *
 *  3. **`is_default` is not self-exclusive.** Setting it on a new option does
 *     not clear the flag on the previous default, leaving two rows claiming to
 *     be the default. `blank_default()` is called first so the flag moves
 *     rather than duplicates.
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

final class Manage_Sort_Option extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-sort-option',
			'slug_label'     => __( 'GeoDirectory Manage Sort Option', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/manage-sort-option',
			'args'           => array(
				'label'               => __( 'Create, update, or reorder a GeoDirectory sort option', 'devxpert-mcp' ),
				'description'         => __( 'Manage the "Sort by" dropdown on archive and search pages. action=create adds an option, action=update edits one by id, action=reorder sets the dropdown order. Each sort direction is its own record, so making a field sortable both ways means creating two options. Call geodirectory/list-sort-options first for current ids. Deleting is a separate ability.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'         => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update', 'reorder' ),
							'description' => 'Which operation to perform.',
						),
						'post_type'      => array(
							'type'        => 'string',
							'description' => 'Listing type. Defaults to the site default.',
						),
						'id'             => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Sort option id. Required for action=update.',
						),
						'htmlvar_name'   => array(
							'type'        => 'string',
							'description' => 'The field to sort by — a custom field htmlvar_name from list-listing-fields, or a built-in key such as post_date, post_title, overall_rating, random. Required for action=create.',
						),
						'sort'           => array(
							'type'        => 'string',
							'enum'        => array( 'asc', 'desc' ),
							'default'     => 'asc',
							'description' => 'Sort direction. Part of the record\'s identity, not a togglable property — asc and desc are separate options.',
						),
						'frontend_title' => array(
							'type'        => 'string',
							'description' => 'Label shown in the dropdown, e.g. "Price, low to high". Required for action=create.',
						),
						'field_type'     => array(
							'type'        => 'string',
							'description' => 'The source field\'s type, from list-listing-fields. Defaults to `text` when omitted.',
						),
						'data_type'      => array(
							'type'        => 'string',
							'description' => 'The source column\'s data type (VARCHAR, INT, FLOAT, DATE…). Matters for numeric sorting: sorting a numeric column as text orders 10 before 9.',
						),
						'is_active'      => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Whether the option appears in the dropdown.',
						),
						'is_default'     => array(
							'type'        => 'boolean',
							'description' => 'Make this the preselected sort on archives. Setting it moves the flag off the current default.',
						),
						'sort_order'     => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Position in the dropdown.',
						),
						'order'          => array(
							'type'        => 'array',
							'description' => 'For action=reorder: the complete ordered list. Array position becomes the new sort_order, so include EVERY option.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'id' => array(
										'type'        => 'integer',
										'description' => 'Sort option id.',
									),
								),
							),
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

			$action = (string) ( $input['action'] ?? '' );

			switch ( $action ) {
				case 'create':
					return $this->save( $input, $post_type, true );
				case 'update':
					return $this->save( $input, $post_type, false );
				case 'reorder':
					return $this->reorder( $input, $post_type );
			}

			return array(
				'success'    => false,
				'message'    => __( 'action must be one of: create, update, reorder.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_invalid_action',
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Create or update one sort option.
	 *
	 * @param array<string, mixed> $input     Ability input.
	 * @param string               $post_type Resolved listing type.
	 * @param bool                 $is_create Whether this is a create.
	 * @return array<string, mixed>
	 */
	private function save( array $input, string $post_type, bool $is_create ): array {
		$id = (int) ( $input['id'] ?? 0 );

		if ( ! $is_create && $id <= 0 ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=update requires the id of an existing sort option. Call geodirectory/list-sort-options to find it.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_sort_id',
			);
		}

		$htmlvar_name   = trim( (string) ( $input['htmlvar_name'] ?? '' ) );
		$frontend_title = trim( (string) ( $input['frontend_title'] ?? '' ) );

		if ( $is_create && ( '' === $htmlvar_name || '' === $frontend_title ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=create requires both htmlvar_name and frontend_title.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_sort_args',
			);
		}

		$direction = strtolower( trim( (string) ( $input['sort'] ?? 'asc' ) ) );
		if ( ! in_array( $direction, array( 'asc', 'desc' ), true ) ) {
			$direction = 'asc';
		}

		// Duplicate check BEFORE writing. save_custom_field() does not reliably
		// refuse a duplicate — it will happily insert a second row for the same
		// (htmlvar_name, post_type, sort) triple, leaving two identical entries
		// in the Sort-by dropdown. GeoDirectory ships field_exists() keyed on
		// exactly that triple, which is the check its own admin screen uses.
		if ( $is_create && '' !== $htmlvar_name && method_exists( '\\GeoDir_Settings_Cpt_Sorting', 'field_exists' ) ) {
			$exists = \GeoDir_Settings_Cpt_Sorting::field_exists( $htmlvar_name, $post_type, $direction );
			if ( ! empty( $exists ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: field key, 2: sort direction */
						__( 'A sort option for %1$s (%2$s) already exists. Direction is part of a sort option\'s identity, so update the existing one via geodirectory/list-sort-options instead of creating a duplicate.', 'devxpert-mcp' ),
						$htmlvar_name,
						$direction
					),
					'error_code' => 'geodirectory_sort_option_duplicate',
				);
			}
		}

		$make_default = ! empty( $input['is_default'] );

		// is_default is not self-exclusive in GeoDirectory — without clearing
		// the previous holder first, two rows end up claiming to be the
		// default and which one wins is query-order dependent.
		if ( $make_default && method_exists( '\\GeoDir_Settings_Cpt_Sorting', 'blank_default' ) ) {
			\GeoDir_Settings_Cpt_Sorting::blank_default( $post_type );
		}

		// field_id semantics are load-bearing: 0 creates, >0 updates, and the
		// empty string means "dummy data, skip silently" — never pass ''.
		$field = array(
			'post_type' => $post_type,
			'field_id'  => $is_create ? 0 : $id,
			'sort'      => $direction,
		);

		if ( '' !== $htmlvar_name ) {
			$field['htmlvar_name'] = $htmlvar_name;
		}
		if ( '' !== $frontend_title ) {
			$field['frontend_title'] = $frontend_title;
		}

		$field['field_type'] = trim( (string) ( $input['field_type'] ?? '' ) );
		if ( '' === $field['field_type'] ) {
			$field['field_type'] = 'text';
		}

		if ( array_key_exists( 'data_type', $input ) ) {
			$field['data_type'] = strtoupper( trim( (string) $input['data_type'] ) );
		}
		if ( array_key_exists( 'sort_order', $input ) ) {
			$field['sort_order'] = (int) $input['sort_order'];
		}

		$field['is_active']  = array_key_exists( 'is_active', $input ) ? ( ! empty( $input['is_active'] ) ? 1 : 0 ) : 1;
		$field['is_default'] = $make_default ? 1 : 0;

		$result = \GeoDir_Settings_Cpt_Sorting::save_custom_field( $field );

		if ( is_wp_error( $result ) ) {
			return array(
				'success'    => false,
				'message'    => $result->get_error_message(),
				'error_code' => (string) $result->get_error_code(),
			);
		}

		// The silent-skip case: an existing option for this (htmlvar_name, sort)
		// pair makes save_custom_field() return '' rather than an error.
		if ( '' === $result || null === $result ) {
			return array(
				'success'    => false,
				'message'    => sprintf(
					/* translators: 1: field key, 2: sort direction */
					__( 'GeoDirectory skipped this write. A sort option for %1$s (%2$s) most likely already exists — direction is part of a sort option\'s identity, so check for an existing record with that exact pair via geodirectory/list-sort-options and update it instead.', 'devxpert-mcp' ),
					$htmlvar_name,
					$direction
				),
				'error_code' => 'geodirectory_sort_option_skipped',
			);
		}

		$saved_id = (int) $result;

		if ( method_exists( '\\GeoDir_Settings_Cpt_Sorting', 'clear_sort_cache' ) ) {
			\GeoDir_Settings_Cpt_Sorting::clear_sort_cache( $post_type );
		}

		return array(
			'success' => true,
			'data'    => array(
				'action'         => $is_create ? 'created' : 'updated',
				'post_type'      => $post_type,
				'id'             => $saved_id > 0 ? $saved_id : $id,
				'htmlvar_name'   => $htmlvar_name,
				'sort'           => $direction,
				'frontend_title' => $frontend_title,
				'is_default'     => $make_default,
				'orderby_value'  => '' !== $htmlvar_name ? $htmlvar_name . '_' . $direction : '',
			),
		);
	}

	/**
	 * Reorder the dropdown.
	 *
	 * @param array<string, mixed> $input     Ability input.
	 * @param string               $post_type Resolved listing type.
	 * @return array<string, mixed>
	 */
	private function reorder( array $input, string $post_type ): array {
		$order = $input['order'] ?? array();

		if ( ! is_array( $order ) || array() === $order ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=reorder requires a non-empty `order` array.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_order',
			);
		}

		// Position becomes sort_order, so a partial list silently renumbers the
		// options the caller left out.
		// Count the CONFIGURED rows, not the catalogue. custom_sort_options()
		// returns every field a site could sort by, so comparing against it
		// made this check demand far more entries than actually exist and the
		// reorder was unusable.
		global $wpdb;

		$table = defined( 'GEODIR_CUSTOM_SORT_FIELDS_TABLE' )
			? GEODIR_CUSTOM_SORT_FIELDS_TABLE
			: $wpdb->prefix . 'geodir_custom_sort_fields';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is constant-derived; value is prepared.
		$expected = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE post_type = %s", $post_type ) );

		if ( $expected > 0 && count( $order ) !== $expected ) {
			return array(
				'success'    => false,
				'message'    => sprintf(
					/* translators: 1: number supplied, 2: number that exist */
					__( 'Reorder needs the complete sort-option list: %1$d supplied but this listing type has %2$d. Position in the array becomes the new order, so omitting one would silently move it. Call geodirectory/list-sort-options and send them all.', 'devxpert-mcp' ),
					count( $order ),
					$expected
				),
				'error_code' => 'geodirectory_incomplete_order',
			);
		}

		$payload = array();
		foreach ( $order as $item ) {
			$item      = (array) $item;
			$option_id = (int) ( $item['id'] ?? 0 );
			if ( $option_id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'Every entry in `order` needs a positive sort option id.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_order_entry',
				);
			}
			$payload[] = array(
				'id'         => $option_id,
				'tab_parent' => 0,
				'tab_level'  => 0,
			);
		}

		// Unlike the tabs and custom-fields equivalents, this one is an
		// INSTANCE method — calling it statically is a fatal.
		$sorting = new \GeoDir_Settings_Cpt_Sorting();
		$sorting->set_field_orders( $payload );

		if ( method_exists( '\\GeoDir_Settings_Cpt_Sorting', 'clear_sort_cache' ) ) {
			\GeoDir_Settings_Cpt_Sorting::clear_sort_cache( $post_type );
		}

		return array(
			'success' => true,
			'data'    => array(
				'action'    => 'reordered',
				'post_type' => $post_type,
				'count'     => count( $payload ),
			),
		);
	}
}
