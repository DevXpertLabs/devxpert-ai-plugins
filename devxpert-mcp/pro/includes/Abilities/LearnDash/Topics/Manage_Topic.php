<?php
/**
 * Ability: learndash/manage-topic
 *
 * Omnibus create/update for topics, keyed on an `action` enum (D17).
 *
 * LearnDash exposes no `learndash_insert_topic()` — a topic is a
 * `wp_insert_post()` plus a settings blob. The settings half MUST go through
 * `learndash_update_setting()`, which special-cases roughly twenty keys and
 * mirrors them into separate top-level post meta. Writing the blob directly
 * would leave those mirrors stale.
 *
 * Creating a topic does not place it in a course outline. Topics sit under a lesson, never directly under a course.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Topics
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Topics;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Topic extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-topic',
			'slug_label'     => __( 'LearnDash Manage Topic', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-topic',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash topic', 'devxpert-mcp' ),
				'description'         => __( 'Create a new topic or update an existing one. Set action=create with a title, or action=update with a topic_id. A newly created topic is NOT attached to a lesson — call attach-step with the lesson id as parent_id afterwards; a topic cannot hang directly off a course. Common setting keys: topic_assignment_upload, topic_assignment_points_enabled, topic_assignment_points_amount, forced_topic_time, lesson_video_enabled, lesson_video_url.', 'devxpert-mcp' ),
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
							'description' => 'create requires title. update requires topic_id.',
						),
						'topic_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update. Ignored for create.',
						),
						'title'      => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'Topic title. Required for action=create.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'Topic body content.',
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
						'sub_group' => 'topics',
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
			return LearnDash_Guard::manage_post( 'topic', 'topic', $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
