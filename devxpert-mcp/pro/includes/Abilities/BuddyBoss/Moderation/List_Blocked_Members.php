<?php
/**
 * Ability: buddyboss/list-blocked-members
 *
 * **This is a personal block list, not a moderation queue, and the distinction
 * is the single most important thing about this whole sub-group.**
 *
 * `GET /moderation` hardcodes `user_id` to `bp_loggedin_user_id()` — the account
 * running this request. It cannot be pointed at another member, and there is no
 * parameter that widens it. So this answers "who has the operating
 * administrator blocked", which on a fresh admin account is reliably nobody.
 *
 * An agent asked to "review blocked users" or "check the moderation queue" and
 * handed an empty list here would reasonably conclude the community has no
 * moderation problems. It has instead asked a question about one person's
 * preferences. The response says so on every call, including the empty ones —
 * especially the empty ones.
 *
 * BuddyBoss exposes no admin-side moderation queue over REST at all: there is no
 * route to list reported content, suspend a member, or hide something
 * site-wide. Those live in wp-admin.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Moderation
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Moderation;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Blocked_Members extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-blocked-members',
			'slug_label'     => __( 'BuddyBoss List Blocked Members', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-blocked-members',
			'args'           => array(
				'label'               => __( 'List members blocked by the current account', 'devxpert-mcp' ),
				'description'         => __( 'Returns the members that THIS account — the one running the request — has personally blocked. It is not a moderation queue and cannot be pointed at another member: BuddyBoss hardcodes the list to the logged-in user. An empty result therefore means the operating administrator has blocked nobody, NOT that the community is free of problems. BuddyBoss provides no REST route for admin moderation at all: reported content, member suspension and site-wide hiding exist only in wp-admin.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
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
						'sub_group' => 'moderation',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'moderation' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$response = BuddyBoss_Guard::dispatch(
				'GET',
				'moderation',
				array(
					'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
					'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
				)
			);

			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows = array();
			foreach ( (array) $envelope['data'] as $block ) {
				$block  = (array) $block;
				$rows[] = array(
					'moderation_id'   => isset( $block['id'] ) ? (int) $block['id'] : null,
					'blocked_user_id' => isset( $block['item_id'] ) ? (int) $block['item_id'] : null,
					'item_type'       => $block['item_type'] ?? null,
					'date'            => $block['date_created'] ?? null,
					'hide_sitewide'   => ! empty( $block['hide_sitewide'] ),
				);
			}

			return BuddyBoss_Guard::success(
				array(
					'blocked'            => $rows,
					'returned'           => count( $rows ),
					'total'              => BuddyBoss_Guard::total_from( $response ),
					// Named, not implied. Without this the list reads as
					// community-wide, and its emptiness reads as a clean bill of
					// health.
					'list_owner_user_id' => get_current_user_id(),
					'scope'              => 'personal_block_list',
					'note'               => __( 'This is the personal block list of the account running this request, not a site moderation queue. BuddyBoss exposes no admin moderation routes over REST — reported content and member suspension are wp-admin only.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
