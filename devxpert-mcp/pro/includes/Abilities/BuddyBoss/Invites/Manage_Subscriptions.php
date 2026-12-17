<?php
/**
 * Ability: buddyboss/manage-subscriptions
 *
 * What a member has subscribed to receive notifications about.
 *
 * Subscriptions decide who gets told when a forum, topic or group produces
 * activity. Creating one on somebody's behalf signs them up for email they did
 * not ask for; deleting one stops mail they may be relying on. Neither is
 * destructive to data, and both change what lands in a person's inbox, which is
 * why `user_id` is explicit rather than defaulted to whoever is running the
 * request.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Invites
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Invites;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Subscriptions extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-subscriptions',
			'slug_label'     => __( 'BuddyBoss Manage Subscriptions', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-subscriptions',
			'args'           => array(
				'label'               => __( 'List, add or remove notification subscriptions', 'devxpert-pro' ),
				'description'         => __( 'Manages what a member is subscribed to — forums, topics and groups whose activity sends them notifications. Subscribing somebody signs them up for email they did not ask for, and unsubscribing stops mail they may be relying on, so user_id names whose subscriptions these are rather than defaulting to the account running this. action=list shows them, subscribe adds one, unsubscribe removes one.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'          => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'subscribe', 'unsubscribe' ),
							'description' => 'What to do.',
						),
						'user_id'         => array(
							'type'        => 'integer',
							'description' => 'Whose subscriptions. Required for list and subscribe.',
						),
						'type'            => array(
							'type'        => 'string',
							'enum'        => array( 'forum', 'topic', 'group' ),
							'description' => 'What kind of thing is being subscribed to.',
						),
						'item_id'         => array(
							'type'        => 'integer',
							'description' => 'The forum, topic or group id. Required for subscribe.',
						),
						'subscription_id' => array(
							'type'        => 'integer',
							'description' => 'Required for unsubscribe. See action=list.',
						),
						'per_page'        => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'list only.',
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
						'sub_group' => 'invites',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$action = (string) ( $input['action'] ?? '' );

			if ( 'list' === $action ) {
				$user_id = (int) ( $input['user_id'] ?? 0 );

				if ( $user_id <= 0 ) {
					return BuddyBoss_Guard::failure(
						__( 'list needs user_id — whose subscriptions to read.', 'devxpert-pro' ),
						'devxpert_missing_user_id'
					);
				}

				$params = array(
					'user_id'  => $user_id,
					'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
				);

				$type = (string) ( $input['type'] ?? '' );
				if ( '' !== $type ) {
					$params['type'] = $type;
				}

				$response = BuddyBoss_Guard::dispatch( 'GET', 'subscriptions', $params );
				$envelope = BuddyBoss_Guard::to_envelope( $response );

				if ( empty( $envelope['success'] ) ) {
					return $envelope;
				}

				$rows = array();
				foreach ( (array) $envelope['data'] as $subscription ) {
					$subscription = (array) $subscription;
					$rows[]       = array(
						'subscription_id' => isset( $subscription['id'] ) ? (int) $subscription['id'] : null,
						'type'            => $subscription['type'] ?? null,
						'item_id'         => isset( $subscription['item_id'] ) ? (int) $subscription['item_id'] : null,
						'title'           => isset( $subscription['title'] ) ? wp_strip_all_tags( (string) $subscription['title'] ) : null,
						'date'            => $subscription['date_recorded'] ?? null,
					);
				}

				return BuddyBoss_Guard::success(
					array(
						'action'        => 'list',
						'user_id'       => $user_id,
						'subscriptions' => $rows,
						'returned'      => count( $rows ),
						'total'         => BuddyBoss_Guard::total_from( $response ),
					)
				);
			}

			if ( 'subscribe' === $action ) {
				$user_id = (int) ( $input['user_id'] ?? 0 );
				$item_id = (int) ( $input['item_id'] ?? 0 );
				$type    = (string) ( $input['type'] ?? '' );

				if ( $user_id <= 0 || $item_id <= 0 || '' === $type ) {
					return BuddyBoss_Guard::failure(
						__( 'subscribe needs user_id, type and item_id.', 'devxpert-pro' ),
						'devxpert_missing_parameters'
					);
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch(
						'POST',
						'subscriptions',
						array(
							'user_id' => $user_id,
							'type'    => $type,
							'item_id' => $item_id,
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
						'action'          => 'subscribe',
						'user_id'         => $user_id,
						'type'            => $type,
						'item_id'         => $item_id,
						'subscription_id' => isset( $raw['id'] ) ? (int) $raw['id'] : null,
						'note'            => __( 'This member will now receive notifications about that item. They were not asked.', 'devxpert-pro' ),
					)
				);
			}

			if ( 'unsubscribe' !== $action ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be list, subscribe or unsubscribe.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			$subscription_id = (int) ( $input['subscription_id'] ?? 0 );

			if ( $subscription_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'unsubscribe needs subscription_id. Use action=list to find it.', 'devxpert-pro' ),
					'devxpert_missing_subscription_id'
				);
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'DELETE', 'subscriptions/' . $subscription_id )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			return BuddyBoss_Guard::success(
				array(
					'action'          => 'unsubscribe',
					'subscription_id' => $subscription_id,
					'note'            => __( 'That member will no longer be notified about the item. They were not told.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
