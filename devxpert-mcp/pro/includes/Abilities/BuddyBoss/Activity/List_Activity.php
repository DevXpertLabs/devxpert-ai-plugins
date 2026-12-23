<?php
/**
 * Ability: buddyboss/list-activity
 *
 * The activity feed — the id resolver for activity reads, moderation and
 * deletion.
 *
 * The parameter worth understanding here is `status`. BuddyBoss defaults it to
 * `ham_only`, which silently excludes everything Akismet or a moderator has
 * marked as spam. That is the right default for browsing a feed and the wrong
 * one for the question an administrator most often has — "what has been posted
 * that shouldn't have been" — so it stays the default but is surfaced
 * explicitly, and the response always states which status it used. An agent
 * asked to review spam and handed a feed that quietly contained none would
 * otherwise report the community clean.
 *
 * `component` and `type` are the two filters that make this useful rather than
 * merely voluminous: activity is where every other component writes its record,
 * so an unfiltered feed mixes group joins, forum replies, profile updates and
 * media uploads together.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Activity
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Activity;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Activity extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-activity',
			'slug_label'     => __( 'BuddyBoss List Activity', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-activity',
			'args'           => array(
				'label'               => __( 'List items from the activity feed', 'devxpert-mcp' ),
				'description'         => __( 'Search and page the activity feed, returning each item\'s id, author, component, type, date, comment count and content — the id is what get-activity, the comment abilities and delete-activity need. Activity is where every other component records what happened, so an unfiltered feed mixes group joins, forum replies, profile changes and uploads together; narrow with component, type, user_id or group_id. IMPORTANT for moderation: status defaults to ham_only, which excludes everything marked as spam. Pass status=spam_only to review spam or status=all to see both — a feed fetched with the default will look clean even when spam exists. The status used is always reported back.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'           => array(
							'type'        => 'string',
							'description' => 'Free-text match against activity content.',
						),
						'status'           => array(
							'type'        => 'string',
							'enum'        => array( 'ham_only', 'spam_only', 'all' ),
							'default'     => 'ham_only',
							'description' => 'ham_only hides spam (BuddyBoss\'s default), spam_only shows only spam, all shows both. Use spam_only or all for any moderation question.',
						),
						'component'        => array(
							'type'        => 'string',
							'description' => 'Restrict to one component, e.g. groups, forums, members, media.',
						),
						'type'             => array(
							'type'        => 'string',
							'description' => 'Restrict to one activity type, e.g. activity_update, joined_group, bbp_reply_create.',
						),
						'user_id'          => array(
							'type'        => 'integer',
							'description' => 'Only items by this member.',
						),
						'group_id'         => array(
							'type'        => 'integer',
							'description' => 'Only items in this group.',
						),
						'display_comments' => array(
							'type'        => 'string',
							'enum'        => array( 'none', 'stream', 'threaded' ),
							'default'     => 'none',
							'description' => 'Whether to include activity comments inline. `none` keeps the feed compact; comments have their own ids and can be fetched per item.',
						),
						'after'            => array(
							'type'        => 'string',
							'description' => 'Only items recorded after this ISO 8601 date.',
						),
						'order'            => array(
							'type'        => 'string',
							'enum'        => array( 'asc', 'desc' ),
							'default'     => 'desc',
							'description' => 'Newest first by default.',
						),
						'per_page'         => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'             => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => 'Page number (1-indexed).',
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
						'sub_group' => 'activity',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'activity' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$status = (string) ( $input['status'] ?? 'ham_only' );

			$params = array(
				'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
				'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
				'status'   => $status,
				'order'    => (string) ( $input['order'] ?? 'desc' ),
			);

			$comments = (string) ( $input['display_comments'] ?? 'none' );
			if ( 'none' !== $comments ) {
				$params['display_comments'] = $comments;
			}

			foreach ( array( 'search', 'component', 'type', 'after' ) as $key ) {
				$value = trim( (string) ( $input[ $key ] ?? '' ) );
				if ( '' !== $value ) {
					$params[ $key ] = $value;
				}
			}

			foreach ( array( 'user_id', 'group_id' ) as $key ) {
				if ( ! empty( $input[ $key ] ) ) {
					$params[ $key ] = (int) $input[ $key ];
				}
			}

			// No group_id special-casing needed: the controller detects it,
			// forces `component` to groups and maps it onto the primary_id
			// filter itself (class-bp-rest-activity-endpoint.php, get_items).
			// Setting either by hand here would only duplicate that.

			$response = BuddyBoss_Guard::dispatch( 'GET', 'activity', $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows = array();
			foreach ( (array) $envelope['data'] as $item ) {
				$rows[] = $this->summarize( (array) $item );
			}

			return BuddyBoss_Guard::success(
				array(
					'activity' => $rows,
					'returned' => count( $rows ),
					'total'    => BuddyBoss_Guard::total_from( $response ),
					'page'     => $params['page'],
					'per_page' => $params['per_page'],
					// Always echoed: the difference between an empty feed and a
					// feed filtered clear of spam is invisible otherwise.
					'status'   => $status,
					'note'     => 'ham_only' === $status
						? __( 'Spam is excluded from this list. Re-run with status=spam_only or status=all to see it.', 'devxpert-mcp' )
						: null,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Reduce one activity record to the fields a caller routes or decides on.
	 *
	 * @param array<string, mixed> $item Raw activity record.
	 * @return array<string, mixed>
	 */
	private function summarize( array $item ): array {
		return array(
			'id'            => isset( $item['id'] ) ? (int) $item['id'] : null,
			'user_id'       => isset( $item['user_id'] ) ? (int) $item['user_id'] : null,
			'component'     => $item['component'] ?? null,
			'type'          => $item['type'] ?? null,
			'date'          => $item['date'] ?? null,
			'primary_id'    => isset( $item['primary_item_id'] ) ? (int) $item['primary_item_id'] : null,
			'secondary_id'  => isset( $item['secondary_item_id'] ) ? (int) $item['secondary_item_id'] : null,
			'privacy'       => $item['privacy'] ?? null,
			'is_spam'       => $this->is_spam( $item ),
			'comment_count' => isset( $item['comment_count'] ) ? (int) $item['comment_count'] : 0,
			'title'         => isset( $item['title'] ) ? wp_strip_all_tags( (string) $item['title'] ) : null,
			'content'       => $this->body_of( $item ),
			'link'          => $item['link'] ?? null,
		);
	}

	/**
	 * Pull the activity body out, preferring the plain-text form.
	 *
	 * Three fields carry it and only one is reliably present. `content.raw` is
	 * `edit`-context only, so it comes back null on a normal `view` request —
	 * which is what made the first version of this return a null body for every
	 * item. `content.rendered` is always there but carries avatars, permalinks
	 * and embed markup that multiply a feed's size without adding anything a
	 * caller acts on. `content_stripped` is the decoded plain text, which is
	 * both the smallest and the most useful of the three.
	 *
	 * @param array<string, mixed> $item Raw activity or comment record.
	 * @return string|null
	 */
	private function body_of( array $item ): ?string {
		if ( isset( $item['content_stripped'] ) && '' !== $item['content_stripped'] ) {
			return (string) $item['content_stripped'];
		}

		if ( isset( $item['content']['raw'] ) && '' !== $item['content']['raw'] ) {
			return (string) $item['content']['raw'];
		}

		if ( isset( $item['content']['rendered'] ) && '' !== $item['content']['rendered'] ) {
			return html_entity_decode(
				wp_strip_all_tags( (string) $item['content']['rendered'] ),
				ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401
			);
		}

		return null;
	}

	/**
	 * Whether the item is marked as spam.
	 *
	 * BuddyBoss exposes no `is_spam` field on this route — it folds the flag
	 * into `status`, which reads 'spam' when set and the activity's own status
	 * otherwise. Reading a non-existent `is_spam` key, as the first version did,
	 * reports every item as clean including the ones that are not.
	 *
	 * @param array<string, mixed> $item Raw activity or comment record.
	 * @return bool
	 */
	private function is_spam( array $item ): bool {
		return 'spam' === ( $item['status'] ?? '' );
	}
}
