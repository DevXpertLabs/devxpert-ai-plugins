<?php
/**
 * Ability: buddyboss/search-community
 *
 * Search across members, groups, forums and activity in one call.
 *
 * **BuddyBoss's Network Search has no REST route.** The `bp-search` component
 * powers the site's own search box through template functions and registers no
 * endpoint at all — verified by searching the component for `register_rest_route`
 * and finding none. So there is no unified index to query, and an ability
 * claiming to offer one would be claiming something that does not exist.
 *
 * What this does instead is fan out: it sends the same term to each component's
 * own list route, which every one of them supports, and merges the results. That
 * is honest about what it is, and it reports which components it actually
 * searched — because a site with groups switched off has not searched groups, and
 * an empty result from a narrower sweep than the caller imagined is the failure
 * mode worth preventing.
 *
 * The trade-off is real and is stated: relevance ranking is per-component, so
 * results are grouped by kind rather than interleaved by score. There is no
 * cross-component ranking to be had without an index.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Reporting
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Reporting;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Search_Community extends Ability_Definition {

	/**
	 * What can be searched, and what each needs.
	 *
	 * @var array<string, array{route: string, component: string}>
	 */
	private const TARGETS = array(
		'members'  => array(
			'route'     => 'members',
			'component' => 'members',
		),
		'groups'   => array(
			'route'     => 'groups',
			'component' => 'groups',
		),
		'forums'   => array(
			'route'     => 'forums',
			'component' => 'forums',
		),
		'topics'   => array(
			'route'     => 'topics',
			'component' => 'forums',
		),
		'activity' => array(
			'route'     => 'activity',
			'component' => 'activity',
		),
	);

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'search-community',
			'slug_label'     => __( 'BuddyBoss Search Community', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/search-community',
			'args'           => array(
				'label'               => __( 'Search members, groups, forums and activity at once', 'devxpert-mcp' ),
				'description'         => __( 'Searches several parts of the community for one term and returns the matches grouped by kind. BuddyBoss\'s Network Search feature has no REST endpoint, so this fans the term out across each component\'s own list route rather than querying a unified index — which means results are ranked within each kind and not against each other. The response always reports which kinds were actually searched and which were skipped because their component is switched off, so a thin result set is never mistaken for a thorough one.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'search' ),
					'properties' => array(
						'search'   => array(
							'type'        => 'string',
							'description' => 'The term to look for.',
						),
						'types'    => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'members', 'groups', 'forums', 'topics', 'activity' ),
							),
							'description' => 'Which kinds to search. Defaults to all of them.',
						),
						'per_type' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 50,
							'default'     => 10,
							'description' => 'Max results from each kind.',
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
						'sub_group' => 'reporting',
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
			$search = trim( (string) ( $input['search'] ?? '' ) );

			if ( '' === $search ) {
				return BuddyBoss_Guard::failure(
					__( 'search is required.', 'devxpert-mcp' ),
					'devxpert_missing_search'
				);
			}

			$requested = ! empty( $input['types'] )
				? array_values( array_map( 'strval', (array) $input['types'] ) )
				: array_keys( self::TARGETS );

			$per_type = max( 1, min( 50, (int) ( $input['per_type'] ?? 10 ) ) );

			$results  = array();
			$searched = array();
			$skipped  = array();

			foreach ( $requested as $type ) {
				if ( ! isset( self::TARGETS[ $type ] ) ) {
					continue;
				}

				$target = self::TARGETS[ $type ];

				// Skipped rather than failed: one inactive component must not
				// take the whole search down, but it must be named, because a
				// caller counting on "groups" having been searched is otherwise
				// misled by an empty groups list.
				if ( ! BuddyBoss_Guard::component_active( $target['component'] ) ) {
					$skipped[] = array(
						'type'   => $type,
						'reason' => sprintf(
							/* translators: %s: component slug */
							__( 'the %s component is not active', 'devxpert-mcp' ),
							$target['component']
						),
					);
					continue;
				}

				$params = array(
					'search'   => $search,
					'per_page' => $per_type,
				);

				// Each list route has its own idea of a sensible default scope,
				// and several of them filter on activity. Force the widest one
				// available so a search is a search.
				if ( 'members' === $type || 'groups' === $type ) {
					$params['type'] = 'alphabetical';
				}

				if ( 'groups' === $type ) {
					$params['show_hidden'] = true;
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch( 'GET', $target['route'], $params )
				);

				if ( empty( $envelope['success'] ) ) {
					$skipped[] = array(
						'type'   => $type,
						'reason' => $envelope['message'] ?? __( 'the request failed', 'devxpert-mcp' ),
					);
					continue;
				}

				$searched[] = $type;

				$rows = array();
				foreach ( (array) $envelope['data'] as $item ) {
					$rows[] = $this->summarize( (array) $item, $type );
				}

				$results[ $type ] = array(
					'matches' => $rows,
					'count'   => count( $rows ),
				);
			}

			$total = 0;
			foreach ( $results as $group ) {
				$total += $group['count'];
			}

			return BuddyBoss_Guard::success(
				array(
					'search'        => $search,
					'results'       => $results,
					'total_matches' => $total,
					'searched'      => $searched,
					'skipped'       => $skipped,
					'note'          => __( 'Results are ranked within each kind, not across kinds — BuddyBoss exposes no unified search index over REST, so this queries each component separately.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Reduce one match to id, label and link, whatever kind it is.
	 *
	 * A merged search is only useful if the rows share a shape; branching on
	 * kind to read a title would push the merge back onto the caller.
	 *
	 * @param array<string, mixed> $item Raw record.
	 * @param string               $type Which kind it is.
	 * @return array<string, mixed>
	 */
	private function summarize( array $item, string $type ): array {
		$label = null;

		if ( isset( $item['name'] ) ) {
			$label = wp_strip_all_tags( (string) $item['name'] );
		} elseif ( isset( $item['title']['rendered'] ) ) {
			$label = wp_strip_all_tags( (string) $item['title']['rendered'] );
		} elseif ( isset( $item['title'] ) && is_string( $item['title'] ) ) {
			$label = wp_strip_all_tags( $item['title'] );
		} elseif ( isset( $item['content_stripped'] ) ) {
			$label = mb_strimwidth( (string) $item['content_stripped'], 0, 80, '…' );
		}

		return array(
			'type'  => $type,
			'id'    => isset( $item['id'] ) ? (int) $item['id'] : null,
			'label' => $label,
			'link'  => $item['link'] ?? null,
		);
	}
}
