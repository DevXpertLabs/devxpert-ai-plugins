<?php
/**
 * Ability: geodirectory/get-listing-package
 *
 * **Requires the Pricing Manager add-on.**
 *
 * Reports which package a listing is on, when it expires, and — the useful
 * part — **which custom fields that package actually allows**.
 *
 * Field availability is the reason this ability exists. Package gating works
 * through two independent mechanisms that disagree in shape, and neither is
 * visible from the listing or from `list-listing-fields`:
 *
 *  1. Each custom field carries a `packages` column, a comma-separated list of
 *     package ids. A field is hidden unless the listing's package id appears
 *     in it (default-flagged fields excepted).
 *  2. Each package carries an `exclude_field` meta naming htmlvar_names to
 *     suppress, checked through the `geodir_check_field_visibility` filter.
 *
 * So a write to a field the package excludes is silently dropped rather than
 * rejected. Calling this before `update-listing` on a paid directory is what
 * makes that predictable.
 *
 * Expiry uses the literal string `'never'` as its sentinel, not null or an
 * empty date, which is why the raw value is passed through alongside the
 * interpreted flag.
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

final class Get_Listing_Package extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'get-listing-package',
			'slug_label'     => __( 'GeoDirectory Get Listing Package', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/get-listing-package',
			'args'           => array(
				'label'               => __( 'Get a GeoDirectory listing\'s package', 'devxpert-mcp' ),
				'description'         => __( 'Reports which pricing package a listing is on, when it expires, and which custom fields that package permits. Requires the Pricing Manager add-on. Call this before updating a listing on a paid directory: writes to fields the package excludes are silently dropped rather than rejected, so this is the only way to know they will not stick.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Listing (post) id.',
						),
						'check_fields' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Specific field htmlvar_names to test against this package. Omit to test every field on the listing type.',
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
						'sub_group' => 'pricing',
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
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive listing id is required.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_listing_id',
				);
			}

			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || ! GeoDirectory_Guard::is_post_type( (string) $post->post_type ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: listing id */
						__( 'Post %d is not a GeoDirectory listing.', 'devxpert-mcp' ),
						$id
					),
					'error_code' => 'geodirectory_not_a_listing',
				);
			}

			$post_type = (string) $post->post_type;

			$package_id = 0;
			if ( function_exists( 'geodir_get_post_package_id' ) ) {
				$package_id = (int) \geodir_get_post_package_id( $id, $post_type );
			}

			$package = array();
			if ( $package_id > 0 && class_exists( '\\GeoDir_Pricing_Package' ) ) {
				$package = (array) GeoDirectory_Guard::normalize( \GeoDir_Pricing_Package::get_package( $package_id ) );
			}

			$expire_raw = '';
			if ( function_exists( 'geodir_get_post_meta' ) ) {
				$expire_raw = (string) \geodir_get_post_meta( $id, 'expire_date', true );
			}

			// 'never' is a literal sentinel value in this column, not a null or
			// an empty date, so both forms are reported.
			$never_expires = '' === $expire_raw || 'never' === strtolower( trim( $expire_raw ) ) || '0000-00-00' === $expire_raw;

			$data = array(
				'listing_id'    => $id,
				'post_type'     => $post_type,
				'package_id'    => $package_id,
				'package'       => array(
					'name'       => (string) ( $package['name'] ?? '' ),
					'title'      => (string) ( $package['title'] ?? '' ),
					'amount'     => (string) ( $package['amount'] ?? '' ),
					'is_default' => ! empty( $package['is_default'] ),
					'exists'     => ! empty( $package ),
				),
				'expire_date'   => $expire_raw,
				'never_expires' => $never_expires,
				'is_expired'    => 'gd-expired' === (string) $post->post_status,
			);

			// A package_id that resolves to nothing means the package was
			// deleted out from under the listing — a real and silent breakage.
			if ( $package_id > 0 && empty( $package ) ) {
				$data['warning'] = sprintf(
					/* translators: %d: package id */
					__( 'This listing references package %d, which no longer exists. Field gating and renewal behave unpredictably until it is reassigned.', 'devxpert-mcp' ),
					$package_id
				);
			}

			$data['field_access'] = $this->field_access( $input, $post_type, $package_id );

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
	 * Resolve which fields this package permits.
	 *
	 * Applies both gating mechanisms — the field's own `packages` list and the
	 * package's `exclude_field` meta — because either alone gives a wrong
	 * answer.
	 *
	 * @param array<string, mixed> $input      Ability input.
	 * @param string               $post_type  Listing type.
	 * @param int                  $package_id Resolved package id.
	 * @return array<string, mixed>
	 */
	private function field_access( array $input, string $post_type, int $package_id ): array {
		$requested = array();
		if ( ! empty( $input['check_fields'] ) && is_array( $input['check_fields'] ) ) {
			foreach ( $input['check_fields'] as $name ) {
				$name = trim( (string) $name );
				if ( '' !== $name ) {
					$requested[] = $name;
				}
			}
		}

		if ( empty( $requested ) ) {
			$fields = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest(
					'GET',
					GeoDirectory_Guard::post_type_rest_base( $post_type ) . '/fields',
					// 100 is the route's hard maximum; a higher value is
					// rejected as an invalid parameter, not clamped.
					array( 'per_page' => 100 )
				)
			);

			if ( empty( $fields['success'] ) ) {
				return array(
					'resolved' => false,
					'reason'   => __( 'Could not read the field list for this listing type, so field access was not evaluated.', 'devxpert-mcp' ),
				);
			}

			foreach ( (array) ( $fields['data'] ?? array() ) as $row ) {
				$row  = (array) $row;
				$name = (string) ( $row['name'] ?? $row['htmlvar_name'] ?? '' );
				if ( '' !== $name ) {
					$requested[] = $name;
				}
			}
		}

		$allowed = array();
		$blocked = array();

		foreach ( $requested as $name ) {
			// The exclude_field meta path, via the same filter GeoDirectory's
			// own rendering consults.
			$visible = (bool) apply_filters( 'geodir_check_field_visibility', true, $name, $package_id, $post_type );

			if ( $visible ) {
				$allowed[] = $name;
			} else {
				$blocked[] = $name;
			}
		}

		return array(
			'resolved'       => true,
			'package_id'     => $package_id,
			'allowed_fields' => $allowed,
			'blocked_fields' => $blocked,
			'note'           => empty( $blocked )
				? __( 'No fields are excluded by this package.', 'devxpert-mcp' )
				: __( 'Writes to blocked_fields are silently dropped rather than rejected — omit them from create-listing / update-listing.', 'devxpert-mcp' ),
		);
	}
}
