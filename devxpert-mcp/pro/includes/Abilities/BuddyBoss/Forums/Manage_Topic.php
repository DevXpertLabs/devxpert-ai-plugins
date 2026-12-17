<?php
/**
 * Ability: buddyboss/manage-topic
 *
 * Create and update discussion topics.
 *
 * Split from `act-on-topic` on a deliberate line: this writes a topic's
 * CONTENT — where it lives, what it says, who wrote it — while the actions
 * ability toggles its STATE. They use different routes, take different
 * parameters and have different consequences, and folding them together behind
 * one `action` enum would have produced a tool whose arguments were valid only
 * in unrelated combinations.
 *
 * Creating a topic in a category is rejected up front. bbPress treats a category
 * as a container and refuses topics posted directly into one, but the REST layer
 * reports that as a generic failure well after the fact — checking first means
 * the caller is told the actual reason and pointed at `list-forums`, which marks
 * categories.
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

final class Manage_Topic extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-topic',
			'slug_label'     => __( 'BuddyBoss Manage Topic', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-topic',
			'args'           => array(
				'label'               => __( 'Create or update a discussion topic', 'devxpert-pro' ),
				'description'         => __( 'Creates a topic in a forum or updates an existing one — title, body, forum, author, status and tags. Use act-on-topic instead to close, sticky, spam or trash a topic; this ability writes what a topic says, that one changes what state it is in. Topics are always attributed to the account running this — BuddyBoss strips the author field from its write routes, so a topic cannot be posted on behalf of another member. Topics cannot be created in a forum marked as a category, which list-forums reports: bbPress treats categories as containers and rejects them, so this checks before writing rather than letting the request fail obscurely.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'   => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create needs forum_id, title and content. update needs topic_id plus whatever changes.',
						),
						'topic_id' => array(
							'type'        => 'integer',
							'description' => 'Required for update. See list-topics.',
						),
						'forum_id' => array(
							'type'        => 'integer',
							'description' => 'Required for create; on update it moves the topic to another forum. See list-forums.',
						),
						'title'    => array(
							'type'        => 'string',
							'description' => 'The topic title.',
						),
						'content'  => array(
							'type'        => 'string',
							'description' => 'The opening post. Accepts HTML.',
						),
						'status'   => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'private', 'hidden' ),
							'description' => 'Topic visibility.',
						),
						// No `author`: BuddyBoss strips it from both the create and
						// update argument sets (get_endpoint_args_for_item_schema
						// unsets it for CREATABLE and EDITABLE alike), so a topic is
						// always attributed to whoever is calling. Offering the
						// parameter would be a promise the route cannot keep.
						'tags'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Topic tags. Replaces the existing set on update.',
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
			$action = (string) ( $input['action'] ?? '' );

			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be create or update.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			$params = array();

			foreach ( array( 'title', 'content', 'status' ) as $key ) {
				$value = (string) ( $input[ $key ] ?? '' );
				if ( '' !== $value ) {
					$params[ $key ] = $value;
				}
			}

			if ( ! empty( $input['tags'] ) ) {
				$params['topic_tags'] = array_values( array_map( 'strval', (array) $input['tags'] ) );
			}

			if ( 'create' === $action ) {
				$forum_id = (int) ( $input['forum_id'] ?? 0 );

				if ( $forum_id <= 0 || '' === (string) ( $input['title'] ?? '' ) || '' === (string) ( $input['content'] ?? '' ) ) {
					return BuddyBoss_Guard::failure(
						__( 'create needs forum_id, title and content.', 'devxpert-pro' ),
						'devxpert_missing_parameters'
					);
				}

				$category_check = $this->reject_if_category( $forum_id );
				if ( null !== $category_check ) {
					return $category_check;
				}

				$params['parent'] = $forum_id;

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'POST', 'topics', $params )
				);
			} else {
				$topic_id = (int) ( $input['topic_id'] ?? 0 );

				if ( $topic_id <= 0 ) {
					return BuddyBoss_Guard::failure(
						__( 'update needs topic_id. Use list-topics to find it.', 'devxpert-pro' ),
						'devxpert_missing_topic_id'
					);
				}

				if ( ! empty( $input['forum_id'] ) ) {
					$category_check = $this->reject_if_category( (int) $input['forum_id'] );
					if ( null !== $category_check ) {
						return $category_check;
					}

					$params['parent'] = (int) $input['forum_id'];
				}

				if ( empty( $params ) ) {
					return BuddyBoss_Guard::failure(
						__( 'Nothing to update — pass at least one of title, content, forum_id, status or tags.', 'devxpert-pro' ),
						'devxpert_nothing_to_update'
					);
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'PUT', 'topics/' . $topic_id, $params )
				);
			}

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			return BuddyBoss_Guard::success(
				array(
					'action' => $action,
					'topic'  => Forum_Shapes::topic( $raw ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Refuse a forum that is a category, before the write is attempted.
	 *
	 * @param int $forum_id Target forum.
	 * @return array<string, mixed>|null Failure envelope, or null to proceed.
	 */
	private function reject_if_category( int $forum_id ): ?array {
		if ( ! function_exists( 'bbp_is_forum_category' ) ) {
			return null;
		}

		if ( ! \bbp_is_forum_category( $forum_id ) ) {
			return null;
		}

		return BuddyBoss_Guard::failure(
			sprintf(
				/* translators: %d: the forum id */
				__( 'Forum %d is a category, and bbPress does not allow topics directly inside one. Use list-forums to find a child forum of it — categories are marked with is_forum_category.', 'devxpert-pro' ),
				$forum_id
			),
			'devxpert_forum_is_category'
		);
	}
}
