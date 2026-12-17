<?php
/**
 * Ability: learndash/unenroll-user
 *
 * Destructive tier. Revokes a learner's access to a course or group.
 *
 * Progress and quiz history are NOT deleted — LearnDash keeps them, and
 * re-enrolling the same user restores their position. That makes this
 * reversible in substance, but it still takes a paying learner's access away,
 * so it carries the same `confirm_user_email` guardrail the other destructive
 * abilities use: the email is resolved server-side from the target user and
 * compared case-insensitively, so an agent must have actually looked the
 * learner up before it can cut them off (D18).
 *
 * Unenrolling from a GROUP revokes every course that group carried, which is
 * why the response reports the full list rather than just the id it was given.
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

final class Unenroll_User extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'unenroll-user',
			'slug_label'     => __( 'LearnDash Unenroll User (destructive)', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/unenroll-user',
			'args'           => array(
				'label'               => __( 'Unenroll a user from a LearnDash course or group (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Revoke a learner\'s access to a course, or remove them from a group. DESTRUCTIVE in the sense that it takes access away — requires confirm_user_email to exactly match the target learner\'s email address. Their progress and quiz history are NOT deleted, so re-enrolling restores their position; use reset-user-progress if erasing the record is what you actually want. Removing someone from a group revokes every course that group carried, and the response lists them.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user', 'product_id', 'confirm_user_email' ),
					'properties' => array(
						'user'               => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
						'product_id'         => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'A course post id or a group post id.',
						),
						'confirm_user_email' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 254,
							'description' => "MUST equal the target learner's email address on this site. Aborts otherwise.",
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
						'sub_group' => 'enrollment-destructive',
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

			$mismatch = LearnDash_Guard::confirm_user_email(
				(string) ( $input['confirm_user_email'] ?? '' ),
				$user
			);
			if ( null !== $mismatch ) {
				return $mismatch;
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

			$had_access = $product->user_has_access( $user );

			$is_group      = LearnDash_Guard::post_type( 'group' ) === $post->post_type;
			$group_courses = array();

			if ( $is_group && function_exists( 'learndash_group_enrolled_courses' ) ) {
				$group_courses = array_values( array_map( 'intval', (array) \learndash_group_enrolled_courses( $product_id ) ) );
			}

			if ( $had_access ) {
				$product->unenroll( $user );
			}

			return LearnDash_Guard::success(
				array(
					'user'            => LearnDash_Guard::summarize_user( $user ),
					'product'         => LearnDash_Guard::summarize_post( $post ),
					'product_kind'    => $is_group ? 'group' : 'course',
					'was_enrolled'    => $had_access,
					'has_access'      => $product->user_has_access( $user ),
					'courses_revoked' => $is_group ? $group_courses : array( $product_id ),
					'progress_kept'   => true,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
