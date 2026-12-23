<?php
/**
 * Ability: learndash/enroll-user
 *
 * Grants a learner access to a course or group.
 *
 * Goes through `LearnDash\Core\Models\Product`, the 5.x enrolment entry point,
 * rather than `ld_update_course_access()` directly. Product wraps both courses
 * and groups, dispatches to the right underlying function, and fires the
 * documented `learndash_model_product_user_enrolled` filter that other plugins
 * hook for notifications and reporting. Calling the procedural function would
 * enrol the user while skipping all of that.
 *
 * Enrolling a user into a GROUP also grants them every course assigned to that
 * group, which is a considerably wider grant than the caller may have intended
 * from a single id — so the response says which it did and how many courses
 * came with it.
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

final class Enroll_User extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'enroll-user',
			'slug_label'     => __( 'LearnDash Enroll User', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/enroll-user',
			'args'           => array(
				'label'               => __( 'Enroll a user in a LearnDash course or group', 'devxpert-mcp' ),
				'description'         => __( 'Give a learner access to a course, or add them to a group. Pass the learner as a user id, login or email. product_id may be either a course or a group: enrolling into a group also grants every course that group carries, which is a much wider grant than a single course, so the response reports which kind it was and how many courses came with it. Already-enrolled users are reported as unchanged rather than treated as an error. Use get-access-info first if you need to know the current state.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'product_id' ),
					'properties' => array(
						'user'       => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'product_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'A course post id or a group post id.',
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

			$already = $product->user_has_access( $user );

			if ( ! $already ) {
				$product->enroll( $user );
			}

			$is_group      = LearnDash_Guard::post_type( 'group' ) === $post->post_type;
			$group_courses = array();

			if ( $is_group && function_exists( 'learndash_group_enrolled_courses' ) ) {
				$group_courses = array_values( array_map( 'intval', (array) \learndash_group_enrolled_courses( $product_id ) ) );
			}

			return LearnDash_Guard::success(
				array(
					'user'             => LearnDash_Guard::summarize_user( $user ),
					'product'          => LearnDash_Guard::summarize_post( $post ),
					'product_kind'     => $is_group ? 'group' : 'course',
					'already_enrolled' => $already,
					'has_access'       => $product->user_has_access( $user ),
					'courses_granted'  => $is_group ? $group_courses : array( $product_id ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
