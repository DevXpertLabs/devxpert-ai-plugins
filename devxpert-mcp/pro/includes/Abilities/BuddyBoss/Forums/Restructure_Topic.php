<?php
/**
 * Ability: buddyboss/restructure-topic
 *
 * Merge two topics, or split one into two. Destructive tier.
 *
 * These are the two forum operations with no undo. Merging moves every reply
 * from the source topic into the destination and deletes the source as a topic;
 * splitting re-parents a reply and everything after it into a new or existing
 * topic. Neither is reversible by re-running anything — putting a merged thread
 * back means splitting at the right reply and hoping the ordering survived — so
 * they were lifted out of `act-on-topic`, where every other operation is a flag
 * that can simply be set back.
 *
 * Both gate on a confirmation matched against the live record (D18), and both
 * report the reply count they are about to move, because that number is the real
 * blast radius and it is not visible from a topic title.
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

final class Restructure_Topic extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'restructure-topic',
			'slug_label'     => __( 'BuddyBoss Restructure Topic', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/restructure-topic',
			'args'           => array(
				'label'               => __( 'Merge or split discussion topics (irreversible)', 'devxpert-mcp' ),
				'description'         => __( 'DESTRUCTIVE AND IRREVERSIBLE. Merges one topic into another, or splits a topic at a chosen reply. Merging moves every reply out of the source topic and the source stops existing as a topic; splitting moves a reply and all replies after it into a different topic. Neither can be undone by re-running this. Both require confirm_title to exactly match the title of the topic being restructured, which this checks against the live record — call get-topic first for the title and the reply count. Use act-on-topic for close, sticky, spam and trash, all of which are reversible.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action', 'topic_id', 'confirm_title' ),
					'properties' => array(
						'action'              => array(
							'type'        => 'string',
							'enum'        => array( 'merge', 'split' ),
							'description' => 'merge folds topic_id into destination_id. split moves reply_id and everything after it out of topic_id.',
						),
						'topic_id'            => array(
							'type'        => 'integer',
							'description' => 'The topic being restructured. For merge this is the SOURCE, which stops existing.',
						),
						'confirm_title'       => array(
							'type'        => 'string',
							'description' => 'Must exactly match the current title of topic_id. Checked server-side against the live record.',
						),
						'destination_id'      => array(
							'type'        => 'integer',
							'description' => 'Required for merge, and for split when split_option is existing. The topic that receives the replies.',
						),
						'reply_id'            => array(
							'type'        => 'integer',
							'description' => 'Required for split. This reply and every reply after it move out.',
						),
						'split_option'        => array(
							'type'        => 'string',
							'enum'        => array( 'reply', 'existing' ),
							'description' => 'split only. `reply` starts a new topic (needs new_title); `existing` moves into destination_id.',
						),
						'new_title'           => array(
							'type'        => 'string',
							'description' => 'split with split_option=reply: the title of the new topic.',
						),
						'migrate_subscribers' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Carry subscriptions across.',
						),
						'migrate_favorites'   => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Carry favourites across.',
						),
						'migrate_tags'        => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Carry topic tags across.',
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
						'sub_group' => 'forums-destructive',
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
			$action   = (string) ( $input['action'] ?? '' );
			$topic_id = (int) ( $input['topic_id'] ?? 0 );

			if ( ! in_array( $action, array( 'merge', 'split' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be merge or split.', 'devxpert-mcp' ),
					'devxpert_invalid_action'
				);
			}

			if ( $topic_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'topic_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_topic_id'
				);
			}

			// The guardrail resolves against the live record, never against
			// anything the caller supplied — a confirmation checked against the
			// caller's own belief about the title confirms nothing.
			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'topics/' . $topic_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw   = (array) $envelope['data'];
			$raw   = isset( $raw[0] ) ? (array) $raw[0] : $raw;
			$topic = Forum_Shapes::topic( $raw );

			$mismatch = BuddyBoss_Guard::confirm_match(
				(string) ( $input['confirm_title'] ?? '' ),
				(string) ( $topic['title'] ?? '' ),
				'confirm_title'
			);

			if ( null !== $mismatch ) {
				// Add the blast radius to the refusal: the caller is about to be
				// asked to confirm again, and should know what they are confirming.
				$mismatch['data'] = array(
					'topic_id'     => $topic_id,
					'actual_title' => $topic['title'] ?? null,
					'reply_count'  => $topic['reply_count'] ?? null,
					'note'         => sprintf(
						/* translators: %s: number of replies */
						__( 'This topic has %s replies, all of which this operation moves. It cannot be undone.', 'devxpert-mcp' ),
						null === $topic['reply_count'] ? __( 'an unknown number of', 'devxpert-mcp' ) : (string) $topic['reply_count']
					),
				);

				return $mismatch;
			}

			$params = array(
				'subscribers' => ! array_key_exists( 'migrate_subscribers', $input ) || ! empty( $input['migrate_subscribers'] ),
				'favorites'   => ! array_key_exists( 'migrate_favorites', $input ) || ! empty( $input['migrate_favorites'] ),
				'tags'        => ! array_key_exists( 'migrate_tags', $input ) || ! empty( $input['migrate_tags'] ),
			);

			if ( 'merge' === $action ) {
				$destination = (int) ( $input['destination_id'] ?? 0 );

				if ( $destination <= 0 ) {
					return BuddyBoss_Guard::failure(
						__( 'merge needs destination_id — the topic that will receive the replies.', 'devxpert-mcp' ),
						'devxpert_missing_destination'
					);
				}

				if ( $destination === $topic_id ) {
					return BuddyBoss_Guard::failure(
						__( 'A topic cannot be merged into itself.', 'devxpert-mcp' ),
						'devxpert_invalid_destination'
					);
				}

				$params['destination_id'] = $destination;

				$result = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'POST', 'topics/merge/' . $topic_id, $params )
				);
			} else {
				$reply_id = (int) ( $input['reply_id'] ?? 0 );
				$option   = (string) ( $input['split_option'] ?? '' );

				if ( $reply_id <= 0 || ! in_array( $option, array( 'reply', 'existing' ), true ) ) {
					return BuddyBoss_Guard::failure(
						__( 'split needs reply_id and split_option (reply or existing).', 'devxpert-mcp' ),
						'devxpert_missing_parameters'
					);
				}

				$params['reply_id']     = $reply_id;
				$params['split_option'] = $option;

				if ( 'reply' === $option ) {
					$new_title = (string) ( $input['new_title'] ?? '' );

					if ( '' === $new_title ) {
						return BuddyBoss_Guard::failure(
							__( 'split_option=reply starts a new topic, so new_title is required.', 'devxpert-mcp' ),
							'devxpert_missing_new_title'
						);
					}

					$params['new_destination_title'] = $new_title;
				} else {
					$destination = (int) ( $input['destination_id'] ?? 0 );

					if ( $destination <= 0 ) {
						return BuddyBoss_Guard::failure(
							__( 'split_option=existing needs destination_id.', 'devxpert-mcp' ),
							'devxpert_missing_destination'
						);
					}

					$params['destination_id'] = $destination;
				}

				$result = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'POST', 'topics/split/' . $topic_id, $params )
				);
			}

			if ( empty( $result['success'] ) ) {
				return $result;
			}

			return BuddyBoss_Guard::success(
				array(
					'action'           => $action,
					'topic_id'         => $topic_id,
					'replies_affected' => $topic['reply_count'] ?? null,
					'result'           => $result['data'] ?? null,
					'note'             => __( 'This change is not reversible by re-running this ability.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
