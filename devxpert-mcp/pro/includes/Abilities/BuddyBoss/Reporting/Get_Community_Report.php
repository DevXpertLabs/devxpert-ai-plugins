<?php
/**
 * Ability: buddyboss/get-community-report
 *
 * Aggregate figures for the community: engagement, members, groups.
 *
 * Built from counts rather than from an analytics store, because BuddyBoss keeps
 * none. Every number here is computed at request time from the same tables the
 * directories read, which has two consequences worth stating rather than
 * discovering: the figures are current rather than historical, and there is no
 * way to ask what they were last month.
 *
 * **The engagement numbers are the ones most easily misread.** "Active members"
 * counts members with recorded activity in the window, and recorded activity
 * depends on the components a site has switched on — a community with activity
 * feeds disabled will report almost nobody as active while being perfectly
 * healthy. Each figure therefore carries what it actually counted.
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

final class Get_Community_Report extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-community-report',
			'slug_label'     => __( 'BuddyBoss Get Community Report', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-community-report',
			'args'           => array(
				'label'               => __( 'Report on community size, engagement and groups', 'devxpert-mcp' ),
				'description'         => __( 'Returns aggregate figures: how many members, how many are active, how many groups and of what privacy, how much activity and of what kind. Everything is computed live from the same tables the directories read — BuddyBoss stores no analytics history, so these are current figures and there is no way to ask what they were previously. Read the caveats attached to each section: "active members" depends on recorded activity, so a site with activity feeds switched off will report very few active members while being perfectly healthy.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'sections' => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'members', 'groups', 'engagement', 'content' ),
							),
							'description' => 'Which parts to compute. Defaults to all.',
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
			$sections = ! empty( $input['sections'] )
				? array_values( array_map( 'strval', (array) $input['sections'] ) )
				: array( 'members', 'groups', 'engagement', 'content' );

			$data = array( 'generated_for' => BuddyBoss_Guard::rest_base() );

			if ( in_array( 'members', $sections, true ) ) {
				$data['members'] = $this->members();
			}

			if ( in_array( 'groups', $sections, true ) ) {
				$data['groups'] = $this->groups();
			}

			if ( in_array( 'engagement', $sections, true ) ) {
				$data['engagement'] = $this->engagement();
			}

			if ( in_array( 'content', $sections, true ) ) {
				$data['content'] = $this->content();
			}

			$data['caveat'] = __( 'All figures are computed live. BuddyBoss keeps no analytics history, so these cannot be compared against a previous period from within this suite.', 'devxpert-mcp' );

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Every forum on the site, nested ones included.
	 *
	 * Counts the `forum` post type directly because `GET /forums` cannot express
	 * "anywhere" — it falls back to top-level only. Statuses are summed rather
	 * than taking `publish` alone, since private and hidden forums are still
	 * forums and an administrator's report should say so.
	 *
	 * @return int|null
	 */
	private function forum_post_count(): ?int {
		if ( ! post_type_exists( 'forum' ) ) {
			return null;
		}

		$counts = wp_count_posts( 'forum' );

		if ( ! is_object( $counts ) ) {
			return null;
		}

		$total = 0;
		foreach ( array( 'publish', 'private', 'hidden' ) as $status ) {
			if ( isset( $counts->{$status} ) ) {
				$total += (int) $counts->{$status};
			}
		}

		return $total;
	}

	/**
	 * Member totals.
	 *
	 * @return array<string, mixed>
	 */
	private function members(): array {
		$total  = function_exists( 'bp_core_get_total_member_count' ) ? (int) \bp_core_get_total_member_count() : null;
		$active = function_exists( 'bp_core_get_active_member_count' ) ? (int) \bp_core_get_active_member_count() : null;

		return array(
			'total'  => $total,
			'active' => $active,
			// The gap between these two is the figure people actually want, and
			// it is the one most often misattributed to churn.
			'note'   => __( '"Active" counts members with recorded last-activity. Members who joined and have not visited since are counted in total but not in active — that is not the same as having left.', 'devxpert-mcp' ),
		);
	}

	/**
	 * Group totals, broken down by privacy.
	 *
	 * @return array<string, mixed>
	 */
	private function groups(): array {
		if ( ! BuddyBoss_Guard::component_active( 'groups' ) ) {
			return array(
				'available' => false,
				'reason'    => __( 'The groups component is not active.', 'devxpert-mcp' ),
			);
		}

		$by_status = array();

		foreach ( array( 'public', 'private', 'hidden' ) as $status ) {
			$response = BuddyBoss_Guard::dispatch(
				'GET',
				'groups',
				array(
					'status'      => array( $status ),
					'per_page'    => 1,
					'show_hidden' => true,
					'type'        => 'alphabetical',
				)
			);

			$envelope = BuddyBoss_Guard::to_envelope( $response );

			$by_status[ $status ] = ! empty( $envelope['success'] )
				? ( BuddyBoss_Guard::total_from( $response ) ?? 0 )
				: null;
		}

		return array(
			'available' => true,
			'total'     => function_exists( 'groups_get_total_group_count' ) ? (int) \groups_get_total_group_count() : null,
			'by_status' => $by_status,
		);
	}

	/**
	 * Activity volume.
	 *
	 * @return array<string, mixed>
	 */
	private function engagement(): array {
		if ( ! BuddyBoss_Guard::component_active( 'activity' ) ) {
			return array(
				'available' => false,
				'reason'    => __( 'The activity component is not active, so there is no engagement data to report. This does not mean the community is inactive.', 'devxpert-mcp' ),
			);
		}

		$total = null;

		if ( function_exists( 'bp_activity_get' ) ) {
			$activity = \bp_activity_get(
				array(
					'per_page'    => 1,
					'count_total' => true,
					'show_hidden' => true,
				)
			);

			$total = isset( $activity['total'] ) ? (int) $activity['total'] : null;
		}

		$spam = null;

		$spam_response = BuddyBoss_Guard::dispatch(
			'GET',
			'activity',
			array(
				'status'   => 'spam_only',
				'per_page' => 1,
			)
		);

		$spam_envelope = BuddyBoss_Guard::to_envelope( $spam_response );

		if ( ! empty( $spam_envelope['success'] ) ) {
			$spam = BuddyBoss_Guard::total_from( $spam_response ) ?? 0;
		}

		return array(
			'available'      => true,
			'activity_items' => $total,
			'spam_items'     => $spam,
			'note'           => __( 'Activity items include system records such as group joins, not only things members wrote.', 'devxpert-mcp' ),
		);
	}

	/**
	 * Content volume across forums and media.
	 *
	 * @return array<string, mixed>
	 */
	private function content(): array {
		$content = array();

		if ( BuddyBoss_Guard::component_active( 'forums' ) ) {
			// Forums are counted from the post type, NOT from the forums route.
			// That route resolves a missing parent to 0, so its total is the
			// number of TOP-LEVEL forums — an understatement on any site with
			// categories, and one this report reproduced before it was caught.
			// Topics and replies have no such restriction.
			$content['forums'] = $this->forum_post_count();

			foreach ( array( 'topics', 'reply' ) as $route ) {
				$response = BuddyBoss_Guard::dispatch( 'GET', $route, array( 'per_page' => 1 ) );
				$envelope = BuddyBoss_Guard::to_envelope( $response );

				$key             = 'reply' === $route ? 'replies' : $route;
				$content[ $key ] = ! empty( $envelope['success'] )
					? ( BuddyBoss_Guard::total_from( $response ) ?? 0 )
					: null;
			}
		}

		if ( BuddyBoss_Guard::component_active( 'media' ) ) {
			foreach ( array( 'media', 'document', 'video' ) as $route ) {
				$response = BuddyBoss_Guard::dispatch( 'GET', $route, array( 'per_page' => 1 ) );
				$envelope = BuddyBoss_Guard::to_envelope( $response );

				$key             = 'media' === $route ? 'photos' : $route . 's';
				$content[ $key ] = ! empty( $envelope['success'] )
					? ( BuddyBoss_Guard::total_from( $response ) ?? 0 )
					: null;
			}
		}

		if ( empty( $content ) ) {
			return array(
				'available' => false,
				'reason'    => __( 'Neither the forums nor the media component is active.', 'devxpert-mcp' ),
			);
		}

		return array(
			'available' => true,
			'counts'    => $content,
			// A forum count with top-level forums only would understate the site;
			// these come from the routes' own totals, which are not scoped that
			// way, but it is worth saying what was counted.
			'note'      => __( 'Counts are of items visible to this administrator across the whole site, including private and hidden ones.', 'devxpert-mcp' ),
		);
	}
}
