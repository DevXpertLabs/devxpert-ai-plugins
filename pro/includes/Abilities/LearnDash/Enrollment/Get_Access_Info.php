<?php
/**
 * Ability: learndash/get-access-info
 *
 * Answers "can this learner actually open this course, and why".
 *
 * Access in LearnDash is not one flag. A learner can hold direct enrolment, or
 * inherit access from a group, or the course can be open to everyone; and any
 * of those can be overridden by an expiry date that has passed. Reporting only
 * `sfwd_lms_has_access()` would answer the question without explaining it,
 * which is exactly the case where an agent then guesses wrong about what to do
 * next. So this returns the verdict alongside each contributing signal.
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

final class Get_Access_Info extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-access-info',
			'slug_label'     => __( 'LearnDash Get Access Info', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-access-info',
			'args'           => array(
				'label'               => __( 'Explain a learner\'s access to a LearnDash course', 'devxpert-pro' ),
				'description'         => __( 'Report whether a learner can open a course, and why. Returns the overall verdict plus the signals behind it: whether they are directly enrolled, whether access comes from a group instead, when access started, when it expires and whether it already has. Access can be granted three different ways and revoked by expiry, so a bare yes/no would not tell you what to change. Use this before enroll-user or unenroll-user.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'course_id' ),
					'properties' => array(
						'user'      => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'course_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The course post id.',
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

			$course_id = (int) ( $input['course_id'] ?? 0 );
			$course    = LearnDash_Guard::resolve_post( $course_id, 'course' );

			if ( null === $course ) {
				return LearnDash_Guard::not_found_envelope( 'course', $course_id );
			}

			$user_id = (int) $user->ID;

			$has_access = function_exists( 'sfwd_lms_has_access' )
				? (bool) \sfwd_lms_has_access( $course_id, $user_id )
				: null;

			$access_from = function_exists( 'ld_course_access_from' )
				? \ld_course_access_from( $course_id, $user_id )
				: null;

			$expires_on = function_exists( 'ld_course_access_expires_on' )
				? \ld_course_access_expires_on( $course_id, $user_id )
				: null;

			$expired = function_exists( 'ld_course_access_expired' )
				? (bool) \ld_course_access_expired( $course_id, $user_id )
				: null;

			$via_group = function_exists( 'learndash_user_group_enrolled_to_course' )
				? (bool) \learndash_user_group_enrolled_to_course( $user_id, $course_id )
				: null;

			$direct = null;
			if ( function_exists( 'learndash_get_user_courses_from_meta' ) ) {
				$direct = in_array(
					$course_id,
					array_map( 'intval', (array) \learndash_get_user_courses_from_meta( $user_id ) ),
					true
				);
			}

			$price_type = function_exists( 'learndash_get_setting' )
				? (string) \learndash_get_setting( $course, 'course_price_type' )
				: '';

			return LearnDash_Guard::success(
				array(
					'user'              => LearnDash_Guard::summarize_user( $user ),
					'course'            => LearnDash_Guard::summarize_post( $course ),
					'has_access'        => $has_access,
					'enrolled_directly' => $direct,
					'access_via_group'  => $via_group,
					'course_is_open'    => 'open' === $price_type,
					'price_type'        => $price_type,
					'access_from'       => $this->stamp( $access_from ),
					'expires_on'        => $this->stamp( $expires_on ),
					'expired'           => $expired,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * Render a LearnDash timestamp as both epoch and a readable UTC string.
	 *
	 * @param mixed $value Raw timestamp, or something falsy.
	 * @return array<string, mixed>|null
	 */
	private function stamp( $value ): ?array {
		$value = (int) $value;

		if ( $value <= 0 ) {
			return null;
		}

		return array(
			'timestamp' => $value,
			'utc'       => gmdate( 'Y-m-d H:i:s', $value ),
		);
	}
}
