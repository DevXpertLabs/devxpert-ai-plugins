<?php
/**
 * Ability: learndash/manage-lesson
 *
 * Omnibus create/update for lessons, keyed on an `action` enum (D17).
 *
 * LearnDash exposes no `learndash_insert_lesson()` — a lesson is a
 * `wp_insert_post()` plus a settings blob. The settings half MUST go through
 * `learndash_update_setting()`, which special-cases roughly twenty keys and
 * mirrors them into separate top-level post meta. Writing the blob directly
 * would leave those mirrors stale.
 *
 * Creating a lesson does not place it in a course outline. Lessons sit directly under a course.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Lessons
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Lessons;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Lesson extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-lesson',
			'slug_label'     => __( 'LearnDash Manage Lesson', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-lesson',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash lesson', 'devxpert-pro' ),
				'description'         => __( 'Create a new lesson or update an existing one. Set action=create with a title, or action=update with a lesson_id. A newly created lesson is NOT attached to any course — call attach-step afterwards. Post fields and LearnDash settings can both be set; settings are written through LearnDash\'s own accessor so mirrored meta stays consistent. Common setting keys: lesson_assignment_upload, lesson_assignment_points_enabled, lesson_assignment_points_amount, sample_lesson (marks it a free preview), visible_after (drip-feed days), visible_after_specific_date, forced_lesson_time, lesson_video_enabled, lesson_video_url.', 'devxpert-pro' ),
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
							'description' => 'create requires title. update requires lesson_id.',
						),
						'lesson_id'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update. Ignored for create.',
						),
						'title'      => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'Lesson title. Required for action=create.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'Lesson body content.',
						),
						'excerpt'    => array(
							'type'        => 'string',
							'description' => 'Short summary.',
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
							'description' => 'Ordering weight. Course outline order is set with reorder-steps, not this.',
						),
						'settings'   => array(
							'type'                 => 'object',
							'additionalProperties' => true,
							'description'          => 'LearnDash settings as key => value, without the post-type prefix. Only the keys supplied are written; omitted keys are left untouched.',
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
						'sub_group' => 'lessons',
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
			return LearnDash_Guard::manage_post( 'lesson', 'lesson', $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
