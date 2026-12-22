<?php
/**
 * Ability: buddyboss/manage-forum
 *
 * Create and update forums. **The one deliberate REST exception in this suite.**
 *
 * Every other ability here dispatches through `rest_do_request()` precisely
 * because BuddyBoss's PHP write functions perform no authorization — the guards
 * live in the controllers' permission callbacks. This ability cannot do that,
 * because there is no route to call: `class-bp-rest-forums-endpoint.php`
 * registers READABLE on `/forums` and `/forums/:id` and EDITABLE only on
 * `/forums/subscribe/:id`. No POST, no PUT, no DELETE. Forums are writable in
 * bbPress and simply not exposed.
 *
 * **So the capability check that is free everywhere else is hand-written here,
 * and that is the cost of the exception rather than an oversight.**
 * `bbp_insert_forum()` will create a forum for anyone who calls it, so this
 * checks bbPress's own meta capabilities first: `publish_forums` to create, and
 * `edit_forum` against the specific target id to update. The second is the
 * important one — it is an object capability, so checking a generic
 * `edit_forums` instead would authorize editing forums this user cannot touch.
 *
 * Deletion is deliberately absent. `bbp_delete_forum()` cascades through
 * `bbp_delete_forum_topics()` into every topic and reply the forum contains — a
 * very large radius for a rare, structural operation that is better done in
 * wp-admin where the consequences are visible. Stated here rather than silently
 * omitted, so an agent told to delete a forum learns why it cannot.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Forums
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Forums;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Forum extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-forum',
			'slug_label'     => __( 'BuddyBoss Manage Forum', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-forum',
			'args'           => array(
				'label'               => __( 'Create or update a forum', 'devxpert-mcp' ),
				'description'         => __( 'Creates a forum or updates an existing one — title, description, parent, status, type and whether it is open or closed. Set type=category to make a container that holds other forums but accepts no topics of its own. Forums CANNOT be deleted through this suite: deleting one cascades into every topic and reply inside it, which is better done in wp-admin where the scale of it is visible. This ability writes the forum post type directly because BuddyBoss exposes no write route for forums, so unlike the rest of this group it performs its own bbPress capability checks.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'      => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create needs title. update needs forum_id.',
						),
						'forum_id'    => array(
							'type'        => 'integer',
							'description' => 'Required for update. See list-forums.',
						),
						'title'       => array(
							'type'        => 'string',
							'description' => 'The forum name.',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'The forum description.',
						),
						'parent_id'   => array(
							'type'        => 'integer',
							'description' => 'Nest under this forum. 0 for top level.',
						),
						'status'      => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'private', 'hidden' ),
							'default'     => 'publish',
							'description' => 'Visibility. private is members-only; hidden is moderators-only.',
						),
						'type'        => array(
							'type'        => 'string',
							'enum'        => array( 'forum', 'category' ),
							'description' => 'A category holds forums but accepts no topics directly.',
						),
						'closed'      => array(
							'type'        => 'boolean',
							'description' => 'true stops new topics being posted.',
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
						'sub_group' => 'forums',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'forums' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			if ( ! function_exists( 'bbp_insert_forum' ) ) {
				return BuddyBoss_Guard::failure(
					__( 'bbPress forum functions are unavailable, so forums cannot be written on this site.', 'devxpert-mcp' ),
					'devxpert_bbpress_unavailable'
				);
			}

			$action = (string) ( $input['action'] ?? '' );

			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be create or update. Forums cannot be deleted through this suite.', 'devxpert-mcp' ),
					'devxpert_invalid_action'
				);
			}

			$forum_id = (int) ( $input['forum_id'] ?? 0 );

			// The hand-rolled half of the exception. No controller ran a
			// permission callback on the way in, so the meta caps are checked
			// here or they are not checked at all.
			$capability_error = 'create' === $action
				? $this->check_create_capability()
				: $this->check_edit_capability( $forum_id );

			if ( null !== $capability_error ) {
				return $capability_error;
			}

			$post = array();

			$title = (string) ( $input['title'] ?? '' );
			if ( '' !== $title ) {
				$post['post_title'] = $title;
			}

			if ( array_key_exists( 'description', $input ) ) {
				$post['post_content'] = (string) $input['description'];
			}

			if ( array_key_exists( 'parent_id', $input ) ) {
				$post['post_parent'] = (int) $input['parent_id'];
			}

			$status = (string) ( $input['status'] ?? '' );
			if ( '' !== $status ) {
				$post['post_status'] = $status;
			}

			if ( 'create' === $action ) {
				if ( '' === $title ) {
					return BuddyBoss_Guard::failure(
						__( 'create needs a title.', 'devxpert-mcp' ),
						'devxpert_missing_title'
					);
				}

				$post['post_status'] = $post['post_status'] ?? 'publish';

				$new_id = \bbp_insert_forum( $post );
			} else {
				if ( $forum_id <= 0 ) {
					return BuddyBoss_Guard::failure(
						__( 'update needs forum_id. Use list-forums to find it.', 'devxpert-mcp' ),
						'devxpert_missing_forum_id'
					);
				}

				if ( 'forum' !== get_post_type( $forum_id ) ) {
					return BuddyBoss_Guard::not_found_envelope( 'forum', $forum_id );
				}

				$post['forum_id'] = $forum_id;

				$new_id = \bbp_insert_forum( $post );
			}

			if ( empty( $new_id ) || is_wp_error( $new_id ) ) {
				return BuddyBoss_Guard::failure(
					is_wp_error( $new_id )
						? $new_id->get_error_message()
						: __( 'bbPress did not return a forum id.', 'devxpert-mcp' ),
					'devxpert_forum_write_failed'
				);
			}

			$new_id = (int) $new_id;

			$this->apply_type( $new_id, $input );
			$this->apply_closed( $new_id, $input );

			// Read the result back through the REST route rather than reporting
			// what was sent. bbPress normalises titles, resolves the parent and
			// derives the counts, so echoing the input would describe a forum
			// that may differ from the one that now exists.
			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'forums/' . $new_id )
			);

			$forum = null;
			if ( ! empty( $envelope['success'] ) ) {
				$raw   = (array) $envelope['data'];
				$raw   = isset( $raw[0] ) ? (array) $raw[0] : $raw;
				$forum = array(
					'id'                => $new_id,
					'title'             => Forum_Shapes::text( $raw['title'] ?? null ),
					'parent_id'         => isset( $raw['parent'] ) ? (int) $raw['parent'] : 0,
					'status'            => $raw['status'] ?? null,
					'is_forum_category' => ! empty( $raw['is_forum_category'] ),
					'is_closed'         => ! empty( $raw['is_closed'] ),
					'link'              => $raw['link'] ?? null,
				);
			}

			return BuddyBoss_Guard::success(
				array(
					'action'   => $action,
					'forum_id' => $new_id,
					'forum'    => $forum,
					'note'     => __( 'Forums are written directly through bbPress because BuddyBoss registers no forum write route. Deletion is not available here.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * bbPress capability to create a forum.
	 *
	 * @return array<string, mixed>|null
	 */
	private function check_create_capability(): ?array {
		if ( current_user_can( 'publish_forums' ) ) {
			return null;
		}

		return BuddyBoss_Guard::failure(
			__( 'You do not have bbPress\'s publish_forums capability, which is required to create a forum.', 'devxpert-mcp' ),
			'devxpert_cannot_create_forum'
		);
	}

	/**
	 * bbPress capability to edit one specific forum.
	 *
	 * Checked against the target id, not generically: `edit_forum` is a meta
	 * capability that bbPress maps per object, so a generic check would approve
	 * edits to forums this user has no rights over.
	 *
	 * @param int $forum_id Target forum.
	 * @return array<string, mixed>|null
	 */
	private function check_edit_capability( int $forum_id ): ?array {
		if ( $forum_id > 0 && current_user_can( 'edit_forum', $forum_id ) ) {
			return null;
		}

		return BuddyBoss_Guard::failure(
			sprintf(
				/* translators: %d: forum id */
				__( 'You do not have bbPress\'s edit_forum capability for forum %d.', 'devxpert-mcp' ),
				$forum_id
			),
			'devxpert_cannot_edit_forum'
		);
	}

	/**
	 * Apply the forum/category distinction.
	 *
	 * @param int                  $forum_id Forum id.
	 * @param array<string, mixed> $input    Ability input.
	 * @return void
	 */
	private function apply_type( int $forum_id, array $input ): void {
		$type = (string) ( $input['type'] ?? '' );

		if ( '' === $type ) {
			return;
		}

		if ( 'category' === $type && function_exists( 'bbp_categorize_forum' ) ) {
			\bbp_categorize_forum( $forum_id );
			return;
		}

		if ( 'forum' === $type && function_exists( 'bbp_normalize_forum' ) ) {
			\bbp_normalize_forum( $forum_id );
		}
	}

	/**
	 * Apply the open/closed state.
	 *
	 * @param int                  $forum_id Forum id.
	 * @param array<string, mixed> $input    Ability input.
	 * @return void
	 */
	private function apply_closed( int $forum_id, array $input ): void {
		if ( ! array_key_exists( 'closed', $input ) ) {
			return;
		}

		if ( ! empty( $input['closed'] ) ) {
			if ( function_exists( 'bbp_close_forum' ) ) {
				\bbp_close_forum( $forum_id );
			}
			return;
		}

		if ( function_exists( 'bbp_open_forum' ) ) {
			\bbp_open_forum( $forum_id );
		}
	}
}
