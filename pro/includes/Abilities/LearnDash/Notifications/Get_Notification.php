<?php
/**
 * Ability: learndash/get-notification
 *
 * Returns one notification in full, including its email body.
 *
 * The body is where LearnDash's merge shortcodes live, so it is returned raw
 * rather than rendered — an agent editing the copy needs to see the
 * placeholders it must preserve.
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

final class Get_Notification extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-notification',
			'slug_label'     => __( 'LearnDash Get Notification', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-notification',
			'args'           => array(
				'label'               => __( 'Get one LearnDash notification email', 'devxpert-pro' ),
				'description'         => __( 'Fetch a single notification: its subject, raw email body including any LearnDash merge shortcodes, the trigger that fires it, recipient, scope and send delay. The body is returned unrendered so the shortcodes are visible and can be preserved when editing.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'notification_id' ),
					'properties' => array(
						'notification_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The notification post id. See list-notifications.',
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
			$id   = (int) ( $input['notification_id'] ?? 0 );
			$post = get_post( $id );

			if ( ! $post instanceof \WP_Post || LearnDash_Guard::NOTIFICATION_POST_TYPE !== $post->post_type ) {
				return LearnDash_Guard::not_found_envelope( 'notification', $id );
			}

			$data         = LearnDash_Guard::summarize_notification( $post );
			$data['body'] = (string) $post->post_content;

			return LearnDash_Guard::success( array( 'notification' => $data ) );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
