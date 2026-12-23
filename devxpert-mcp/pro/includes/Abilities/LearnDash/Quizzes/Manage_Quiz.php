<?php
/**
 * Ability: learndash/manage-quiz
 *
 * Omnibus create/update for quizzes, keyed on an `action` enum (D17).
 *
 * LearnDash exposes no `learndash_insert_quiz()` — a quiz is a
 * `wp_insert_post()` plus a settings blob. The settings half MUST go through
 * `learndash_update_setting()`, which special-cases roughly twenty keys and
 * mirrors them into separate top-level post meta. Writing the blob directly
 * would leave those mirrors stale.
 *
 * Creating a quiz does not place it in a course outline. Quizzes can sit under a course, a lesson or a topic.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Quizzes
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Quizzes;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Quiz extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-quiz',
			'slug_label'     => __( 'LearnDash Manage Quiz', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-quiz',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash quiz', 'devxpert-mcp' ),
				'description'         => __( 'Create a new quiz or update an existing one. Set action=create with a title, or action=update with a quiz_id. A newly created quiz is NOT attached to anything — call attach-step afterwards, with a course, lesson or topic as parent_id. Questions are managed separately with manage-question. Common setting keys: passingpercentage, certificate, repeats (retry limit), retry_restrictions, quiz_materials_enabled, quiz_materials, forcedTimer, timeLimit, showReviewQuestion, quiz_resume.', 'devxpert-mcp' ),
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
							'description' => 'create requires title. update requires quiz_id.',
						),
						'quiz_id'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update. Ignored for create.',
						),
						'title'      => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'Quiz title. Required for action=create.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'Quiz body content.',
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
						'sub_group' => 'quizzes',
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
			return LearnDash_Guard::manage_post( 'quiz', 'quiz', $input );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
