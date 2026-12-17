<?php
/**
 * Ability: learndash/manage-course
 *
 * Omnibus create/update for courses, keyed on an `action` enum (D17). One tool
 * instead of two keeps the agent-facing surface small while the schema still
 * makes the distinction explicit.
 *
 * LearnDash exposes no `learndash_insert_course()` — a course is a
 * `wp_insert_post()` plus a settings blob. The settings half MUST go through
 * `learndash_update_setting()`, which special-cases roughly twenty keys and
 * mirrors them into separate top-level post meta (`_ld_price_type`,
 * `_ld_certificate`, `course_points`, …). Writing the `_sfwd-courses` array
 * directly would leave those mirrors stale and the course subtly misconfigured.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Courses
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Courses;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Course extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-course',
			'slug_label'     => __( 'LearnDash Manage Course', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-course',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash course', 'devxpert-pro' ),
				'description'         => __( 'Create a new course or update an existing one. Set action=create with a title, or action=update with a course_id. Post fields (title, content, status, author) and LearnDash settings can both be set; settings are written through LearnDash\'s own accessor so mirrored meta stays consistent. Common setting keys: course_price_type (open, free, paynow, subscribe, closed), course_price, course_access_list, course_prerequisite_enabled, course_disable_lesson_progression, certificate. Use get-course first to see the current settings for a course.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'     => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create requires title. update requires course_id.',
						),
						'course_id'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update. Ignored for create.',
						),
						'title'      => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'Course title. Required for action=create.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'Course description / body content.',
						),
						'excerpt'    => array(
							'type'        => 'string',
							'description' => 'Short course summary.',
						),
						'status'     => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private' ),
							'description' => 'Post status. Defaults to draft on create.',
						),
						'slug'       => array(
							'type'        => 'string',
							'description' => 'URL slug. Auto-generated from the title when omitted.',
						),
						'author'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Owning user id. Defaults to the current user on create.',
						),
						'menu_order' => array(
							'type'        => 'integer',
							'description' => 'Ordering weight within the catalogue.',
						),
						'settings'   => array(
							'type'                 => 'object',
							'additionalProperties' => true,
							'description'          => 'LearnDash course settings as key => value, without the `sfwd-courses_` prefix. Only the keys supplied are written; omitted keys are left untouched.',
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
						'sub_group' => 'courses',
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
			$action = trim( (string) ( $input['action'] ?? '' ) );
			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return LearnDash_Guard::failure(
					__( 'action must be either "create" or "update".', 'devxpert-pro' ),
					'learndash_invalid_action'
				);
			}

			$slug = LearnDash_Guard::post_type( 'course' );
			if ( '' === $slug ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_get_post_type_slug()' );
			}

			$payload = LearnDash_Guard::post_payload( $input );

			if ( 'create' === $action ) {
				if ( '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
					return LearnDash_Guard::failure(
						__( 'A non-empty title is required to create a course.', 'devxpert-pro' ),
						'learndash_missing_title'
					);
				}

				$payload['post_type']   = $slug;
				$payload['post_status'] = $payload['post_status'] ?? 'draft';

				$course_id = wp_insert_post( $payload, true );
			} else {
				$course_id = (int) ( $input['course_id'] ?? 0 );
				$existing  = LearnDash_Guard::resolve_post( $course_id, 'course' );

				if ( null === $existing ) {
					return LearnDash_Guard::not_found_envelope( 'course', $course_id );
				}

				if ( empty( $payload ) && empty( $input['settings'] ) ) {
					return LearnDash_Guard::failure(
						__( 'Nothing to update — supply at least one post field or a settings object.', 'devxpert-pro' ),
						'learndash_empty_update'
					);
				}

				if ( ! empty( $payload ) ) {
					$payload['ID'] = $course_id;
					$course_id     = wp_update_post( $payload, true );
				}
			}

			if ( is_wp_error( $course_id ) ) {
				return LearnDash_Guard::to_envelope( $course_id );
			}

			$course_id = (int) $course_id;
			$course    = LearnDash_Guard::resolve_post( $course_id, 'course' );

			if ( null === $course ) {
				return LearnDash_Guard::failure(
					__( 'The course was written but could not be read back. Check the WordPress debug log.', 'devxpert-pro' ),
					'learndash_write_readback_failed'
				);
			}

			$written = array();
			if ( ! empty( $input['settings'] ) && is_array( $input['settings'] ) ) {
				$written = LearnDash_Guard::apply_settings( $course, $input['settings'] );
			}

			return LearnDash_Guard::success(
				array(
					'action'           => $action,
					'course'           => LearnDash_Guard::summarize_post( $course ),
					'settings_written' => $written,
					'settings'         => LearnDash_Guard::settings_of( $course ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
