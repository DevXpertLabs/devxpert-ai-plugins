<?php
/**
 * Ability: learndash/set-enrollment-date
 *
 * Backdates or forward-dates when a learner's access to a course began.
 *
 * This is not cosmetic. LearnDash computes drip-feed release and access expiry
 * relative to the enrolment date, so moving it can make lessons appear or
 * disappear for that learner and can expire their access immediately. The
 * response therefore reports the recomputed expiry alongside the new date,
 * rather than confirming the write and leaving the consequence to be
 * discovered.
 *
 * Goes through `Product::set_enrollment_date()` so both the enrolment meta and
 * the reporting mirror LearnDash keeps for it stay in step.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Enrollment
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Enrollment;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Set_Enrollment_Date extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'set-enrollment-date',
			'slug_label'     => __( 'LearnDash Set Enrollment Date', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/set-enrollment-date',
			'args'           => array(
				'label'               => __( 'Change when a learner\'s LearnDash enrolment started', 'devxpert-mcp' ),
				'description'         => __( 'Set the date a learner\'s access to a course began. Accepts either a Unix timestamp or a UTC date string like 2026-01-31 or 2026-01-31 09:00:00. This is not cosmetic: LearnDash computes drip-feed lesson release and access expiry from this date, so backdating can release lessons early and can expire access immediately. The response reports the recomputed expiry and whether access is now expired. The learner must already be enrolled — use enroll-user first.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'product_id', 'enrolled_at' ),
					'properties' => array(
						'user'        => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'product_id'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'A course post id or a group post id.',
						),
						'enrolled_at' => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'Unix timestamp, or a UTC date string such as 2026-01-31 or 2026-01-31 09:00:00.',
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
						'sub_group' => 'enrollment',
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

		try {
			list( $user, $error ) = LearnDash_Guard::require_user( $input );
			if ( null !== $error ) {
				return $error;
			}

			$product_id = (int) ( $input['product_id'] ?? 0 );
			$post       = get_post( $product_id );

			if ( ! $post instanceof \WP_Post ) {
				return LearnDash_Guard::not_found_envelope( 'course or group', $product_id );
			}

			$product = LearnDash_Guard::product( $product_id );
			if ( null === $product ) {
				return LearnDash_Guard::product_unavailable_envelope( $product_id );
			}

			if ( ! $product->user_has_access( $user ) ) {
				return LearnDash_Guard::failure(
					__( 'That learner is not enrolled, so there is no enrolment date to change. Use enroll-user first.', 'devxpert-mcp' ),
					'learndash_not_enrolled'
				);
			}

			$timestamp = $this->to_timestamp( $input['enrolled_at'] ?? '' );

			if ( null === $timestamp ) {
				return LearnDash_Guard::failure(
					__( 'enrolled_at could not be read as a date. Pass a Unix timestamp, or a UTC string such as 2026-01-31 or 2026-01-31 09:00:00.', 'devxpert-mcp' ),
					'learndash_invalid_date'
				);
			}

			$previous = $product->get_enrollment_date( $user );

			$product->set_enrollment_date( $user, $timestamp );

			$course_id  = LearnDash_Guard::post_type( 'course' ) === $post->post_type ? $product_id : 0;
			$expires_on = null;
			$expired    = null;

			if ( $course_id > 0 ) {
				if ( function_exists( 'ld_course_access_expires_on' ) ) {
					$raw        = (int) \ld_course_access_expires_on( $course_id, (int) $user->ID );
					$expires_on = $raw > 0 ? gmdate( 'Y-m-d H:i:s', $raw ) : null;
				}
				if ( function_exists( 'ld_course_access_expired' ) ) {
					$expired = (bool) \ld_course_access_expired( $course_id, (int) $user->ID );
				}
			}

			return LearnDash_Guard::success(
				array(
					'user'           => LearnDash_Guard::summarize_user( $user ),
					'product'        => LearnDash_Guard::summarize_post( $post ),
					'previous'       => null !== $previous ? gmdate( 'Y-m-d H:i:s', (int) $previous ) : null,
					'enrolled_at'    => gmdate( 'Y-m-d H:i:s', $timestamp ),
					'timestamp'      => $timestamp,
					'expires_on'     => $expires_on,
					'access_expired' => $expired,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * Read a timestamp or UTC date string into an epoch second.
	 *
	 * @param mixed $value Caller-supplied value.
	 * @return int|null Null when unparseable.
	 */
	private function to_timestamp( $value ): ?int {
		if ( is_numeric( $value ) ) {
			$stamp = (int) $value;
			return $stamp > 0 ? $stamp : null;
		}

		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}

		$stamp = strtotime( $value . ' UTC' );
		if ( false === $stamp ) {
			$stamp = strtotime( $value );
		}

		return is_int( $stamp ) && $stamp > 0 ? $stamp : null;
	}
}
