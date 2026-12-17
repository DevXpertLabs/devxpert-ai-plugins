<?php
/**
 * Ability: mailerpress/send-confirmation-email
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/contact//{id}//confirm`.
 *
 * Trigger the double-opt-in confirmation email for a pending contact. Flips subscription_status from `pending` to `subscribed` on click. External side-effect: an email is actually sent.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Contacts
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Contacts;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Send_Confirmation_Email extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'send-confirmation-email',
			'slug_label'     => __( 'Resend MailerPress double-opt-in confirmation', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/send-confirmation-email',
			'args'           => array(
				'label'               => __( 'Resend MailerPress double-opt-in confirmation', 'devxpert-pro' ),
				'description'         => __( 'Trigger the double-opt-in confirmation email for a pending contact. Flips subscription_status from `pending` to `subscribed` on click. External side-effect: an email is actually sent.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Contact id (must be in `pending` subscription_status).' ),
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
						'sub_group' => 'contacts',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		if ( ! MailerPress_Guard::is_available() ) {
			return MailerPress_Guard::unavailable_envelope();
		}
		try {
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive contact id is required.', 'devxpert-pro' ), 'error_code' => 'invalid_contact_id' ); }
			$params = array();
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'contact/' . $id . '/confirm', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
