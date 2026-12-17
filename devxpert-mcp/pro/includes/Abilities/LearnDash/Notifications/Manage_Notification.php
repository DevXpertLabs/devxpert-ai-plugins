<?php
/**
 * Ability: learndash/manage-notification
 *
 * Omnibus create/update for notification emails (D17).
 *
 * The add-on has no public write API — its save path is a `save_post`
 * callback reading `$_POST` — so this is `wp_insert_post()` plus meta.
 *
 * Two things decide whether a notification ever sends, and neither is
 * enforced upstream: it must be published, and its trigger must be one the
 * add-on recognises. A typo'd trigger saves happily and the notification is
 * simply inert, so it is validated here against the known list.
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

final class Manage_Notification extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-notification',
			'slug_label'     => __( 'LearnDash Manage Notification', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-notification',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash notification email', 'devxpert-pro' ),
				'description'         => __( 'Create a notification email or update an existing one. Set action=create with a title, trigger and body, or action=update with a notification_id. The title is the email subject and the body is its content — LearnDash merge shortcodes such as [user_login], [course_title] and [quiz_title] work there and are stored raw. Scope it to a specific course, lesson, topic, quiz or group, or leave the scope empty to fire for all of them. delay plus delay_unit send it later rather than immediately. Status defaults to publish, because a draft notification never sends.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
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
							'enum'        => array( 'create', 'update' ),
							'description' => 'create requires title and trigger. update requires notification_id.',
						),
						'notification_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update.',
						),
						'title'           => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'The email subject. Required for action=create.',
						),
						'body'            => array(
							'type'        => 'string',
							'description' => 'The email body. LearnDash merge shortcodes are preserved verbatim.',
						),
						'trigger'         => array(
							'type'        => 'string',
							'description' => 'The event that sends it. Required for action=create. See list-notification-triggers.',
						),
						'recipient'       => array(
							'type'        => 'string',
							'description' => 'Who receives it, e.g. the learner, the admin, a group leader, or a literal email address.',
						),
						'status'          => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private' ),
							'description' => 'Post status. Defaults to publish — a draft notification never sends.',
						),
						'delay'           => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Send this long after the trigger. 0 sends immediately.',
						),
						'delay_unit'      => array(
							'type'        => 'string',
							'enum'        => array( 'minutes', 'hours', 'days', 'weeks' ),
							'description' => 'Unit for delay.',
						),
						'bcc'             => array(
							'type'        => 'string',
							'description' => 'Comma-separated BCC addresses.',
						),
						'course_id'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Scope to one course. Omit to fire for all.',
						),
						'lesson_id'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Scope to one lesson.',
						),
						'topic_id'        => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Scope to one topic.',
						),
						'quiz_id'         => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Scope to one quiz.',
						),
						'group_id'        => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Scope to one group.',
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
			$action = trim( (string) ( $input['action'] ?? '' ) );
			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return LearnDash_Guard::failure(
					__( 'action must be either "create" or "update".', 'devxpert-pro' ),
					'learndash_invalid_action'
				);
			}

			$trigger = trim( (string) ( $input['trigger'] ?? '' ) );

			// A typo'd trigger saves happily and the notification is simply
			// inert, so it is rejected here rather than discovered months later.
			if ( '' !== $trigger && ! in_array( $trigger, LearnDash_Guard::NOTIFICATION_TRIGGERS, true ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: 1: submitted trigger, 2: comma-separated list of valid triggers */
						__( '%1$s is not a notification trigger. Valid triggers: %2$s.', 'devxpert-pro' ),
						'"' . $trigger . '"',
						implode( ', ', LearnDash_Guard::NOTIFICATION_TRIGGERS )
					),
					'learndash_unknown_trigger'
				);
			}

			if ( 'create' === $action ) {
				if ( '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
					return LearnDash_Guard::failure(
						__( 'A non-empty title is required — it is the email subject.', 'devxpert-pro' ),
						'learndash_missing_title'
					);
				}

				if ( '' === $trigger ) {
					return LearnDash_Guard::failure(
						__( 'A trigger is required to create a notification — without one it can never send. See list-notification-triggers.', 'devxpert-pro' ),
						'learndash_missing_trigger'
					);
				}

				$id = wp_insert_post(
					array(
						'post_type'    => LearnDash_Guard::NOTIFICATION_POST_TYPE,
						'post_title'   => (string) $input['title'],
						'post_content' => (string) ( $input['body'] ?? '' ),
						'post_status'  => (string) ( $input['status'] ?? 'publish' ),
					),
					true
				);
			} else {
				$id   = (int) ( $input['notification_id'] ?? 0 );
				$post = get_post( $id );

				if ( ! $post instanceof \WP_Post || LearnDash_Guard::NOTIFICATION_POST_TYPE !== $post->post_type ) {
					return LearnDash_Guard::not_found_envelope( 'notification', $id );
				}

				$payload = array();
				foreach ( array(
					'title'  => 'post_title',
					'body'   => 'post_content',
					'status' => 'post_status',
				) as $in => $out ) {
					if ( isset( $input[ $in ] ) ) {
						$payload[ $out ] = (string) $input[ $in ];
					}
				}

				if ( ! empty( $payload ) ) {
					$payload['ID'] = $id;
					$id            = wp_update_post( $payload, true );
				}
			}

			if ( is_wp_error( $id ) ) {
				return LearnDash_Guard::to_envelope( $id );
			}

			$id   = (int) $id;
			$post = get_post( $id );

			if ( ! $post instanceof \WP_Post ) {
				return LearnDash_Guard::failure(
					__( 'The notification was written but could not be read back. Check the WordPress debug log.', 'devxpert-pro' ),
					'learndash_write_readback_failed'
				);
			}

			$prefix = LearnDash_Guard::NOTIFICATION_META_PREFIX;

			if ( '' !== $trigger ) {
				update_post_meta( $id, $prefix . 'trigger', $trigger );
			}

			foreach ( array( 'recipient', 'delay', 'delay_unit', 'bcc', 'course_id', 'lesson_id', 'topic_id', 'quiz_id', 'group_id' ) as $key ) {
				if ( array_key_exists( $key, $input ) ) {
					update_post_meta( $id, $prefix . $key, $input[ $key ] );
				}
			}

			$data = array(
				'action'       => $action,
				'notification' => LearnDash_Guard::summarize_notification( $post ),
			);

			if ( 'publish' !== $post->post_status ) {
				$data['warnings'] = array(
					__( 'This notification is not published, so it will never send.', 'devxpert-pro' ),
				);
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
