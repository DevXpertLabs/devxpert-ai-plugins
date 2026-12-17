<?php
/**
 * Ability: buddyboss/list-forums
 *
 * The forum tree — the id resolver for topics, replies and forum writes.
 *
 * **This ability walks the hierarchy itself, which the underlying route cannot
 * do.** `GET /forums` resolves its parent as
 * `! empty( $request['parent'] ) ? $request['parent'] : 0`, so a falsy or absent
 * parent always means "top level" and there is no value that means "anywhere".
 * Asked for the site's forums, the bare route answers with the root forums only
 * and gives no indication that sub-forums exist. For a resolver whose entire job
 * is turning a forum name into an id, silently omitting every nested forum would
 * make it wrong most of the time on any site organised into categories.
 *
 * So the default here is a bounded breadth-first walk: fetch a level, then fetch
 * the children of everything in it, to `max_depth`. That costs one request per
 * forum with children rather than one overall, which is why `max_depth` is
 * capped and why hitting the cap is reported rather than passed over — a
 * truncated tree that claims to be complete is the failure this ability exists
 * to avoid.
 *
 * `status` also defaults wider than BuddyBoss's `publish,private`: hidden forums
 * are included, for the same reason hidden groups are in `list-groups`.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Forums
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Forums;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Forums extends Ability_Definition {

	/**
	 * Hard ceiling on the walk, independent of what the caller asks for.
	 *
	 * Each level costs one request per forum that has children. bbPress trees
	 * are conventionally two deep, so this is generous; it exists to stop a
	 * pathological or circular hierarchy turning one ability call into hundreds
	 * of REST dispatches.
	 */
	private const MAX_DEPTH_CEILING = 5;

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'list-forums',
			'slug_label'     => __( 'BuddyBoss List Forums', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/list-forums',
			'args'           => array(
				'label'               => __( 'List the discussion forums, including sub-forums', 'devxpert-pro' ),
				'description'         => __( 'Returns the forums on this site with their ids, titles, parents, depth, status and topic counts — the id is what list-topics and every forum write needs. Sub-forums ARE included by default: the underlying BuddyBoss route can only return the children of one parent and treats a missing parent as top-level, so a plain request would list the root forums and silently omit everything nested under them. Hidden forums are included too. Pass parent to list one branch, or set include_subforums false for the root level alone. Forums attached to a group are marked, since those are administered through the group rather than on their own.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'            => array(
							'type'        => 'string',
							'description' => 'Free-text match against forum titles and content.',
						),
						'parent'            => array(
							'type'        => 'integer',
							'description' => 'List this forum\'s branch instead of the whole tree. 0 (the default) starts at the root.',
						),
						'include_subforums' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Walk into sub-forums. Set false for one level only — much cheaper, but incomplete on any nested site.',
						),
						'max_depth'         => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 5,
							'default'     => 3,
							'description' => 'How many levels to walk. The response reports whether the limit cut the tree short.',
						),
						'status'            => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'publish', 'private', 'hidden' ),
							),
							'description' => 'Restrict to these statuses. Defaults to all three; BuddyBoss itself omits hidden.',
						),
						'per_page'          => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => 'Max forums fetched per level.',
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
						'sub_group' => 'forums',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'forums' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 50 ) ) );
			$root     = (int) ( $input['parent'] ?? 0 );
			$recurse  = ! array_key_exists( 'include_subforums', $input ) || ! empty( $input['include_subforums'] );

			$max_depth = (int) ( $input['max_depth'] ?? 3 );
			$max_depth = max( 1, min( self::MAX_DEPTH_CEILING, $max_depth ) );
			if ( ! $recurse ) {
				$max_depth = 1;
			}

			$status = ! empty( $input['status'] )
				? array_values( array_map( 'strval', (array) $input['status'] ) )
				: array( 'publish', 'private', 'hidden' );

			$search = trim( (string) ( $input['search'] ?? '' ) );

			$forums    = array();
			$seen      = array();
			$frontier  = array( $root );
			$depth     = 0;
			$truncated = false;
			$requests  = 0;

			while ( ! empty( $frontier ) && $depth < $max_depth ) {
				$next = array();

				foreach ( $frontier as $parent_id ) {
					$params = array(
						'parent'   => $parent_id,
						'status'   => $status,
						'per_page' => $per_page,
						'orderby'  => 'title',
						'order'    => 'asc',
					);

					if ( '' !== $search ) {
						$params['search'] = $search;
					}

					$response = BuddyBoss_Guard::dispatch( 'GET', 'forums', $params );
					++$requests;

					$envelope = BuddyBoss_Guard::to_envelope( $response );
					if ( empty( $envelope['success'] ) ) {
						// One branch failing must not lose the levels already
						// walked — the partial tree is still a usable resolver,
						// and `errors` says which branch is missing.
						$forums[] = array(
							'error'     => $envelope['message'] ?? null,
							'parent_id' => $parent_id,
						);
						continue;
					}

					foreach ( (array) $envelope['data'] as $forum ) {
						$forum = (array) $forum;
						$id    = isset( $forum['id'] ) ? (int) $forum['id'] : 0;

						// A circular parent chain would otherwise loop until the
						// depth ceiling, re-fetching the same branch each pass.
						if ( $id <= 0 || isset( $seen[ $id ] ) ) {
							continue;
						}
						$seen[ $id ] = true;

						$summary  = $this->summarize( $forum, $depth );
						$forums[] = $summary;

						// Only queue forums that actually have children. Each
						// record carries its own `sub_forums`, so the walk never
						// has to guess — which is also what keeps the truncation
						// warning below honest instead of firing on every leaf.
						if ( $summary['sub_forum_count'] > 0 ) {
							$next[] = $id;
						}
					}
				}

				$frontier = $next;
				++$depth;
			}

			// Anything still queued when the walk stopped is a forum KNOWN to have
			// children that were never read — not merely a leaf we stopped at.
			// Saying so is the difference between a bounded answer and a wrong
			// one; firing it on every leaf would be the opposite, training a
			// caller to ignore the warning that matters.
			$unexplored = $recurse ? array_values( $frontier ) : array();
			$truncated  = ! empty( $unexplored );

			$data = array(
				'forums'             => $forums,
				'count'              => count( $forums ),
				'root_parent'        => $root,
				'depth_walked'       => $depth,
				'max_depth'          => $max_depth,
				'rest_requests'      => $requests,
				'statuses'           => $status,
				'subforums_included' => $recurse,
			);

			if ( $truncated ) {
				$data['truncated']            = true;
				$data['unexplored_forum_ids'] = $unexplored;
				$data['warnings']             = array(
					sprintf(
						/* translators: 1: the depth limit reached, 2: comma-separated forum ids */
						__( 'The walk stopped at %1$d levels. Forum(s) %2$s are known to contain sub-forums that are NOT in this list. Re-run with a higher max_depth, or pass parent set to one of those ids.', 'devxpert-pro' ),
						$max_depth,
						implode( ', ', $unexplored )
					),
				);
			}

			if ( ! $recurse ) {
				$data['warnings'] = array(
					__( 'Only the top level was read because include_subforums was false. Any nested forums are missing from this list.', 'devxpert-pro' ),
				);
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Reduce one forum record, keeping the fields a caller routes on.
	 *
	 * @param array<string, mixed> $forum Raw forum record.
	 * @param int                  $depth Zero-based depth from the requested root.
	 * @return array<string, mixed>
	 */
	private function summarize( array $forum, int $depth ): array {
		// Delegated, not repeated. `group` is '' on a standalone forum and a whole
		// group RECORD on a group forum — never a list of ids — so extracting it
		// takes more care than it looks, and having two copies of that logic is
		// how this file kept reporting [7,1,1,2026,1] after the shared version
		// was fixed.
		$group_ids = Forum_Shapes::group_ids( $forum );

		$sub_forums = array_values( (array) ( $forum['sub_forums'] ?? array() ) );

		return array(
			'id'                => (int) $forum['id'],
			'title'             => $forum['title']['rendered'] ?? ( $forum['title']['raw'] ?? null ),
			'slug'              => $forum['slug'] ?? null,
			'parent_id'         => isset( $forum['parent'] ) ? (int) $forum['parent'] : 0,
			'depth'             => $depth,
			'status'            => $forum['status'] ?? null,
			// BuddyBoss's counts are cumulative — they include everything in the
			// sub-forums too, so a category showing 40 topics may hold none
			// itself. Named to say so rather than inviting the wrong reading.
			'total_topic_count' => isset( $forum['total_topic_count'] ) ? (int) $forum['total_topic_count'] : null,
			'total_reply_count' => isset( $forum['total_reply_count'] ) ? (int) $forum['total_reply_count'] : null,
			'sub_forum_count'   => count( $sub_forums ),
			// A category is a container: bbPress refuses topics posted directly
			// into one, so a caller resolving "where do I post this" needs it.
			'is_forum_category' => ! empty( $forum['is_forum_category'] ),
			'is_closed'         => ! empty( $forum['is_closed'] ),
			'last_active'       => $forum['last_active_time'] ?? null,
			// A group forum is administered through its group; naming that here
			// saves a caller trying to edit it as a standalone forum.
			'group_ids'         => $group_ids,
			'is_group_forum'    => ! empty( $group_ids ),
			'link'              => $forum['link'] ?? null,
		);
	}
}
