<?php
/**
 * Ability: buddyboss/get-topic
 *
 * One topic with its replies.
 *
 * The replies are what makes this worth a call of its own. A topic row says how
 * many there are; reading them is how an agent answers what was actually
 * discussed, finds the reply id it needs to edit or moderate, or judges whether
 * a topic should be closed. It is also the count `restructure-topic` reports
 * before a merge, since merging re-parents every reply and cannot be undone.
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

final class Get_Topic extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-topic',
			'slug_label'     => __( 'BuddyBoss Get Topic', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-topic',
			'args'           => array(
				'label'               => __( 'Get one topic with its replies', 'devxpert-mcp' ),
				'description'         => __( 'Returns a single discussion topic — title, body, forum, author, status, sticky and closed flags — together with its replies in order. The replies carry the ids that manage-reply and the reply moderation actions need, and their count is what restructure-topic reports before a merge, since merging re-parents every reply and cannot be undone. Set include_replies false for the topic alone.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'topic_id' ),
					'properties' => array(
						'topic_id'        => array(
							'type'        => 'integer',
							'description' => 'The topic. See list-topics.',
						),
						'include_replies' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Fold in the replies.',
						),
						'reply_limit'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'Max replies to return. If more exist the response says so rather than implying the thread ended.',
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
			$topic_id = (int) ( $input['topic_id'] ?? 0 );
			if ( $topic_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'topic_id is required. Use list-topics to find it.', 'devxpert-mcp' ),
					'devxpert_missing_topic_id'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'topics/' . $topic_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$topic            = Forum_Shapes::topic( $raw );
			$topic['content'] = Forum_Shapes::text( $raw['content'] ?? null );

			$data = array( 'topic' => $topic );

			if ( ! array_key_exists( 'include_replies', $input ) || ! empty( $input['include_replies'] ) ) {
				$limit           = max( 1, min( 100, (int) ( $input['reply_limit'] ?? 50 ) ) );
				$data['replies'] = $this->replies( $topic_id, $limit );
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * The topic's replies, oldest first.
	 *
	 * @param int $topic_id Topic id.
	 * @param int $limit    Max replies.
	 * @return array<string, mixed>
	 */
	private function replies( int $topic_id, int $limit ): array {
		$response = BuddyBoss_Guard::dispatch(
			'GET',
			'reply',
			array(
				'parent'   => $topic_id,
				'per_page' => $limit,
				'order'    => 'asc',
			)
		);

		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return array(
				'available' => false,
				'reason'    => $envelope['message'] ?? null,
			);
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $reply ) {
			$rows[] = Forum_Shapes::reply( (array) $reply );
		}

		$total = BuddyBoss_Guard::total_from( $response );

		$out = array(
			'available' => true,
			'items'     => $rows,
			'returned'  => count( $rows ),
			'total'     => $total,
		);

		// A silently truncated thread reads as a complete one, and an agent
		// summarising "the discussion" would then describe only its opening.
		if ( null !== $total && $total > count( $rows ) ) {
			$out['truncated'] = true;
			$out['warning']   = sprintf(
				/* translators: 1: replies shown, 2: replies that exist */
				__( 'Showing %1$d of %2$d replies. Raise reply_limit or page through the reply route to see the rest.', 'devxpert-mcp' ),
				count( $rows ),
				$total
			);
		}

		return $out;
	}
}
