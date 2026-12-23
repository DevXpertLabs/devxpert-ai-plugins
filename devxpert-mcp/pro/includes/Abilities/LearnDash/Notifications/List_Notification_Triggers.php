<?php
/**
 * Ability: learndash/list-notification-triggers
 *
 * Lists the events a notification can fire on.
 *
 * Hardcoded on the guard rather than read at runtime, because unlike the
 * Achievements trigger list this one has no accessor and no filter in the
 * add-on — there is nothing to read. Sourced from the trigger handling in
 * `learndash-notifications/includes/post-type.php`.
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

final class List_Notification_Triggers extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-notification-triggers',
			'slug_label'     => __( 'LearnDash List Notification Triggers', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-notification-triggers',
			'args'           => array(
				'label'               => __( 'List the LearnDash notification triggers', 'devxpert-mcp' ),
				'description'         => __( 'List the events a notification email can be sent on — course enrolment and completion, lesson and topic completion, quiz pass or fail, group enrolment, assignment upload and approval, essay grading, course expiry, and learner inactivity. Use one of these keys as the trigger when creating a notification with manage-notification.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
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
			$rows = array();
			foreach ( LearnDash_Guard::NOTIFICATION_TRIGGERS as $trigger ) {
				$rows[] = array( 'trigger' => $trigger );
			}

			return LearnDash_Guard::success(
				array(
					'triggers' => $rows,
					'total'    => count( $rows ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
