<?php
/**
 * Ability: buddyboss/search-recipients
 *
 * Resolve names to user ids that can actually receive a message.
 *
 * Distinct from `list-members` on purpose: this route answers "who may this
 * person message", which is narrower than "who exists". BuddyBoss lets a site
 * restrict messaging to connections, or to members of shared groups, and it
 * honours blocks — so a member id that `list-members` returns quite happily may
 * be unable to receive anything. Discovering that from a failed send is slower
 * and less clear than asking first.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Messages
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Messages;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Search_Recipients extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'search-recipients',
			'slug_label'     => __( 'BuddyBoss Search Message Recipients', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/search-recipients',
			'args'           => array(
				'label'               => __( 'Find members who can be messaged', 'devxpert-pro' ),
				'description'         => __( 'Searches for members who are able to RECEIVE a private message, which is narrower than the member directory: a site can restrict messaging to connections or to members of shared groups, and blocks are honoured, so somebody list-members returns may still be unreachable. Use this before send-message to resolve names to ids and to find out in advance whether the message can be delivered at all.', 'devxpert-pro' ),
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
							'description' => 'Name or login fragment to match.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max results.',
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
						'sub_group' => 'messages',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'messages' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$params = array(
				'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
			);

			$search = trim( (string) ( $input['search'] ?? '' ) );
			if ( '' !== $search ) {
				$params['term'] = $search;
			}

			$response = BuddyBoss_Guard::dispatch( 'GET', 'messages/search-recipients', $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows = array();
			foreach ( (array) $envelope['data'] as $recipient ) {
				$recipient = (array) $recipient;
				$rows[]    = array(
					'user_id' => isset( $recipient['id'] ) ? (int) $recipient['id'] : null,
					'name'    => $recipient['name'] ?? null,
					'type'    => $recipient['type'] ?? null,
				);
			}

			return BuddyBoss_Guard::success(
				array(
					'recipients' => $rows,
					'returned'   => count( $rows ),
					'total'      => BuddyBoss_Guard::total_from( $response ),
					'note'       => empty( $rows )
						? __( 'Nobody matched. This list is restricted to members who can actually be messaged, so a member who exists may still be absent here because of the site\'s messaging rules or a block.', 'devxpert-pro' )
						: null,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
