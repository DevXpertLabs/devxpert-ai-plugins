<?php
/**
 * Ability: buddyboss/manage-reply
 *
 * Create, update and moderate replies.
 *
 * Replies fold create/update and the two moderation actions into one ability,
 * where topics needed two. The reason is that the reply action enum is exactly
 * `spam` and `trash` — two toggles, no favourites, no subscriptions, no sticky —
 * so splitting them off would leave an ability with a two-value enum and no
 * shape of its own.
 *
 * `spam` is still expressed as a desired state rather than a verb, for the same
 * reason it is on topics: BuddyBoss's route toggles, so a repeated call silently
 * undoes the first one.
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

final class Manage_Reply extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-reply',
			'slug_label'     => __( 'BuddyBoss Manage Reply', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-reply',
			'args'           => array(
				'label'               => __( 'Create, edit or moderate a forum reply', 'devxpert-pro' ),
				'description'         => __( 'Posts a reply to a topic, edits an existing reply, or moderates one. action=create needs topic_id and content; action=update needs reply_id; action=moderate takes spam and trash as desired states rather than verbs, so spam=true is safe to retry and spam=false unmarks. Replies can be nested by passing reply_to with another reply\'s id. Trashing is reversible from wp-admin; there is no permanent delete here.', 'devxpert-pro' ),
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
							'enum'        => array( 'create', 'update', 'moderate' ),
							'description' => 'What to do.',
						),
						'reply_id' => array(
							'type'        => 'integer',
							'description' => 'Required for update and moderate. See get-topic.',
						),
						'topic_id' => array(
							'type'        => 'integer',
							'description' => 'Required for create — the topic being replied to.',
						),
						'content'  => array(
							'type'        => 'string',
							'description' => 'The reply body. Accepts HTML.',
						),
						'reply_to' => array(
							'type'        => 'integer',
							'description' => 'Nest under this reply id instead of replying to the topic directly.',
						),
						'spam'     => array(
							'type'        => 'boolean',
							'description' => 'moderate only. Desired state, not a toggle.',
						),
						'trash'    => array(
							'type'        => 'boolean',
							'description' => 'moderate only. true moves the reply to the trash.',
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

			if ( 'create' === $action ) {
				return $this->create( $input );
			}

			if ( 'update' === $action ) {
				return $this->update( $input );
			}

			if ( 'moderate' === $action ) {
				return $this->moderate( $input );
			}

			return BuddyBoss_Guard::failure(
				__( 'action must be create, update or moderate.', 'devxpert-pro' ),
				'devxpert_invalid_action'
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Post a new reply.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function create( array $input ): array {
		$topic_id = (int) ( $input['topic_id'] ?? 0 );
		$content  = (string) ( $input['content'] ?? '' );

		if ( $topic_id <= 0 || '' === $content ) {
			return BuddyBoss_Guard::failure(
				__( 'create needs topic_id and content.', 'devxpert-pro' ),
				'devxpert_missing_parameters'
			);
		}

		// `topic_id`, NOT `parent`. The reply route unsets `parent` from its
		// write arguments entirely and re-adds `topic_id` as the required one,
		// so a reply posted with `parent` is rejected for a missing topic.
		$params = array(
			'topic_id' => $topic_id,
			'content'  => $content,
		);

		if ( ! empty( $input['reply_to'] ) ) {
			$params['reply_to'] = (int) $input['reply_to'];
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'POST', 'reply', $params )
		);

		return $this->respond( 'create', $envelope );
	}

	/**
	 * Edit an existing reply.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function update( array $input ): array {
		$reply_id = (int) ( $input['reply_id'] ?? 0 );
		$content  = (string) ( $input['content'] ?? '' );

		if ( $reply_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'update needs reply_id. Use get-topic to find it.', 'devxpert-pro' ),
				'devxpert_missing_reply_id'
			);
		}

		if ( '' === $content ) {
			return BuddyBoss_Guard::failure(
				__( 'update needs content — there is nothing else on a reply to change.', 'devxpert-pro' ),
				'devxpert_nothing_to_update'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'PUT', 'reply/' . $reply_id, array( 'content' => $content ) )
		);

		return $this->respond( 'update', $envelope );
	}

	/**
	 * Apply spam/trash as desired states.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function moderate( array $input ): array {
		$reply_id = (int) ( $input['reply_id'] ?? 0 );

		if ( $reply_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'moderate needs reply_id.', 'devxpert-pro' ),
				'devxpert_missing_reply_id'
			);
		}

		$wants_spam  = array_key_exists( 'spam', $input ) ? (bool) $input['spam'] : null;
		$wants_trash = ! empty( $input['trash'] );

		if ( null === $wants_spam && ! $wants_trash ) {
			return BuddyBoss_Guard::failure(
				__( 'moderate needs spam or trash.', 'devxpert-pro' ),
				'devxpert_nothing_to_do'
			);
		}

		$applied   = array();
		$unchanged = array();

		if ( null !== $wants_spam ) {
			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'reply/' . $reply_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw     = (array) $envelope['data'];
			$raw     = isset( $raw[0] ) ? (array) $raw[0] : $raw;
			$is_spam = 'spam' === ( $raw['status'] ?? '' );

			if ( $is_spam === $wants_spam ) {
				$unchanged[] = 'spam';
			} else {
				$result = BuddyBoss_Guard::to_envelope(
					// `value` carries the desired state. Without it the handler
					// defaults to empty and unspams rather than spams.
					BuddyBoss_Guard::dispatch(
						'POST',
						'reply/action/' . $reply_id,
						array(
							'action' => 'spam',
							'value'  => $wants_spam,
						)
					)
				);

				if ( empty( $result['success'] ) ) {
					return $result;
				}

				$applied[] = 'spam';
			}
		}

		if ( $wants_trash ) {
			$result = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch(
					'POST',
					'reply/action/' . $reply_id,
					array(
						'action' => 'trash',
						'value'  => true,
					)
				)
			);

			if ( empty( $result['success'] ) ) {
				return $result;
			}

			$applied[] = 'trash';
		}

		return BuddyBoss_Guard::success(
			array(
				'action'    => 'moderate',
				'reply_id'  => $reply_id,
				'changed'   => ! empty( $applied ),
				'applied'   => $applied,
				'unchanged' => $unchanged,
			)
		);
	}

	/**
	 * Shape a create/update response.
	 *
	 * @param string               $action   Which action ran.
	 * @param array<string, mixed> $envelope Dispatch envelope.
	 * @return array<string, mixed>
	 */
	private function respond( string $action, array $envelope ): array {
		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return BuddyBoss_Guard::success(
			array(
				'action' => $action,
				'reply'  => Forum_Shapes::reply( $raw ),
			)
		);
	}
}
