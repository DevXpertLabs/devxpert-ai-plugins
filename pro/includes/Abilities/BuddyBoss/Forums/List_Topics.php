<?php
/**
 * Ability: buddyboss/list-topics
 *
 * Discussion topics, within a forum or across the site.
 *
 * `parent` is the forum id and BuddyBoss defaults it to `'0'`, which for topics
 * means "no forum filter" rather than the "top level only" it means on the
 * forums route — the same parameter name behaving differently on two sibling
 * routes. So omitting it here genuinely does list site-wide topics, and the
 * response says which of the two it did.
 *
 * `status` is widened to include hidden, matching the call made for hidden
 * forums and groups: hidden is hidden from members, not from administrators.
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

final class List_Topics extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-topics',
			'slug_label'     => __( 'BuddyBoss List Topics', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-topics',
			'args'           => array(
				'label'               => __( 'List discussion topics', 'devxpert-pro' ),
				'description'         => __( 'Returns forum topics with their ids, titles, forum, author, reply count, status and whether they are sticky, closed or spam — the id is what get-topic, manage-topic, act-on-topic and the reply abilities need. Pass forum_id to list one forum\'s topics, or omit it for the whole site. Hidden and private topics are included, as an administrator would expect. Note that spam and trashed topics are NOT returned by default; pass status to include them.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'   => array(
							'type'        => 'string',
							'description' => 'Free-text match against topic titles and content.',
						),
						'forum_id' => array(
							'type'        => 'integer',
							'description' => 'Only topics in this forum. Omit for site-wide. See list-forums.',
						),
						'author'   => array(
							'type'        => 'integer',
							'description' => 'Only topics started by this member.',
						),
						'status'   => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'publish', 'private', 'hidden' ),
							),
							'description' => 'Restrict to these statuses. Defaults to all three.',
						),
						'tag'      => array(
							'type'        => 'string',
							'description' => 'Only topics carrying this topic tag.',
						),
						'order'    => array(
							'type'        => 'string',
							'enum'        => array( 'asc', 'desc' ),
							'default'     => 'desc',
							'description' => 'Ordering direction.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'     => array(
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
			$forum_id = (int) ( $input['forum_id'] ?? 0 );

			$params = array(
				'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
				'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
				'order'    => (string) ( $input['order'] ?? 'desc' ),
				'status'   => ! empty( $input['status'] )
					? array_values( array_map( 'strval', (array) $input['status'] ) )
					: array( 'publish', 'private', 'hidden' ),
			);

			if ( $forum_id > 0 ) {
				$params['parent'] = $forum_id;
			}

			foreach ( array( 'search', 'tag' ) as $key ) {
				$value = trim( (string) ( $input[ $key ] ?? '' ) );
				if ( '' !== $value ) {
					$params[ $key ] = $value;
				}
			}

			if ( ! empty( $input['author'] ) ) {
				$params['author'] = (int) $input['author'];
			}

			$response = BuddyBoss_Guard::dispatch( 'GET', 'topics', $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows = array();
			foreach ( (array) $envelope['data'] as $topic ) {
				$rows[] = Forum_Shapes::topic( (array) $topic );
			}

			return BuddyBoss_Guard::success(
				array(
					'topics'   => $rows,
					'returned' => count( $rows ),
					'total'    => BuddyBoss_Guard::total_from( $response ),
					'page'     => $params['page'],
					'per_page' => $params['per_page'],
					'scope'    => $forum_id > 0
						? sprintf( 'forum:%d', $forum_id )
						: 'site-wide',
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
