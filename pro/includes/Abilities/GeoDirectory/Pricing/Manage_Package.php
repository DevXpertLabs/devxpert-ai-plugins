<?php
/**
 * Ability: geodirectory/manage-package
 *
 * **Requires the Pricing Manager add-on.**
 *
 * Omnibus create/update/set-default for pricing packages (D17). Pricing
 * Manager exposes no REST routes and no create/update admin-ajax handler
 * either, so these dispatch to `GeoDir_Pricing_Package::insert_package()`
 * and `::set_default()`.
 *
 * **`insert_package()` both inserts and updates**, branching on whether the
 * array carries an `id`. That is convenient but dangerous from an agent's
 * point of view: an `id` left in a "create" payload silently overwrites an
 * existing package instead of creating one. This ability builds the array
 * itself and only sets `id` on an explicit update, so the two cases cannot
 * blur.
 *
 * Avoid `geodir_pricing_default_package()` when reading — despite the name it
 * returns an **id**, not a package object.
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

final class Manage_Package extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-package',
			'slug_label'     => __( 'GeoDirectory Manage Pricing Package', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/manage-package',
			'args'           => array(
				'label'               => __( 'Create, update, or default a GeoDirectory pricing package', 'devxpert-pro' ),
				'description'         => __( 'Manage pricing packages for a listing type. Requires the Pricing Manager add-on. action=create adds a package, action=update edits one by id, action=set_default makes one the default for new listings. Call geodirectory/list-packages first for current ids. Deleting is a separate ability.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'          => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update', 'set_default' ),
							'description' => 'Which operation to perform.',
						),
						'package_id'      => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Package id. Required for action=update and action=set_default.',
						),
						'post_type'       => array(
							'type'        => 'string',
							'description' => 'Listing type this package applies to. Defaults to the site default.',
						),
						'name'            => array(
							'type'        => 'string',
							'description' => 'Internal package name. Required for action=create.',
						),
						'title'           => array(
							'type'        => 'string',
							'description' => 'Public-facing package title shown at checkout.',
						),
						'description'     => array(
							'type'        => 'string',
							'description' => 'Package description.',
						),
						'amount'          => array(
							'type'        => 'string',
							'description' => 'Price as a decimal string, e.g. "29.99". Use "0" for a free package.',
						),
						'time_interval'   => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'How many time_units the listing stays live. 0 means it never expires.',
						),
						'time_unit'       => array(
							'type'        => 'string',
							'enum'        => array( 'D', 'W', 'M', 'Y' ),
							'default'     => 'D',
							'description' => 'Unit for time_interval: D=days, W=weeks, M=months, Y=years.',
						),
						'recurring'       => array(
							'type'        => 'boolean',
							'description' => 'Whether the package bills on a recurring subscription.',
						),
						'recurring_limit' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Max billing cycles; 0 for unlimited.',
						),
						'trial'           => array(
							'type'        => 'boolean',
							'description' => 'Whether the package offers a trial period.',
						),
						'trial_amount'    => array(
							'type'        => 'string',
							'description' => 'Trial price as a decimal string.',
						),
						'trial_interval'  => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Trial length in trial_units.',
						),
						'trial_unit'      => array(
							'type'        => 'string',
							'enum'        => array( 'D', 'W', 'M', 'Y' ),
							'description' => 'Unit for trial_interval.',
						),
						'downgrade_pkg'   => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Package id to drop to when this one expires; 0 to expire outright.',
						),
						'post_status'     => array(
							'type'        => 'string',
							'description' => 'Status new listings get on this package, e.g. `publish` or `pending`.',
						),
						'display_order'   => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Position in the package chooser.',
						),
						'status'          => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Whether the package is selectable.',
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
			if ( ! class_exists( '\\GeoDir_Pricing_Package' ) ) {
				return GeoDirectory_Guard::missing_api_envelope( 'GeoDir_Pricing_Package' );
			}

			$action = (string) ( $input['action'] ?? '' );

			if ( 'set_default' === $action ) {
				return $this->set_default( $input );
			}

			if ( 'create' !== $action && 'update' !== $action ) {
				return array(
					'success'    => false,
					'message'    => __( 'action must be one of: create, update, set_default.', 'devxpert-pro' ),
					'error_code' => 'geodirectory_invalid_action',
				);
			}

			return $this->save( $input, 'create' === $action );
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Create or update a package.
	 *
	 * @param array<string, mixed> $input     Ability input.
	 * @param bool                 $is_create Whether this is a create.
	 * @return array<string, mixed>
	 */
	private function save( array $input, bool $is_create ): array {
		list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
		if ( null !== $error ) {
			return $error;
		}

		$package_id = (int) ( $input['package_id'] ?? 0 );

		if ( ! $is_create && $package_id <= 0 ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=update requires package_id. Call geodirectory/list-packages to find it.', 'devxpert-pro' ),
				'error_code' => 'geodirectory_missing_package_id',
			);
		}

		$name = trim( (string) ( $input['name'] ?? '' ) );
		if ( $is_create && '' === $name ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=create requires a package name.', 'devxpert-pro' ),
				'error_code' => 'geodirectory_missing_package_name',
			);
		}

		$package = array( 'post_type' => $post_type );

		// insert_package() branches on the presence of `id`, so this key is set
		// ONLY on an explicit update — an id leaking into a create payload
		// would silently overwrite an existing package.
		if ( ! $is_create ) {
			$package['id'] = $package_id;
		}

		foreach ( array( 'name', 'title', 'description', 'amount', 'post_status', 'trial_amount' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$package[ $key ] = (string) $input[ $key ];
			}
		}

		foreach ( array( 'time_interval', 'recurring_limit', 'trial_interval', 'downgrade_pkg', 'display_order' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$package[ $key ] = max( 0, (int) $input[ $key ] );
			}
		}

		foreach ( array( 'time_unit', 'trial_unit' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$unit = strtoupper( trim( (string) $input[ $key ] ) );
				if ( ! in_array( $unit, array( 'D', 'W', 'M', 'Y' ), true ) ) {
					return array(
						'success'    => false,
						'message'    => sprintf(
							/* translators: %s: parameter name */
							__( '%s must be one of D, W, M, Y.', 'devxpert-pro' ),
							$key
						),
						'error_code' => 'geodirectory_invalid_time_unit',
					);
				}
				$package[ $key ] = $unit;
			}
		}

		foreach ( array( 'recurring', 'trial' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$package[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
			}
		}

		$package['status'] = array_key_exists( 'status', $input ) ? ( ! empty( $input['status'] ) ? 1 : 0 ) : 1;

		$result = \GeoDir_Pricing_Package::insert_package( $package, true );

		if ( is_wp_error( $result ) ) {
			return array(
				'success'    => false,
				'message'    => $result->get_error_message(),
				'error_code' => (string) $result->get_error_code(),
			);
		}

		if ( empty( $result ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'Pricing Manager returned no package id, so nothing was saved.', 'devxpert-pro' ),
				'error_code' => 'geodirectory_package_write_rejected',
			);
		}

		return array(
			'success' => true,
			'data'    => array(
				'action'     => $is_create ? 'created' : 'updated',
				'post_type'  => $post_type,
				'package_id' => (int) $result,
				'name'       => $name,
			),
		);
	}

	/**
	 * Make one package the default for its listing type.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function set_default( array $input ): array {
		$package_id = (int) ( $input['package_id'] ?? 0 );
		if ( $package_id <= 0 ) {
			return array(
				'success'    => false,
				'message'    => __( 'action=set_default requires package_id.', 'devxpert-pro' ),
				'error_code' => 'geodirectory_missing_package_id',
			);
		}

		$package = GeoDirectory_Guard::normalize( \GeoDir_Pricing_Package::get_package( $package_id ) );
		if ( empty( $package ) ) {
			return array(
				'success'    => false,
				'message'    => sprintf(
					/* translators: %d: package id */
					__( 'No pricing package with id %d exists.', 'devxpert-pro' ),
					$package_id
				),
				'error_code' => 'geodirectory_package_not_found',
			);
		}

		\GeoDir_Pricing_Package::set_default( $package_id );

		$package = (array) $package;

		return array(
			'success' => true,
			'data'    => array(
				'action'     => 'set_default',
				'package_id' => $package_id,
				'name'       => (string) ( $package['name'] ?? '' ),
				'post_type'  => (string) ( $package['post_type'] ?? '' ),
				'note'       => __( 'New listings on this type now default to this package. The previous default was cleared.', 'devxpert-pro' ),
			),
		);
	}
}
