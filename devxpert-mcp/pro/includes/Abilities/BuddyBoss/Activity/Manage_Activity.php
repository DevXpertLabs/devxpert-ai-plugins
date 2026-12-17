<?php
/**
 * Ability: buddyboss/manage-activity
 *
 * Post and edit activity updates.
 *
 * `privacy` is the field with teeth. An activity item's privacy is independent
 * of where it was posted: an update in a private group can carry `public`
 * privacy, and BuddyBoss will honour the item's own setting. Getting this wrong
 * is the difference between a note visible to a group and a note visible to the
 * open web, and it is not recoverable by editing afterwards — the item will have
 * already appeared in feeds.
 *
 * Editing existing activity is time-limited on most sites. BuddyBoss enforces an
 * edit window measured from the post time, after which the route refuses. That
 * refusal is passed through with its reason intact rather than being reported as
 * a generic failure, because "too old to edit" and "not permitted" call for
 * completely different next steps.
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

final class Manage_Activity extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-activity',
			'slug_label'     => __( 'BuddyBoss Manage Activity', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-activity',
			'args'           => array(
				'label'               => __( 'Post or edit an activity update', 'devxpert-pro' ),
				'description'         => __( 'Posts a new activity update or edits an existing one. Set privacy deliberately: an item carries its own privacy independent of where it was posted, so an update in a private group can still be public, and once posted it has already reached the feeds. Pass group_id to post into a group. Editing is time-limited on most sites — BuddyBoss enforces an edit window from the post time — and a refusal for that reason is reported as such rather than as a generic failure. Use act-on-activity to favourite or spam an item, and delete-activity to remove one.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'      => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create needs content. update needs activity_id.',
						),
						'activity_id' => array(
							'type'        => 'integer',
							'description' => 'Required for update. See list-activity.',
						),
						'content'     => array(
							'type'        => 'string',
							'description' => 'The update text. Accepts HTML.',
						),
						'user_id'     => array(
							'type'        => 'integer',
							'description' => 'create only. Post as this member; defaults to the account running this.',
						),
						'group_id'    => array(
							'type'        => 'integer',
							'description' => 'create only. Post into this group rather than the site feed.',
						),
						'privacy'     => array(
							'type'        => 'string',
							'enum'        => array( 'public', 'loggedin', 'onlyme', 'friends' ),
							'description' => 'Who can see the item. Independent of the group it is posted in — set it deliberately.',
						),
						'type'        => array(
							'type'        => 'string',
							'description' => 'Activity type. Defaults to activity_update; other values are for reproducing system records and are rarely what you want.',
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
			$action = (string) ( $input['action'] ?? '' );

			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be create or update.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			$params  = array();
			$content = (string) ( $input['content'] ?? '' );

			if ( '' !== $content ) {
				$params['content'] = $content;
			}

			foreach ( array( 'privacy', 'type' ) as $key ) {
				$value = (string) ( $input[ $key ] ?? '' );
				if ( '' !== $value ) {
					$params[ $key ] = $value;
				}
			}

			if ( 'create' === $action ) {
				if ( '' === $content ) {
					return BuddyBoss_Guard::failure(
						__( 'create needs content.', 'devxpert-pro' ),
						'devxpert_missing_content'
					);
				}

				if ( ! empty( $input['user_id'] ) ) {
					$params['user_id'] = (int) $input['user_id'];
				}

				if ( ! empty( $input['group_id'] ) ) {
					// Posting into a group needs both: the component names the
					// stream and primary_id names which group's stream it is.
					$params['group_id']  = (int) $input['group_id'];
					$params['component'] = 'groups';
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'POST', 'activity', $params )
				);
			} else {
				$activity_id = (int) ( $input['activity_id'] ?? 0 );

				if ( $activity_id <= 0 ) {
					return BuddyBoss_Guard::failure(
						__( 'update needs activity_id. Use list-activity to find it.', 'devxpert-pro' ),
						'devxpert_missing_activity_id'
					);
				}

				if ( empty( $params ) ) {
					return BuddyBoss_Guard::failure(
						__( 'Nothing to update — pass content or privacy.', 'devxpert-pro' ),
						'devxpert_nothing_to_update'
					);
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'PUT', 'activity/' . $activity_id, $params )
				);

				if ( empty( $envelope['success'] ) ) {
					return $this->explain_edit_failure( $envelope );
				}
			}

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			return BuddyBoss_Guard::success(
				array(
					'action'   => $action,
					'activity' => array(
						'id'         => isset( $raw['id'] ) ? (int) $raw['id'] : null,
						'user_id'    => isset( $raw['user_id'] ) ? (int) $raw['user_id'] : null,
						'component'  => $raw['component'] ?? null,
						'type'       => $raw['type'] ?? null,
						'privacy'    => $raw['privacy'] ?? null,
						'primary_id' => isset( $raw['primary_item_id'] ) ? (int) $raw['primary_item_id'] : null,
						'date'       => $raw['date'] ?? null,
						'content'    => $raw['content_stripped'] ?? null,
						'link'       => $raw['link'] ?? null,
					),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Distinguish "outside the edit window" from a plain refusal.
	 *
	 * The two demand different responses — one means wait-is-pointless and the
	 * content must be replaced, the other means the caller lacks rights — and
	 * BuddyBoss surfaces both as a bare authorization error.
	 *
	 * @param array<string, mixed> $envelope Failed dispatch envelope.
	 * @return array<string, mixed>
	 */
	private function explain_edit_failure( array $envelope ): array {
		$message = (string) ( $envelope['message'] ?? '' );

		$window = function_exists( 'bp_get_activity_edit_time' ) ? (int) \bp_get_activity_edit_time() : 0;

		if ( $window > 0 ) {
			$envelope['message'] = sprintf(
				/* translators: 1: the underlying message, 2: edit window in minutes */
				__( '%1$s This site allows activity edits for %2$d minute(s) after posting; older items cannot be edited by anyone, including administrators. Delete and repost instead if the content must change.', 'devxpert-pro' ),
				$message,
				(int) round( $window / 60 )
			);
		}

		return $envelope;
	}
}
