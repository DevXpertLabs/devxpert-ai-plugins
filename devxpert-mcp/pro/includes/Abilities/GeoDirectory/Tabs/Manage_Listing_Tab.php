<?php
/**
 * Ability: geodirectory/manage-listing-tab
 *
 * Omnibus create/update/reorder for the tabs on a single listing page (D17).
 * Three closely-related non-destructive operations on one table, kept together
 * so an agent building a listing page has one tool rather than three; the
 * delete lives in its own ability because it is destructive.
 *
 * Not REST-exposed — writes go through
 * `GeoDir_Settings_Cpt_Tabs::save_tab_item()` and `::set_tabs_orders()`.
 *
 * **`save_tab_item()` returns rendered admin HTML, not an id.** It hands back
 * the markup for the settings screen's tab list; the new row's id is only
 * available as a side effect on the object passed in. This ability passes an
 * object precisely so it can recover the id, and never returns the HTML —
 * echoing a page of admin markup back to an agent would be worse than useless.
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

final class Manage_Listing_Tab extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-listing-tab',
			'slug_label'     => __( 'GeoDirectory Manage Listing Tab', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/manage-listing-tab',
			'args'           => array(
				'label'               => __( 'Create, update, or reorder a GeoDirectory listing tab', 'devxpert-mcp' ),
				'description'         => __( 'Manage the tabs on a single listing page. action=create adds a tab, action=update edits one by id, action=reorder sets the display order of all tabs at once. Call geodirectory/list-listing-tabs first to get current ids and ordering. Deleting a tab is a separate ability.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'      => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update', 'reorder' ),
							'description' => 'Which operation to perform.',
						),
						'post_type'   => array(
							'type'        => 'string',
							'description' => 'Listing type. Defaults to the site default.',
						),
						'id'          => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Tab id. Required for action=update.',
						),
						'tab_name'    => array(
							'type'        => 'string',
							'description' => 'Tab label shown to visitors. Required for action=create.',
						),
						'tab_type'    => array(
							'type'        => 'string',
							'enum'        => array( 'meta', 'standard', 'fieldset', 'shortcode' ),
							'description' => 'meta = render one custom field (tab_key is its htmlvar_name); standard = a built-in section (reviews, post_map, post_images); fieldset = a custom-field fieldset group; shortcode = arbitrary content in tab_content. Required for action=create.',
						),
						'tab_key'     => array(
							'type'        => 'string',
							'description' => 'For tab_type=meta this is the field htmlvar_name; for standard it is the section key (reviews, post_map, post_images). Derived from tab_name when omitted.',
						),
						'tab_icon'    => array(
							'type'        => 'string',
							'description' => 'Icon class, e.g. `fas fa-map`.',
						),
						'tab_content' => array(
							'type'        => 'string',
							'description' => 'Content for tab_type=shortcode.',
						),
						'tab_parent'  => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Parent tab id to nest under, or 0 for a top-level tab. Tabs nest one level only.',
						),
						'sort_order'  => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Display position.',
						),
						'order'       => array(
							'type'        => 'array',
							'description' => 'For action=reorder: the complete ordered list of tabs. Array position becomes the new sort_order, so include EVERY tab, not just the moved one.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'id'         => array(
										'type'        => 'integer',
										'description' => 'Tab id.',
									),
									'tab_level'  => array(
										'type'        => 'integer',
										'description' => '0 for top-level, 1 for a child.',
									),
									'tab_parent' => array(
										'type'        => 'integer',
										'description' => 'Parent tab id, or 0.',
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

			if ( ! GeoDirectory_Guard::ensure_admin_class( '\\GeoDir_Settings_Cpt_Tabs' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Settings_Cpt_Tabs' );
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
	 * Create or update one tab.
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
				'message'    => __( 'action=update requires the id of an existing tab. Call geodirectory/list-listing-tabs to find it.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_tab_id',
			);
		}

		$tab_type = trim( (string) ( $input['tab_type'] ?? '' ) );
		$tab_name = trim( (string) ( $input['tab_name'] ?? '' ) );

		if ( $is_create && ( '' === $tab_type || '' === $tab_name ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=create requires both tab_name and tab_type.', 'devxpert-mcp' ),
				'error_code' => 'geodirectory_missing_tab_fields',
			);
		}

		// Passed as an object because save_tab_item() writes the new row id back
		// onto it — that is the only way to recover it, since the return value
		// is rendered admin HTML.
		$tab             = new \stdClass();
		$tab->id         = $is_create ? 0 : $id;
		$tab->post_type  = $post_type;
		$tab->tab_layout = 'post';

		// `save_tab_item()` copies tab_icon and tab_content into its insert array
		// unconditionally, and both columns are NOT NULL with no default — so
		// omitting either makes $wpdb->insert() return false and the whole call
		// fails with a bare "Something went wrong!". Always send them.
		$tab->tab_icon    = '';
		$tab->tab_content = '';

		foreach ( array( 'tab_name', 'tab_type', 'tab_key', 'tab_icon', 'tab_content' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$tab->{$key} = (string) $input[ $key ];
			}
		}
		foreach ( array( 'tab_parent', 'sort_order' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$tab->{$key} = (int) $input[ $key ];
			}
		}

		// A tab nested under a parent is by definition level 1.
		if ( isset( $tab->tab_parent ) ) {
			$tab->tab_level = $tab->tab_parent > 0 ? 1 : 0;
		}

		$result = \GeoDir_Settings_Cpt_Tabs::save_tab_item( $tab );

		if ( is_wp_error( $result ) ) {
			return array(
				'success'    => false,
				'message'    => $result->get_error_message(),
				'error_code' => (string) $result->get_error_code(),
			);
		}

		$saved_id = (int) ( $tab->id ?? 0 );

		// Deliberately does NOT return $result — it is a page of admin HTML.
		return array(
			'success' => true,
			'data'    => array(
				'action'    => $is_create ? 'created' : 'updated',
				'post_type' => $post_type,
				'id'        => $saved_id > 0 ? $saved_id : $id,
				'tab_name'  => (string) ( $tab->tab_name ?? '' ),
				'tab_key'   => (string) ( $tab->tab_key ?? '' ),
				'tab_type'  => (string) ( $tab->tab_type ?? '' ),
			),
		);
	}

	/**
	 * Reorder every tab in one call.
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

		// set_tabs_orders() derives sort_order from array position, so a partial
		// list silently renumbers the omitted tabs to the front. Refuse rather
		// than scramble a layout the caller did not mean to touch.
		$existing = GeoDirectory_Guard::normalize( \GeoDir_Settings_Cpt_Tabs::get_tabs_fields( $post_type, 'post' ) );
		$expected = count( (array) $existing );

		if ( $expected > 0 && count( $order ) !== $expected ) {
			return array(
				'success'    => false,
				'message'    => sprintf(
					/* translators: 1: number of tabs supplied, 2: number of tabs that exist */
					__( 'Reorder needs the complete tab list: %1$d supplied but this listing type has %2$d tabs. Position in the array becomes the new sort order, so omitting a tab would silently move it. Call geodirectory/list-listing-tabs and send them all.', 'devxpert-mcp' ),
					count( $order ),
					$expected
				),
				'error_code' => 'geodirectory_incomplete_order',
			);
		}

		$payload = array();
		foreach ( $order as $item ) {
			$item   = (array) $item;
			$tab_id = (int) ( $item['id'] ?? 0 );
			if ( $tab_id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'Every entry in `order` needs a positive tab id.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_order_entry',
				);
			}

			$parent    = (int) ( $item['tab_parent'] ?? 0 );
			$payload[] = array(
				'id'         => $tab_id,
				'tab_parent' => $parent,
				'tab_level'  => array_key_exists( 'tab_level', $item ) ? (int) $item['tab_level'] : ( $parent > 0 ? 1 : 0 ),
			);
		}

		\GeoDir_Settings_Cpt_Tabs::set_tabs_orders( $payload );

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
