<?php
/**
 * Ability: geodirectory/list-packages
 *
 * **Requires the Pricing Manager add-on.**
 *
 * Lists the pricing packages defined for a listing type, with price, billing
 * interval, trial terms, and which package is the default.
 *
 * Pricing Manager registers **no REST routes whatsoever** — not one controller,
 * field, or endpoint — so every ability in this tranche dispatches to
 * `GeoDir_Pricing_Package` directly. The only package data that reaches REST is
 * the `package_id` and `expire_date` columns on a listing, because those happen
 * to be ordinary GeoDirectory custom fields.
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

final class List_Packages extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'list-packages',
			'slug_label'     => __( 'GeoDirectory List Pricing Packages', 'devxpert-pro' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/list-packages',
			'args'           => array(
				'label'               => __( 'List GeoDirectory pricing packages', 'devxpert-pro' ),
				'description'         => __( 'List the pricing packages for a listing type — price, billing interval, trial terms, recurring settings, and which is the default. Requires the Pricing Manager add-on. Call this before assigning a package to a listing or editing package-gated fields.', 'devxpert-pro' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'    => array(
							'type'        => 'string',
							'description' => 'Listing type. Defaults to the site default.',
						),
						'package_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Fetch a single package by id instead of listing.',
						),
						'include_meta' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Include each package\'s meta — limits, excluded fields, featured/private flags. Larger response.',
						),
						'status'       => array(
							'type'        => 'string',
							'enum'        => array( 'active', 'all' ),
							'default'     => 'active',
							'description' => 'Whether to include disabled packages.',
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

			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			$include_meta = ! empty( $input['include_meta'] );
			$single_id    = (int) ( $input['package_id'] ?? 0 );

			if ( $single_id > 0 ) {
				$package = GeoDirectory_Guard::normalize( \GeoDir_Pricing_Package::get_package( $single_id ) );
				if ( empty( $package ) ) {
					return array(
						'success'    => false,
						'message'    => sprintf(
							/* translators: %d: package id */
							__( 'No pricing package with id %d exists.', 'devxpert-pro' ),
							$single_id
						),
						'error_code' => 'geodirectory_package_not_found',
					);
				}

				return array(
					'success' => true,
					'data'    => array(
						'package' => $this->shape( (array) $package, $include_meta ),
					),
				);
			}

			$args = array( 'post_type' => $post_type );
			if ( 'all' === ( $input['status'] ?? 'active' ) ) {
				$args['status'] = 'all';
			}

			$rows = (array) GeoDirectory_Guard::normalize( \GeoDir_Pricing_Package::get_packages( $args ) );

			$packages = array();
			$default  = null;
			foreach ( $rows as $row ) {
				$shaped     = $this->shape( (array) $row, $include_meta );
				$packages[] = $shaped;
				if ( ! empty( $shaped['is_default'] ) ) {
					$default = $shaped;
				}
			}

			return array(
				'success' => true,
				'data'    => array(
					'post_type'       => $post_type,
					'packages'        => $packages,
					'count'           => count( $packages ),
					'default_package' => $default,
				),
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}

	/**
	 * Normalize one package row into a stable shape.
	 *
	 * @param array<string, mixed> $row          Raw package row.
	 * @param bool                 $include_meta Whether to attach package meta.
	 * @return array<string, mixed>
	 */
	private function shape( array $row, bool $include_meta ): array {
		$id = (int) ( $row['id'] ?? 0 );

		$package = array(
			'id'              => $id,
			'post_type'       => (string) ( $row['post_type'] ?? '' ),
			'name'            => (string) ( $row['name'] ?? '' ),
			'title'           => (string) ( $row['title'] ?? '' ),
			'description'     => (string) ( $row['description'] ?? '' ),
			'amount'          => (string) ( $row['amount'] ?? '0' ),
			'time_interval'   => (int) ( $row['time_interval'] ?? 0 ),
			'time_unit'       => (string) ( $row['time_unit'] ?? 'D' ),
			'recurring'       => ! empty( $row['recurring'] ),
			'recurring_limit' => (int) ( $row['recurring_limit'] ?? 0 ),
			'trial'           => ! empty( $row['trial'] ),
			'trial_amount'    => (string) ( $row['trial_amount'] ?? '0' ),
			'trial_interval'  => (int) ( $row['trial_interval'] ?? 0 ),
			'trial_unit'      => (string) ( $row['trial_unit'] ?? 'M' ),
			'downgrade_pkg'   => (int) ( $row['downgrade_pkg'] ?? 0 ),
			'is_default'      => ! empty( $row['is_default'] ),
			'display_order'   => (int) ( $row['display_order'] ?? 0 ),
			'post_status'     => (string) ( $row['post_status'] ?? '' ),
			'status'          => ! empty( $row['status'] ),
			// time_unit is a single letter; spell it out so an agent does not
			// have to guess whether 'M' means minutes or months.
			'interval_label'  => $this->interval_label(
				(int) ( $row['time_interval'] ?? 0 ),
				(string) ( $row['time_unit'] ?? 'D' )
			),
		);

		if ( $include_meta && $id > 0 && function_exists( 'geodir_pricing_get_meta' ) ) {
			$package['meta'] = GeoDirectory_Guard::normalize( \geodir_pricing_get_meta( $id ) );
		}

		return $package;
	}

	/**
	 * Render the billing interval in words.
	 *
	 * @param int    $interval Number of units.
	 * @param string $unit     D/W/M/Y.
	 * @return string
	 */
	private function interval_label( int $interval, string $unit ): string {
		if ( $interval <= 0 ) {
			return __( 'never expires', 'devxpert-pro' );
		}

		$units = array(
			'D' => __( 'day(s)', 'devxpert-pro' ),
			'W' => __( 'week(s)', 'devxpert-pro' ),
			'M' => __( 'month(s)', 'devxpert-pro' ),
			'Y' => __( 'year(s)', 'devxpert-pro' ),
		);

		return $interval . ' ' . ( $units[ strtoupper( $unit ) ] ?? $unit );
	}
}
