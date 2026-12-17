<?php
/**
 * Ability: buddyboss/manage-reactions
 *
 * List the reaction types, and add or remove reactions on content.
 *
 * **Reactions are a Settings-2.0 feature and the site chooses one of two modes.**
 * In `likes` mode there is exactly one reaction and it is the Like button; in
 * `emotions` mode there is a configurable set with their own ids. An agent that
 * assumes emoji reactions exist will fail on a like-only site, and one that
 * assumes "like" will fail where the site has renamed it. So `action=list` comes
 * first and reports the mode alongside the available ids — there is no portable
 * set of reaction names to hard-code.
 *
 * Removal takes the USER-REACTION id, not the reaction-type id. The two are
 * easily confused because both are small integers on the same route family:
 * `reaction_id` identifies "thumbs up" as a type, while the id returned when
 * somebody reacts identifies that one person's reaction to that one item. Only
 * the latter can be deleted.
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

final class Manage_Reactions extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-reactions',
			'slug_label'     => __( 'BuddyBoss Manage Reactions', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-reactions',
			'args'           => array(
				'label'               => __( 'List reaction types, or react to content', 'devxpert-pro' ),
				'description'         => __( 'Handles likes and emoji reactions. Call action=list first: a site runs reactions in either likes mode (a single Like) or emotions mode (a configurable set), and the available ids differ per site, so there is nothing portable to assume. action=add reacts to an item; action=remove takes back a reaction. Note that remove needs the USER-REACTION id returned when the reaction was added or by action=list-user-reactions — not the reaction TYPE id, which merely names which reaction it is.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'           => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'list-user-reactions', 'add', 'remove' ),
							'description' => 'list shows the reaction types this site offers; list-user-reactions shows who reacted to what.',
						),
						'item_id'          => array(
							'type'        => 'integer',
							'description' => 'The content being reacted to — an activity id, or a comment id. Required for add.',
						),
						'item_type'        => array(
							'type'        => 'string',
							'default'     => 'activity',
							'description' => 'What kind of content item_id refers to. action=list reports the registered types.',
						),
						'reaction_id'      => array(
							'type'        => 'integer',
							'description' => 'Which reaction TYPE to apply. Required for add; get it from action=list.',
						),
						'user_reaction_id' => array(
							'type'        => 'integer',
							'description' => 'Required for remove. This is the id of one person\'s reaction, NOT the reaction type.',
						),
						'user_id'          => array(
							'type'        => 'integer',
							'description' => 'Filter list-user-reactions to one member.',
						),
						'per_page'         => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'For the list actions.',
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

			switch ( $action ) {
				case 'list':
					return $this->list_types( $input );
				case 'list-user-reactions':
					return $this->list_user_reactions( $input );
				case 'add':
					return $this->add( $input );
				case 'remove':
					return $this->remove( $input );
			}

			return BuddyBoss_Guard::failure(
				__( 'action must be list, list-user-reactions, add or remove.', 'devxpert-pro' ),
				'devxpert_invalid_action'
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * The reaction types this site offers, plus the mode that decides them.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function list_types( array $input ): array {
		$response = BuddyBoss_Guard::dispatch(
			'GET',
			'reactions',
			array( 'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ) )
		);

		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $reaction ) {
			$reaction = (array) $reaction;
			$rows[]   = array(
				'reaction_id' => isset( $reaction['id'] ) ? (int) $reaction['id'] : null,
				'name'        => $reaction['name'] ?? null,
				'type'        => $reaction['type'] ?? null,
				'icon'        => $reaction['icon_text'] ?? ( $reaction['icon'] ?? null ),
			);
		}

		$mode = function_exists( 'bb_get_reaction_mode' ) ? (string) \bb_get_reaction_mode() : null;

		return BuddyBoss_Guard::success(
			array(
				'action'    => 'list',
				'mode'      => $mode,
				'reactions' => $rows,
				'count'     => count( $rows ),
				'note'      => 'likes' === $mode
					? __( 'This site runs reactions in likes mode: there is one reaction and it is the Like button. Emoji reactions are not available unless the mode is changed in BuddyBoss settings.', 'devxpert-pro' )
					: __( 'This site runs reactions in emotions mode. The ids above are site-specific — do not reuse them on another installation.', 'devxpert-pro' ),
			)
		);
	}

	/**
	 * Who reacted to what.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function list_user_reactions( array $input ): array {
		$params = array(
			'per_page'  => max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) ),
			'item_type' => (string) ( $input['item_type'] ?? 'activity' ),
		);

		foreach ( array( 'item_id', 'user_id', 'reaction_id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$params[ $key ] = (int) $input[ $key ];
			}
		}

		$response = BuddyBoss_Guard::dispatch( 'GET', 'user-reactions', $params );
		$envelope = BuddyBoss_Guard::to_envelope( $response );

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		$rows = array();
		foreach ( (array) $envelope['data'] as $reaction ) {
			$reaction = (array) $reaction;
			$rows[]   = array(
				// This id is what `remove` takes — the type id is `reaction_id`.
				'user_reaction_id' => isset( $reaction['id'] ) ? (int) $reaction['id'] : null,
				'reaction_id'      => isset( $reaction['reaction_id'] ) ? (int) $reaction['reaction_id'] : null,
				'user_id'          => isset( $reaction['user_id'] ) ? (int) $reaction['user_id'] : null,
				'item_id'          => isset( $reaction['item_id'] ) ? (int) $reaction['item_id'] : null,
				'item_type'        => $reaction['item_type'] ?? null,
				'date'             => $reaction['date_created'] ?? null,
			);
		}

		return BuddyBoss_Guard::success(
			array(
				'action'    => 'list-user-reactions',
				'reactions' => $rows,
				'returned'  => count( $rows ),
				'total'     => BuddyBoss_Guard::total_from( $response ),
				'note'      => __( 'Pass user_reaction_id (not reaction_id) to action=remove.', 'devxpert-pro' ),
			)
		);
	}

	/**
	 * React to an item.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function add( array $input ): array {
		$item_id     = (int) ( $input['item_id'] ?? 0 );
		$reaction_id = (int) ( $input['reaction_id'] ?? 0 );

		if ( $item_id <= 0 || $reaction_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'add needs item_id and reaction_id. Use action=list for the reaction ids this site offers.', 'devxpert-pro' ),
				'devxpert_missing_parameters'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch(
				'POST',
				'user-reactions',
				array(
					'item_id'     => $item_id,
					'item_type'   => (string) ( $input['item_type'] ?? 'activity' ),
					'reaction_id' => $reaction_id,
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
				'action'           => 'add',
				'user_reaction_id' => isset( $raw['id'] ) ? (int) $raw['id'] : null,
				'item_id'          => $item_id,
				'reaction_id'      => $reaction_id,
				'note'             => __( 'Keep user_reaction_id — it is what action=remove needs.', 'devxpert-pro' ),
			)
		);
	}

	/**
	 * Take back a reaction.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function remove( array $input ): array {
		$user_reaction_id = (int) ( $input['user_reaction_id'] ?? 0 );

		if ( $user_reaction_id <= 0 ) {
			return BuddyBoss_Guard::failure(
				__( 'remove needs user_reaction_id — the id of one person\'s reaction, which action=add returns and action=list-user-reactions lists. The reaction TYPE id will not work here.', 'devxpert-pro' ),
				'devxpert_missing_user_reaction_id'
			);
		}

		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'DELETE', 'user-reactions/' . $user_reaction_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return $envelope;
		}

		return BuddyBoss_Guard::success(
			array(
				'action'           => 'remove',
				'user_reaction_id' => $user_reaction_id,
			)
		);
	}
}
