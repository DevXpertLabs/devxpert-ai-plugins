<?php
/**
 * Ability: buddyboss/list-notifications
 *
 * One member's notifications.
 *
 * Two BuddyBoss defaults would make this misleading if passed through:
 *
 *   - `is_new` defaults to TRUE, so the bare route returns unread notifications
 *     only. "List this member's notifications" would silently mean "list the
 *     ones they haven't read", and a member who had read everything would appear
 *     to have never been notified of anything. Here the default is everything,
 *     with `state` narrowing to unread or read on request.
 *
 *   - `user_id` defaults to the logged-in user, which is the administrator
 *     operating the tool. As with message threads, it is required here so the
 *     subject is always named rather than accidentally inherited.
 *
 * One limit belongs to BuddyBoss and cannot be worked around from here:
 * notifications are filtered to `bp_notifications_get_registered_components()`,
 * and rows from any component outside that list are invisible to this route
 * however many of them exist. On the site this was developed against that list
 * covers activity, xprofile, groups, friends, blogs, forums, core and members —
 * and notably NOT messages. A member with unread message notifications can
 * therefore show none here. Reported as a note rather than left to be
 * discovered.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Notifications
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Notifications;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Notifications extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-notifications',
			'slug_label'     => __( 'BuddyBoss List Notifications', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-notifications',
			'args'           => array(
				'label'               => __( 'List one member\'s notifications', 'devxpert-mcp' ),
				'description'         => __( 'Returns a member\'s notifications with their ids, component, action, related item and read state — the id is what manage-notification needs. user_id is required: the underlying route would otherwise default to the administrator running the tool. Unlike BuddyBoss, this returns READ and UNREAD notifications by default; the bare route returns unread only, which would make a member who has read everything look as though they were never notified of anything. Narrow with state=unread or state=read, or filter by component_name.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user_id' ),
					'properties' => array(
						'user_id'        => array(
							'type'        => 'integer',
							'description' => 'Whose notifications to read. Required — see list-members.',
						),
						'state'          => array(
							'type'        => 'string',
							'enum'        => array( 'all', 'unread', 'read' ),
							'default'     => 'all',
							'description' => 'Read state. Defaults to all; BuddyBoss itself defaults to unread only.',
						),
						'component_name' => array(
							'type'        => 'string',
							'description' => 'Restrict to one component, e.g. groups, messages, friends.',
						),
						'per_page'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 25,
							'description' => 'Max rows per page.',
						),
						'page'           => array(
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
						'sub_group' => 'notifications',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'notifications' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$user_id = (int) ( $input['user_id'] ?? 0 );
			if ( $user_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'user_id is required. Without it BuddyBoss returns the notifications of whoever is running this tool, not the member you meant.', 'devxpert-mcp' ),
					'devxpert_missing_user_id'
				);
			}

			$state = (string) ( $input['state'] ?? 'all' );

			$params = array(
				'user_id'  => $user_id,
				'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 25 ) ) ),
				'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
			);

			// `is_new` is a tri-state in effect: true for unread, false for read,
			// and omitted-but-defaulted-true for "whatever BuddyBoss feels like".
			// Only send it when the caller actually asked to narrow.
			if ( 'unread' === $state ) {
				$params['is_new'] = true;
			} elseif ( 'read' === $state ) {
				$params['is_new'] = false;
			}

			$component = trim( (string) ( $input['component_name'] ?? '' ) );
			if ( '' !== $component ) {
				$params['component_name'] = $component;
			}

			$rows = array();

			if ( 'all' === $state ) {
				// The route has no "either" value for is_new — leaving it unset
				// falls back to its own default of true, which is the unread-only
				// behaviour this ability exists to avoid. So `all` is two calls,
				// merged.
				foreach ( array( true, false ) as $is_new ) {
					$pass           = $params;
					$pass['is_new'] = $is_new;

					$envelope = BuddyBoss_Guard::to_envelope(
						BuddyBoss_Guard::dispatch( 'GET', 'notifications', $pass )
					);

					if ( empty( $envelope['success'] ) ) {
						return $envelope;
					}

					foreach ( (array) $envelope['data'] as $notification ) {
						$rows[] = $this->summarize( (array) $notification );
					}
				}

				usort(
					$rows,
					static function ( $a, $b ) {
						return ( $b['id'] ?? 0 ) <=> ( $a['id'] ?? 0 );
					}
				);

				$total = count( $rows );
			} else {
				$response = BuddyBoss_Guard::dispatch( 'GET', 'notifications', $params );
				$envelope = BuddyBoss_Guard::to_envelope( $response );

				if ( empty( $envelope['success'] ) ) {
					return $envelope;
				}

				foreach ( (array) $envelope['data'] as $notification ) {
					$rows[] = $this->summarize( (array) $notification );
				}

				$total = BuddyBoss_Guard::total_from( $response );
			}

			$unread = 0;
			foreach ( $rows as $row ) {
				if ( ! empty( $row['is_unread'] ) ) {
					++$unread;
				}
			}

			return BuddyBoss_Guard::success(
				array(
					'notifications' => $rows,
					'returned'      => count( $rows ),
					'total'         => $total,
					'unread_count'  => $unread,
					'state'         => $state,
					'user_id'       => $user_id,
					'page'          => $params['page'],
					'per_page'      => $params['per_page'],
					'notes'         => array_values(
						array_filter(
							array(
								'all' === $state
									? __( 'Read and unread were fetched separately and merged, so `total` counts what was returned rather than a server-side total; page through each state individually for exact paging.', 'devxpert-mcp' )
									: null,
								__( 'BuddyBoss only returns notifications from registered notification components. Rows from other components — messages is commonly one — exist but are not visible to this route.', 'devxpert-mcp' ),
							)
						)
					),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Reduce one notification record.
	 *
	 * @param array<string, mixed> $notification Raw notification record.
	 * @return array<string, mixed>
	 */
	private function summarize( array $notification ): array {
		$description = $notification['description']['rendered'] ?? '';

		return array(
			'id'                => isset( $notification['id'] ) ? (int) $notification['id'] : null,
			'user_id'           => isset( $notification['user_id'] ) ? (int) $notification['user_id'] : null,
			// The RESPONSE names these `component` and `action`; `component_name`
			// and `component_action` are the REQUEST parameter names for the same
			// two fields. Reading the request names off a response, as the first
			// version did, yields null for every row.
			'component'         => $notification['component'] ?? null,
			'action'            => $notification['action'] ?? null,
			'item_id'           => isset( $notification['item_id'] ) ? (int) $notification['item_id'] : null,
			'secondary_item_id' => isset( $notification['secondary_item_id'] ) ? (int) $notification['secondary_item_id'] : null,
			'date'              => $notification['date'] ?? null,
			'is_unread'         => ! empty( $notification['is_new'] ),
			// Decoded as well as stripped: BuddyBoss renders quoted content with
			// HTML entities, so stripping tags alone leaves &quot; in the text an
			// agent is meant to read back.
			'description'       => '' !== $description
				? html_entity_decode(
					wp_strip_all_tags( (string) $description ),
					ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401
				)
				: null,
		);
	}
}
