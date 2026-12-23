<?php
/**
 * Ability: learndash/get-user-certificate-links
 *
 * Lists the certificates a learner has earned.
 *
 * There is no such thing as an issued certificate in LearnDash — no table, no
 * post, no meta. A certificate is computed on demand from a nonce'd permalink
 * that only resolves once the learner has completed the course or passed the
 * quiz. So this enumerates their completed work, filters to the items that
 * actually carry a template, and asks LearnDash for each link.
 *
 * The link getters build their nonce from `get_current_user_id()`, so a link
 * generated for somebody else may not validate for them. That is a property
 * of LearnDash rather than of this ability, and it is reported rather than
 * hidden.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Certificates
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Certificates;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_User_Certificate_Links extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-user-certificate-links',
			'slug_label'     => __( 'LearnDash Get User Certificate Links', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-user-certificate-links',
			'args'           => array(
				'label'               => __( 'List the certificates a LearnDash learner has earned', 'devxpert-mcp' ),
				'description'         => __( 'List the certificate links a learner has earned across their courses, quizzes and groups. LearnDash does not store issued certificates anywhere — each is generated on demand from a signed link that only exists once the learner has completed the work — so this computes them. Note the links are signed for the CURRENT user, so a link generated on someone else\'s behalf may not validate when they open it; use it to confirm a certificate exists rather than as a URL to hand out.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user' ),
					'properties' => array(
						'user' => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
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
						'sub_group' => 'certificates',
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

		if ( ! LearnDash_Guard::has_certificate_builder() ) {
			return LearnDash_Guard::addon_required_envelope( 'Certificate Builder' );
		}

		try {
			list( $user, $error ) = LearnDash_Guard::require_user( $input );
			if ( null !== $error ) {
				return $error;
			}

			$user_id = (int) $user->ID;
			$rows    = array();

			if ( function_exists( 'learndash_user_get_enrolled_courses' ) && function_exists( 'learndash_get_course_certificate_link' ) ) {
				foreach ( (array) \learndash_user_get_enrolled_courses( $user_id ) as $course_id ) {
					$course_id = (int) $course_id;
					$course    = LearnDash_Guard::resolve_post( $course_id, 'course' );

					if ( null === $course ) {
						continue;
					}

					$link = (string) \learndash_get_course_certificate_link( $course_id, $user_id );

					if ( '' !== $link ) {
						$rows[] = array(
							'type'  => 'course',
							'id'    => $course_id,
							'title' => (string) $course->post_title,
							'link'  => $link,
						);
					}
				}
			}

			if ( function_exists( 'learndash_get_certificate_link' ) ) {
				$attempts = get_user_meta( $user_id, '_sfwd-quizzes', true );
				$seen     = array();

				foreach ( is_array( $attempts ) ? $attempts : array() as $attempt ) {
					if ( ! is_array( $attempt ) || empty( $attempt['quiz'] ) || empty( $attempt['pass'] ) ) {
						continue;
					}

					$quiz_id = (int) $attempt['quiz'];
					if ( isset( $seen[ $quiz_id ] ) ) {
						continue;
					}
					$seen[ $quiz_id ] = true;

					$quiz = LearnDash_Guard::resolve_post( $quiz_id, 'quiz' );
					if ( null === $quiz ) {
						continue;
					}

					$link = (string) \learndash_get_certificate_link( $quiz_id, $user_id, true );

					if ( '' !== $link ) {
						$rows[] = array(
							'type'  => 'quiz',
							'id'    => $quiz_id,
							'title' => (string) $quiz->post_title,
							'link'  => $link,
						);
					}
				}
			}

			return LearnDash_Guard::success(
				array(
					'user'         => LearnDash_Guard::summarize_user( $user ),
					'certificates' => $rows,
					'total'        => count( $rows ),
					'note'         => __( 'Links are signed for the current user. Treat them as confirmation that a certificate exists rather than as URLs to send to the learner.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
