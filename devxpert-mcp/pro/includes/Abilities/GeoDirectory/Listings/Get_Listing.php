<?php
/**
 * Ability: geodirectory/get-listing
 *
 * Dispatches to `GET /wp-json/geodir/v2/{rest_base}/{id}`.
 *
 * Returns one listing with every custom field its type defines — address and
 * geo columns, business hours, categories, ratings, and any site-defined
 * fields. Use `context=edit` to see fields marked for-admin-use, which are
 * omitted from the default view context.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Listings
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Listings;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Listing extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'get-listing',
			'slug_label'     => __( 'GeoDirectory Get Listing', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/get-listing',
			'args'           => array(
				'label'               => __( 'Get a GeoDirectory listing', 'devxpert-mcp' ),
				'description'         => __( 'Fetch one listing by id, including every custom field its listing type defines — address and coordinates, business hours, categories and tags, rating, and any site-defined fields. Pass context "edit" to also return fields marked for-admin-use, which the default view context omits.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'        => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Listing (post) id.',
						),
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Listing type. Defaults to the site default; must match the id\'s actual type or the request 404s.',
						),
						'context'   => array(
							'type'        => 'string',
							'enum'        => array( 'view', 'edit' ),
							'default'     => 'view',
							'description' => 'Use `edit` to include admin-only fields.',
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
						'sub_group' => 'listings',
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
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive listing id is required.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_listing_id',
				);
			}

			// When the caller omits post_type, derive it from the post itself
			// rather than defaulting — on a multi-directory site the default
			// type would 404 for a listing of any other type.
			if ( '' === trim( (string) ( $input['post_type'] ?? '' ) ) ) {
				$actual = (string) get_post_type( $id );
				if ( GeoDirectory_Guard::is_post_type( $actual ) ) {
					$input['post_type'] = $actual;
				}
			}

			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			$context = 'edit' === ( $input['context'] ?? 'view' ) ? 'edit' : 'view';

			$envelope = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest(
					'GET',
					GeoDirectory_Guard::post_type_rest_base( $post_type ) . '/' . $id,
					array( 'context' => $context )
				)
			);

			if ( ! empty( $envelope['success'] ) ) {
				$envelope['data'] = array(
					'post_type' => $post_type,
					'listing'   => $envelope['data'],
				);
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
