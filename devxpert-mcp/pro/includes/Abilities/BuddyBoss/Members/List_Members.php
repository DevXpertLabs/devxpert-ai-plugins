<?php
/**
 * Ability: buddyboss/list-members
 *
 * The member directory — the id resolver almost every other ability depends on.
 *
 * Nearly every write in this suite takes a user id, and an agent handed a name
 * or an email has no other way to turn it into one. Ships early for that
 * reason: a half-built suite with this in it is still usable.
 *
 * `type` maps to BuddyBoss's own directory scopes rather than being invented
 * here. The default is deliberately `alphabetical` and NOT `active`, even
 * though `active` is what BuddyBoss's own directory shows: `active` filters on
 * recorded last-activity, so on a quiet or freshly-imported community it
 * returns zero members on a site that plainly has them. "0 members" is a far
 * more damaging answer than an unsorted one, because it reads as authoritative.
 * An empty first page is cross-checked against the real member count and
 * explained rather than returned bare.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Members
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Members;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Members extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-members',
			'slug_label'     => __( 'BuddyBoss List Members', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-members',
			'args'           => array(
				'label'               => __( 'List members of this BuddyBoss community', 'devxpert-mcp' ),
				'description'         => __( 'Search and page the member directory. Returns each member\'s id, name, login, avatar and last activity — the id is what every other ability in this group needs. Filter with search (matches name and login), or narrow with type. Two scopes always return every member — alphabetical (the default) and newest, by registration date. The other three filter on recorded engagement: active orders by last activity, online lists members seen in the last few minutes, and popular ranks by connection count, so any of them can legitimately return nothing on a quiet community. If that happens the response says so and reports the real member count rather than leaving you to read zero as empty. Pass member_type to restrict to one profile type; see list-community-taxonomies.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'      => array(
							'type'        => 'string',
							'description' => 'Free-text match against member name and login.',
						),
						'type'        => array(
							'type'        => 'string',
							'enum'        => array( 'alphabetical', 'active', 'newest', 'random', 'online', 'popular' ),
							'default'     => 'alphabetical',
							'description' => 'Directory scope. `alphabetical` and `newest` always return every member. `active`, `online` and `popular` filter on recorded activity or connections, so they can return nothing on a quiet site even when members exist.',
						),
						'member_type' => array(
							'type'        => 'string',
							'description' => 'Restrict to one profile type. See list-community-taxonomies.',
						),
						'include'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Only these user ids.',
						),
						'exclude'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => 'Omit these user ids.',
						),
						'per_page'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'        => array(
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
						'sub_group' => 'members',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'members' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$params = array(
				'per_page' => max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
				'page'     => max( 1, (int) ( $input['page'] ?? 1 ) ),
				'type'     => (string) ( $input['type'] ?? 'alphabetical' ),
			);

			foreach ( array( 'search', 'member_type' ) as $key ) {
				$value = trim( (string) ( $input[ $key ] ?? '' ) );
				if ( '' !== $value ) {
					$params[ $key ] = $value;
				}
			}

			foreach ( array( 'include', 'exclude' ) as $key ) {
				if ( ! empty( $input[ $key ] ) ) {
					$params[ $key ] = array_values( array_map( 'intval', (array) $input[ $key ] ) );
				}
			}

			$response = BuddyBoss_Guard::dispatch( 'GET', 'members', $params );
			$envelope = BuddyBoss_Guard::to_envelope( $response );

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$rows = array();
			foreach ( (array) $envelope['data'] as $member ) {
				$member = (array) $member;
				$rows[] = array(
					'id'            => isset( $member['id'] ) ? (int) $member['id'] : null,
					'name'          => $member['name'] ?? null,
					'user_login'    => $member['user_login'] ?? null,
					'mention_name'  => $member['mention_name'] ?? null,
					'last_activity' => isset( $member['last_activity']['date'] ) ? $member['last_activity']['date'] : null,
					'link'          => $member['link'] ?? null,
				);
			}

			$data = array(
				'members'  => $rows,
				'returned' => count( $rows ),
				'total'    => BuddyBoss_Guard::total_from( $response ),
				'scope'    => $params['type'],
				'page'     => $params['page'],
				'per_page' => $params['per_page'],
			);

			// An empty page on a site that plainly has members means the scope
			// filtered them all out, not that the community is empty. `active`,
			// `online` and `popular` all depend on recorded activity, which a
			// quiet or freshly-imported site simply does not have — and
			// "0 members" is a far more damaging answer to return than a slow
			// one, because it looks authoritative.
			if ( empty( $rows ) && 1 === $params['page'] && function_exists( 'bp_core_get_total_member_count' ) ) {
				$site_total = (int) \bp_core_get_total_member_count();

				if ( $site_total > 0 ) {
					$data['site_member_count'] = $site_total;
					$data['warnings']          = array(
						sprintf(
							/* translators: 1: the directory scope used, 2: total members on the site */
							__( 'The %1$s scope returned nothing, but this site has %2$d member(s). That scope filters on recorded activity or connections, which this community has none of yet. Re-run with type=alphabetical or type=newest to see every member.', 'devxpert-mcp' ),
							$params['type'],
							$site_total
						),
					);
				}
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
