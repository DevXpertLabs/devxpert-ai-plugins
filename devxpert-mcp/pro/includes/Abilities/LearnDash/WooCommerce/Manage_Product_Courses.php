<?php
/**
 * Ability: learndash/manage-product-courses
 *
 * Changes what a WooCommerce product grants.
 *
 * Reach worth knowing: this decides what every FUTURE purchase of the
 * product unlocks. It does not retroactively grant or revoke anything for
 * people who already bought it — LearnDash enrols them at order completion —
 * so removing a course here leaves existing customers enrolled, and adding
 * one does not reach them. The response says so rather than leaving it to be
 * discovered from a support ticket.
 *
 * Incremental, like the group abilities: the meta is a whole list, so it is
 * read, merged and written back.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/WooCommerce
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\WooCommerce;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Product_Courses extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-product-courses',
			'slug_label'     => __( 'LearnDash Manage Product Courses', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-product-courses',
			'args'           => array(
				'label'               => __( 'Change which LearnDash courses a WooCommerce product grants', 'devxpert-mcp' ),
				'description'         => __( 'Add or remove the LearnDash courses and groups a WooCommerce product grants. Pass add_courses, remove_courses, add_groups and/or remove_groups as arrays of post ids — this is incremental, so anything you do not mention stays linked. IMPORTANT: this only affects FUTURE purchases. Customers who already bought the product keep whatever they were enrolled in at the time; removing a course here does not revoke their access, and adding one does not grant it to them. Use enroll-user or unenroll-user for existing customers.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'product_id' ),
					'properties' => array(
						'product_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The WooCommerce product post id.',
						),
						'add_courses'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Course post ids the product should grant.',
						),
						'remove_courses' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Course post ids to unlink.',
						),
						'add_groups'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Group post ids the product should grant.',
						),
						'remove_groups'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Group post ids to unlink.',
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
						'sub_group' => 'woocommerce',
						'tab_group' => LearnDash_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = LearnDash_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		if ( ! LearnDash_Guard::has_woocommerce_integration() ) {
			return LearnDash_Guard::addon_required_envelope( 'WooCommerce Integration' );
		}

		try {
			$product_id = (int) ( $input['product_id'] ?? 0 );
			$product    = get_post( $product_id );

			if ( ! $product instanceof \WP_Post || 'product' !== $product->post_type ) {
				return LearnDash_Guard::not_found_envelope( 'product', $product_id );
			}

			$add_courses    = array_map( 'intval', (array) ( $input['add_courses'] ?? array() ) );
			$remove_courses = array_map( 'intval', (array) ( $input['remove_courses'] ?? array() ) );
			$add_groups     = array_map( 'intval', (array) ( $input['add_groups'] ?? array() ) );
			$remove_groups  = array_map( 'intval', (array) ( $input['remove_groups'] ?? array() ) );

			if ( empty( $add_courses ) && empty( $remove_courses ) && empty( $add_groups ) && empty( $remove_groups ) ) {
				return LearnDash_Guard::failure(
					__( 'Supply at least one of add_courses, remove_courses, add_groups or remove_groups. Nothing was given, so there was nothing to do.', 'devxpert-mcp' ),
					'learndash_empty_update'
				);
			}

			// Reject bad ids before writing — a stored id that is not a course
			// grants nothing and is invisible until a customer complains.
			foreach ( array(
				'course' => $add_courses,
				'group'  => $add_groups,
			) as $key => $ids ) {
				$bad = array();
				foreach ( $ids as $candidate ) {
					if ( null === LearnDash_Guard::resolve_post( $candidate, $key ) ) {
						$bad[] = $candidate;
					}
				}

				if ( ! empty( $bad ) ) {
					return LearnDash_Guard::failure(
						sprintf(
							/* translators: 1: comma-separated post ids, 2: expected entity type */
							__( 'These ids are not a %2$s on this site: %1$s. Nothing was changed.', 'devxpert-mcp' ),
							implode( ', ', $bad ),
							$key
						),
						'learndash_invalid_grant_target'
					);
				}
			}

			$before_courses = LearnDash_Guard::product_grants( $product_id, LearnDash_Guard::WC_RELATED_COURSE_META );
			$before_groups  = LearnDash_Guard::product_grants( $product_id, LearnDash_Guard::WC_RELATED_GROUP_META );

			$courses = LearnDash_Guard::merge_ids( $before_courses, $add_courses, $remove_courses );
			$groups  = LearnDash_Guard::merge_ids( $before_groups, $add_groups, $remove_groups );

			update_post_meta( $product_id, LearnDash_Guard::WC_RELATED_COURSE_META, $courses );
			update_post_meta( $product_id, LearnDash_Guard::WC_RELATED_GROUP_META, $groups );

			return LearnDash_Guard::success(
				array(
					'product'          => array(
						'id'    => $product_id,
						'title' => (string) $product->post_title,
					),
					'previous_courses' => $before_courses,
					'previous_groups'  => $before_groups,
					'course_ids'       => $courses,
					'group_ids'        => $groups,
					'grants_nothing'   => empty( $courses ) && empty( $groups ),
					'affects'          => 'future purchases only',
					'note'             => __( 'Existing customers are unaffected: LearnDash enrols at order completion, so this does not retroactively grant or revoke access. Use enroll-user or unenroll-user for them.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
