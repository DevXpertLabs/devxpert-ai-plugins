<?php
/**
 * Ability: buddyboss/manage-block
 *
 * Block and unblock members, on behalf of the account running the request.
 *
 * Same scope limit as `list-blocked-members`: BuddyBoss's block model is
 * per-user, so this blocks somebody FOR THE OPERATING ADMINISTRATOR, not for the
 * community. It stops them appearing in that one account's feeds and messages.
 * It does not suspend them, hide their content from anybody else, or prevent
 * them posting — an agent asked to "block this spammer" and given this will have
 * changed one person's experience and nothing else.
 *
 * **Unblocking is NOT destructive** and stays in the normal tier. Nothing is
 * lost: the block row is removed and the relationship returns to what it was.
 * BuddyBoss also refuses to remove a block whose `hide_sitewide` flag is set —
 * that flag belongs to admin-side suspension rather than a personal block — so
 * the refusal is explained rather than passed through as a bare error.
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

final class Manage_Block extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-block',
			'slug_label'     => __( 'BuddyBoss Manage Block', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-block',
			'args'           => array(
				'label'               => __( 'Block or unblock a member for the current account', 'devxpert-mcp' ),
				'description'         => __( 'Blocks or unblocks a member on behalf of the account running this request. IMPORTANT: BuddyBoss blocking is personal, not administrative. It hides that member from this one account\'s feeds and messages; it does not suspend them, hide their content from anyone else, or stop them posting. If the intent is to stop somebody affecting the whole community, this is not the tool — use manage-group-membership to ban them from groups, act-on-activity to spam their posts, or wp-admin for suspension. Unblocking is safe and loses nothing.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'        => array(
							'type'        => 'string',
							'enum'        => array( 'block', 'unblock' ),
							'description' => 'What to do.',
						),
						'user_id'       => array(
							'type'        => 'integer',
							'description' => 'The member to block. Required for block.',
						),
						'moderation_id' => array(
							'type'        => 'integer',
							'description' => 'The block record to remove. Required for unblock; see list-blocked-members.',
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
			$action = (string) ( $input['action'] ?? '' );

			if ( 'block' === $action ) {
				$user_id = (int) ( $input['user_id'] ?? 0 );

				if ( $user_id <= 0 ) {
					return BuddyBoss_Guard::failure(
						__( 'block needs user_id.', 'devxpert-mcp' ),
						'devxpert_missing_user_id'
					);
				}

				if ( get_current_user_id() === $user_id ) {
					return BuddyBoss_Guard::failure(
						__( 'An account cannot block itself.', 'devxpert-mcp' ),
						'devxpert_invalid_target'
					);
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch(
						'POST',
						'moderation',
						array(
							'item_id'   => $user_id,
							'item_type' => 'user',
						)
					)
				);

				if ( empty( $envelope['success'] ) ) {
					return $envelope;
				}

				$raw = (array) $envelope['data'];
				$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

				return BuddyBoss_Guard::success(
					array(
						'action'              => 'block',
						'blocked_user_id'     => $user_id,
						'moderation_id'       => isset( $raw['id'] ) ? (int) $raw['id'] : null,
						'blocked_for_user_id' => get_current_user_id(),
						'note'                => __( 'Blocked for this account only. The member can still post and other members still see them.', 'devxpert-mcp' ),
					)
				);
			}

			if ( 'unblock' !== $action ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be block or unblock.', 'devxpert-mcp' ),
					'devxpert_invalid_action'
				);
			}

			$moderation_id = (int) ( $input['moderation_id'] ?? 0 );

			if ( $moderation_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'unblock needs moderation_id. Use list-blocked-members to find it.', 'devxpert-mcp' ),
					'devxpert_missing_moderation_id'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'DELETE', 'moderation/' . $moderation_id )
			);

			if ( empty( $envelope['success'] ) ) {
				// BuddyBoss refuses to lift a record whose hide_sitewide flag is
				// set: that is an admin suspension wearing the same table, and it
				// is not a personal block to undo.
				$envelope['message'] = sprintf(
					/* translators: %s: the underlying message */
					__( '%s If this record was hidden site-wide, it is an administrative suspension rather than a personal block and cannot be lifted through this route — use wp-admin.', 'devxpert-mcp' ),
					(string) ( $envelope['message'] ?? '' )
				);

				return $envelope;
			}

			return BuddyBoss_Guard::success(
				array(
					'action'        => 'unblock',
					'moderation_id' => $moderation_id,
					'note'          => __( 'The block was lifted for this account. Nothing was lost.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
