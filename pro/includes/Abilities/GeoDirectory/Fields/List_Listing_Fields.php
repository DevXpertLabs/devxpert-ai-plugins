<?php
/**
 * Ability: geodirectory/list-listing-fields
 *
 * Dispatches to `GET /wp-json/geodir/v2/{rest_base}/fields`.
 *
 * **The schema-discovery ability, and a hard prerequisite for writing.**
 * GeoDirectory listings have no fixed schema: every custom field is a real
 * column on `wp_geodir_{cpt}_detail`, created by the site's own field builder,
 * and the REST item schema is generated from that table at runtime. Two sites
 * running the same plugin version accept different fields, and two listing
 * types on the SAME site accept different fields.
 *
 * So an agent cannot know what to send to create-listing / update-listing
 * without calling this first. The `name` returned per row (the field's
 * `htmlvar_name`) is exactly the key those abilities accept in their `fields`
 * object.
 *
 * This ability also doubles as the read half of form design: `sort_order`,
 * `tab_parent`/`tab_level`, `show_in`, `is_required` and `placeholder` are the
 * properties that determine how the add-listing form renders.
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

final class List_Listing_Fields extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'list-listing-fields',
			'slug_label'     => __( 'GeoDirectory List Listing Fields', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/list-listing-fields',
			'args'           => array(
				'label'               => __( 'List GeoDirectory listing fields', 'devxpert-pro' ),
				'description'         => __( 'Returns the custom-field definitions for a listing type — the authoritative schema for that type. CALL THIS BEFORE create-listing or update-listing: GeoDirectory fields are site-defined and differ per listing type, so the accepted keys cannot be known in advance. Each row\'s `name` is the key to use in the `fields` object when writing. Also returns the form-layout properties (order, required, placement, placeholder) that control how the add-listing form renders.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Listing type, e.g. `gd_place`. Defaults to the site\'s default listing type. Use get-directory-overview to list valid values.',
						),
						'location'  => array(
							'type'        => 'string',
							'enum'        => array( 'detail', 'listing', 'mapbubble', 'none' ),
							'description' => 'Only return fields shown in this output location.',
						),
						'search'    => array(
							'type'        => 'string',
							'description' => 'Free-text search across field titles.',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 100,
							'description' => 'Max rows per page. Defaults to the route maximum because callers usually want the whole schema; page through if the type has more than 100 fields.',
						),
						'page'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => 'Page number (1-indexed).',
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
						'sub_group' => 'fields',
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
			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			// The route caps per_page at 100 and rejects anything higher as an
			// invalid parameter rather than clamping it, so clamp here.
			$params = array(
				'per_page' => min( 100, max( 1, (int) ( $input['per_page'] ?? 100 ) ) ),
				'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
			);

			$location = trim( (string) ( $input['location'] ?? '' ) );
			if ( '' !== $location ) {
				$params['location'] = $location;
			}

			$search = trim( (string) ( $input['search'] ?? '' ) );
			if ( '' !== $search ) {
				$params['search'] = $search;
			}

			$envelope = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest(
					'GET',
					GeoDirectory_Guard::post_type_rest_base( $post_type ) . '/fields',
					$params
				)
			);

			// Echo the resolved type back so a caller that omitted it knows
			// which schema it actually received.
			if ( ! empty( $envelope['success'] ) ) {
				$envelope['data'] = array(
					'post_type' => $post_type,
					'fields'    => $envelope['data'],
				);
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
