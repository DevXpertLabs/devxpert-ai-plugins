<?php
/**
 * Ability: learndash/delete-notification
 *
 * Destructive tier.
 *
 * Deleting a notification stops future sends of it; already-sent emails are
 * obviously unaffected, and no learner data is touched. The guardrail is the
 * subject line resolved server-side (D18), and trashing is the default since
 * it is reversible and equally stops the sends.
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

final class Delete_Notification extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-notification',
			'slug_label'     => __( 'LearnDash Delete Notification', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/delete-notification',
			'args'           => array(
				'label'               => __( 'Delete a LearnDash notification email (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Delete a notification email. DESTRUCTIVE. Requires confirm_title to exactly match the notification\'s current subject. Future sends stop; emails already sent are unaffected and no learner data is touched. Prefer force=false, which trashes it and is reversible — a trashed notification does not send either, so trashing is usually what you want.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'notification_id', 'confirm_title' ),
					'properties' => array(
						'notification_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The notification post id to delete.',
						),
						'confirm_title'   => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the notification's current subject on this site. Aborts otherwise.",
						),
						'force'           => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'false trashes it (reversible, and it stops sending either way). true deletes permanently.',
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
						'sub_group' => 'notifications-destructive',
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

			$mismatch = LearnDash_Guard::confirm_title(
				(string) ( $input['confirm_title'] ?? '' ),
				(string) $post->post_title
			);
			if ( null !== $mismatch ) {
				return $mismatch;
			}

			$force   = ! empty( $input['force'] );
			$title   = (string) $post->post_title;
			$trigger = (string) get_post_meta( $id, LearnDash_Guard::NOTIFICATION_META_PREFIX . 'trigger', true );

			$deleted = $force ? wp_delete_post( $id, true ) : wp_trash_post( $id );

			if ( ! $deleted ) {
				return LearnDash_Guard::failure(
					__( 'WordPress refused to delete the notification. It may already be gone, or a plugin blocked the deletion.', 'devxpert-pro' ),
					'learndash_delete_failed'
				);
			}

			return LearnDash_Guard::success(
				array(
					'notification_id' => $id,
					'title'           => $title,
					'trigger'         => $trigger,
					'permanent'       => $force,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
