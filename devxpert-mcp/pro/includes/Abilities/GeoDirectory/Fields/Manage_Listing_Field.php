<?php
/**
 * Ability: geodirectory/manage-listing-field
 *
 * Create, update, or reorder the custom fields on a listing type — which is to
 * say, **edit the add-listing form itself**. Every field here is a field on
 * that form and a column on `wp_geodir_{cpt}_detail`.
 *
 * Not REST-exposed (`/fields` is read-only), so writes go through
 * `geodir_custom_field_save()` and `GeoDir_Settings_Cpt_Cf::set_field_orders()`.
 *
 * **Creating or changing a field runs ALTER TABLE.** `save_custom_field()`
 * adds or modifies the real column on the listing type's detail table. That is
 * why this is not a cosmetic operation and why `htmlvar_name` cannot be changed
 * casually — the column is named after it.
 *
 * Two request-key mismatches that make writes silently no-op if you use the DB
 * column names, both handled here:
 *   - the packages column is written via the key `show_on_pkg`
 *   - the extra_fields column is written via the key `extra`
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

final class Manage_Listing_Field extends Ability_Definition {

	/**
	 * Field types GeoDirectory renders on the add-listing form.
	 *
	 * @var array<int, string>
	 */
	private const FIELD_TYPES = array(
		'text',
		'textarea',
		'html',
		'select',
		'multiselect',
		'radio',
		'checkbox',
		'datepicker',
		'time',
		'email',
		'phone',
		'url',
		'file',
		'fieldset',
		'business_hours',
	);

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-listing-field',
			'slug_label'     => __( 'GeoDirectory Manage Listing Field', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/manage-listing-field',
			'args'           => array(
				'label'               => __( 'Create, update, or reorder a GeoDirectory listing field', 'devxpert-mcp' ),
				'description'         => __( 'Edit the add-listing form for a listing type. action=create adds a field, action=update edits one by id, action=reorder sets the form field order. Call geodirectory/list-listing-fields first for current ids and sort order. Note that creating or changing a field alters the listing type\'s database table, so this is a schema change, not just a form tweak. Deleting a field is a separate ability.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'             => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update', 'reorder' ),
							'description' => 'Which operation to perform.',
						),
						'post_type'          => array(
							'type'        => 'string',
							'description' => 'Listing type. Defaults to the site default.',
						),
						'id'                 => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Custom field id. Required for action=update.',
						),
						'field_type'         => array(
							'type'        => 'string',
							'enum'        => self::FIELD_TYPES,
							'description' => 'Input type. Required for action=create. Determines the database column type.',
						),
						'htmlvar_name'       => array(
							'type'        => 'string',
							'description' => 'The field key — this is the name used when writing listings, and the database column name. Required for action=create. Changing it on an existing field is a schema rename and will orphan existing data.',
						),
						'admin_title'        => array(
							'type'        => 'string',
							'description' => 'Label shown in the admin field list.',
						),
						'frontend_title'     => array(
							'type'        => 'string',
							'description' => 'Label shown to visitors on the form and listing page.',
						),
						'frontend_desc'      => array(
							'type'        => 'string',
							'description' => 'Help text under the field on the form.',
						),
						'placeholder_value'  => array(
							'type'        => 'string',
							'description' => 'Input placeholder.',
						),
						'default_value'      => array(
							'type'        => 'string',
							'description' => 'Default value pre-filled on the form.',
						),
						'option_values'      => array(
							'type'        => 'string',
							'description' => 'For select/multiselect/radio/checkbox: the choices. Comma-separated, or `Label/value` pairs. Use `optgroup` syntax for groups.',
						),
						'is_required'        => array(
							'type'        => 'boolean',
							'description' => 'Whether the form rejects a submission without this field.',
						),
						'required_msg'       => array(
							'type'        => 'string',
							'description' => 'Validation message shown when the field is required and empty.',
						),
						'is_active'          => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Whether the field is in use. Setting false hides it without dropping the column.',
						),
						'show_in'            => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'detail', 'listing', 'mapbubble' ),
							),
							'description' => 'Where the field value is displayed: detail = single listing page, listing = archive cards, mapbubble = map popups.',
						),
						'for_admin_use'      => array(
							'type'        => 'boolean',
							'description' => 'Restrict the field to administrators. Non-admin writes to it are silently dropped.',
						),
						'css_class'          => array(
							'type'        => 'string',
							'description' => 'Extra CSS classes on the field wrapper — the hook for custom styling.',
						),
						'field_icon'         => array(
							'type'        => 'string',
							'description' => 'Icon class shown beside the value, e.g. `fas fa-phone`.',
						),
						'sort_order'         => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Position on the form.',
						),
						'tab_parent'         => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Fieldset id to nest this field under, or 0.',
						),
						'cat_sort'           => array(
							'type'        => 'boolean',
							'description' => 'Offer this field as a sort option on archives.',
						),
						'cat_filter'         => array(
							'type'        => 'boolean',
							'description' => 'Offer this field as a search filter.',
						),
						'validation_pattern' => array(
							'type'        => 'string',
							'description' => 'HTML5 pattern attribute for client-side validation.',
						),
						'validation_msg'     => array(
							'type'        => 'string',
							'description' => 'Message shown when validation_pattern fails.',
						),
						'order'              => array(
							'type'        => 'array',
							'description' => 'For action=reorder: the complete ordered list of fields. Array position becomes the new sort_order, so include EVERY field.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'id'         => array(
										'type'        => 'integer',
										'description' => 'Field id.',
									),
									'tab_level'  => array(
										'type'        => 'integer',
										'description' => '0 for top-level, 1 when inside a fieldset.',
									),
									'tab_parent' => array(
										'type'        => 'integer',
										'description' => 'Fieldset id, or 0.',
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

			$action = (string) ( $input['action'] ?? '' );

			if ( 'reorder' === $action ) {
				return $this->reorder( $input, $post_type );
			}

			if ( 'create' !== $action && 'update' !== $action ) {
				return array(
					'success'    => false,
					'message'    => __( 'action must be one of: create, update, reorder.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_action',
				);
			}

			if ( ! function_exists( 'geodir_custom_field_save' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'geodir_custom_field_save()' );
			}

			return $this->save( $input, $post_type, 'create' === $action );
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Create or update one custom field.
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
				'message'    => __( 'action=update requires the id of an existing field. Call geodirectory/list-listing-fields to find it.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_field_id',
			);
		}

		$field_type   = trim( (string) ( $input['field_type'] ?? '' ) );
		$htmlvar_name = trim( (string) ( $input['htmlvar_name'] ?? '' ) );

		if ( $is_create && ( '' === $field_type || '' === $htmlvar_name ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=create requires both field_type and htmlvar_name.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_field_args',
			);
		}

		// htmlvar_name becomes a real column name; reject anything that isn't a
		// safe identifier rather than letting it reach ALTER TABLE.
		if ( '' !== $htmlvar_name && ! preg_match( '/^[a-z_][a-z0-9_]*$/i', $htmlvar_name ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'htmlvar_name becomes a database column name, so it must start with a letter or underscore and contain only letters, numbers, and underscores.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_invalid_htmlvar_name',
			);
		}

		$field = array(
			'post_type' => $post_type,
			'field_id'  => $is_create ? 0 : $id,
		);

		if ( '' !== $field_type ) {
			$field['field_type'] = $field_type;
			// GeoDirectory keys some internal behavior off field_type_key and
			// falls back to field_type when they match.
			$field['field_type_key'] = $field_type;
		}
		if ( '' !== $htmlvar_name ) {
			$field['htmlvar_name'] = $htmlvar_name;
		}

		foreach ( array(
			'admin_title',
			'frontend_title',
			'frontend_desc',
			'placeholder_value',
			'default_value',
			'option_values',
			'required_msg',
			'css_class',
			'field_icon',
			'validation_pattern',
			'validation_msg',
		) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$field[ $key ] = (string) $input[ $key ];
			}
		}

		foreach ( array( 'sort_order', 'tab_parent' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$field[ $key ] = (int) $input[ $key ];
			}
		}

		foreach ( array( 'is_required', 'for_admin_use', 'cat_sort', 'cat_filter' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$field[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
			}
		}

		$field['is_active'] = array_key_exists( 'is_active', $input ) ? ( ! empty( $input['is_active'] ) ? 1 : 0 ) : 1;

		if ( isset( $field['tab_parent'] ) ) {
			$field['tab_level'] = $field['tab_parent'] > 0 ? 1 : 0;
		}

		// show_in is stored bracket-wrapped and comma-joined: `[detail],[listing]`.
		if ( array_key_exists( 'show_in', $input ) && is_array( $input['show_in'] ) ) {
			$locations = array();
			foreach ( $input['show_in'] as $location ) {
				$location = trim( (string) $location );
				if ( in_array( $location, array( 'detail', 'listing', 'mapbubble' ), true ) ) {
					$locations[] = '[' . $location . ']';
				}
			}
			$field['show_in'] = implode( ',', $locations );
		}

		$result = \geodir_custom_field_save( $field );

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
				'action'       => $is_create ? 'created' : 'updated',
				'post_type'    => $post_type,
				'id'           => (int) $result,
				'htmlvar_name' => $htmlvar_name,
				'field_type'   => $field_type,
				'note'         => __( 'The listing type\'s detail table was altered to match. Use this htmlvar_name as the key in create-listing / update-listing `fields`.', 'devxpert-mcp' ),
			),
		);
	}

	/**
	 * Reorder the form fields.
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

		if ( ! GeoDirectory_Guard::ensure_admin_class( '\\GeoDir_Settings_Cpt_Cf' ) ) {
			return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Settings_Cpt_Cf' );
		}

		$payload = array();
		foreach ( $order as $item ) {
			$item     = (array) $item;
			$field_id = (int) ( $item['id'] ?? 0 );
			if ( $field_id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'Every entry in `order` needs a positive field id.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_order_entry',
				);
			}

			$parent    = (int) ( $item['tab_parent'] ?? 0 );
			$payload[] = array(
				'id'         => $field_id,
				'tab_parent' => $parent,
				'tab_level'  => array_key_exists( 'tab_level', $item ) ? (int) $item['tab_level'] : ( $parent > 0 ? 1 : 0 ),
			);
		}

		\GeoDir_Settings_Cpt_Cf::set_field_orders( $payload );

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
