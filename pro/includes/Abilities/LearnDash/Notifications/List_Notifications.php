<?php
/**
 * Ability: learndash/list-notifications
 *
 * Lists notification emails.
 *
 * Reports the trigger, recipient and scope of each, because a notification
 * scoped to a course that no longer exists still looks active in wp-admin
 * and simply never sends.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Notifications
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Notifications;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Notifications extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-notifications',
			'slug_label'     => __( 'LearnDash List Notifications', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-notifications',
			'args'           => array(
				'label'               => __( 'List LearnDash notification emails', 'devxpert-pro' ),
				'description'         => __( 'List the notification emails configured on this site, each with the event that fires it, who receives it, any course/lesson/topic/quiz it is scoped to, and its send delay. Filter by trigger to see everything firing on one event. A notification only sends while published, and the status is reported for that reason.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'trigger'  => array(
							'type'        => 'string',
							'description' => 'Only notifications firing on this trigger. See list-notification-triggers.',
						),
						'status'   => array(
							'type'        => 'string',
							'description' => 'Post status filter. Defaults to any.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'     => array(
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
						'sub_group' => 'notifications',
						'tab_group' => LearnDash_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = LearnDash_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		if ( ! LearnDash_Guard::has_notifications() ) {
			return LearnDash_Guard::addon_required_envelope( 'Notifications' );
		}

		try {
			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
			$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
			$status   = trim( (string) ( $input['status'] ?? '' ) );

			$args = array(
				'post_type'      => LearnDash_Guard::NOTIFICATION_POST_TYPE,
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'post_status'    => '' !== $status ? $status : 'any',
			);

			$trigger = trim( (string) ( $input['trigger'] ?? '' ) );
			if ( '' !== $trigger ) {
				$args['meta_key']   = LearnDash_Guard::NOTIFICATION_META_PREFIX . 'trigger'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filtering by trigger is the point of the filter.
				$args['meta_value'] = $trigger; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			}

			$query = new \WP_Query( $args );

			$rows = array();
			foreach ( $query->posts as $post ) {
				if ( $post instanceof \WP_Post ) {
					$rows[] = LearnDash_Guard::summarize_notification( $post );
				}
			}

			return LearnDash_Guard::success(
				array(
					'notifications' => $rows,
					'total'         => (int) $query->found_posts,
					'total_pages'   => (int) $query->max_num_pages,
					'page'          => $page,
					'per_page'      => $per_page,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
