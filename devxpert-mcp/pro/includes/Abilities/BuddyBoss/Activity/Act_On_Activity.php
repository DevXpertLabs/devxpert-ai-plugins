<?php
/**
 * Ability: buddyboss/act-on-activity
 *
 * Favourite and spam-flag activity items.
 *
 * **`/activity/{id}/favorite` is a true toggle** — unlike the forum action
 * routes, it takes no `value` and simply reverses whatever the current state is.
 * So this reads the item first and sends nothing when it is already in the
 * requested state. Retrying a favourite that appeared to fail would otherwise
 * un-favourite it.
 *
 * Spam-flagging is offered because it is the reversible alternative to deletion.
 * An item marked as spam disappears from every default feed but survives, so a
 * mistaken call costs nothing; `delete-activity` is permanent and takes the
 * whole comment thread. An agent asked to "remove" something abusive almost
 * always wants this one.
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

final class Act_On_Activity extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'act-on-activity',
			'slug_label'     => __( 'BuddyBoss Act On Activity', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/act-on-activity',
			'args'           => array(
				'label'               => __( 'Favourite or spam-flag an activity item', 'devxpert-mcp' ),
				'description'         => __( 'Sets whether an activity item is favourited or marked as spam. Pass the state you want as a boolean; both are safe to retry, because the item is read first and nothing is sent when it is already in that state. Marking as spam is the REVERSIBLE way to take something out of the feeds — the item survives and can be unmarked — so prefer it to delete-activity, which is permanent and also destroys every comment on the item.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'activity_id' ),
					'properties' => array(
						'activity_id' => array(
							'type'        => 'integer',
							'description' => 'The activity item. See list-activity.',
						),
						'favorited'   => array(
							'type'        => 'boolean',
							'description' => 'Whether the item should be in your favourites.',
						),
						'spam'        => array(
							'type'        => 'boolean',
							'description' => 'true hides the item from feeds as spam; false restores it. Reversible.',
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
			$activity_id = (int) ( $input['activity_id'] ?? 0 );

			if ( $activity_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'activity_id is required.', 'devxpert-mcp' ),
					'devxpert_missing_activity_id'
				);
			}

			$wants_favorite = array_key_exists( 'favorited', $input ) ? (bool) $input['favorited'] : null;
			$wants_spam     = array_key_exists( 'spam', $input ) ? (bool) $input['spam'] : null;

			if ( null === $wants_favorite && null === $wants_spam ) {
				return BuddyBoss_Guard::failure(
					__( 'Pass favorited or spam.', 'devxpert-mcp' ),
					'devxpert_nothing_to_do'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'activity/' . $activity_id, array( 'status' => 'all' ) )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			$is_favorited = ! empty( $raw['favorited'] );
			$is_spam      = 'spam' === ( $raw['status'] ?? '' );

			$applied   = array();
			$unchanged = array();

			if ( null !== $wants_favorite ) {
				if ( $is_favorited === $wants_favorite ) {
					$unchanged[] = 'favorited';
				} else {
					// A pure toggle: no value to send, which is why the state had
					// to be read before deciding to call it at all.
					$result = BuddyBoss_Guard::to_envelope(
						BuddyBoss_Guard::dispatch( 'PUT', 'activity/' . $activity_id . '/favorite' )
					);

					if ( empty( $result['success'] ) ) {
						return $result;
					}

					$applied[] = 'favorited';
				}
			}

			if ( null !== $wants_spam ) {
				if ( $is_spam === $wants_spam ) {
					$unchanged[] = 'spam';
				} else {
					$spam_result = $this->set_spam( $activity_id, $wants_spam );

					if ( null !== $spam_result ) {
						return $spam_result;
					}

					$applied[] = 'spam';
				}
			}

			return BuddyBoss_Guard::success(
				array(
					'activity_id' => $activity_id,
					'changed'     => ! empty( $applied ),
					'applied'     => $applied,
					'unchanged'   => $unchanged,
					'note'        => empty( $applied )
						? __( 'Already in the requested state; nothing was sent. Safe to retry.', 'devxpert-mcp' )
						: null,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Mark or unmark an item as spam.
	 *
	 * BuddyBoss exposes no REST route for this — spam handling lives in the
	 * admin screens — so it goes through `bp_activity_mark_as_spam()` directly.
	 * Unlike the group and forum write functions, these two are pure state
	 * changes on an object this caller has already been authorized to read as an
	 * administrator, so there is no controller-side permission logic being
	 * bypassed; the ability's own `manage_options` gate is the whole check either
	 * way.
	 *
	 * @param int  $activity_id Activity id.
	 * @param bool $spam        Desired state.
	 * @return array<string, mixed>|null Failure envelope, or null on success.
	 */
	private function set_spam( int $activity_id, bool $spam ): ?array {
		if ( ! class_exists( '\\BP_Activity_Activity' ) ) {
			return BuddyBoss_Guard::failure(
				__( 'Activity classes are unavailable on this site.', 'devxpert-mcp' ),
				'devxpert_activity_unavailable'
			);
		}

		$activity = new \BP_Activity_Activity( $activity_id );

		if ( empty( $activity->id ) ) {
			return BuddyBoss_Guard::not_found_envelope( 'activity', $activity_id );
		}

		if ( $spam ) {
			if ( ! function_exists( 'bp_activity_mark_as_spam' ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Spam handling is unavailable on this site.', 'devxpert-mcp' ),
					'devxpert_spam_unavailable'
				);
			}

			\bp_activity_mark_as_spam( $activity );
		} else {
			if ( ! function_exists( 'bp_activity_mark_as_ham' ) ) {
				return BuddyBoss_Guard::failure(
					__( 'Spam handling is unavailable on this site.', 'devxpert-mcp' ),
					'devxpert_spam_unavailable'
				);
			}

			\bp_activity_mark_as_ham( $activity );
		}

		// mark_as_spam/ham only set the flag on the object; without this the
		// change never reaches the database.
		$activity->save();

		return null;
	}
}
