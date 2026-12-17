<?php
/**
 * Ability: mailerpress/check-email-validity
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/contact/check-email`.
 *
 * Test whether an email already exists as a contact on this site. Returns `{exists: bool}`. Use before create-contact to avoid dup errors, or during import prep. `exclude_id` skips one contact (useful when checking against a contact being renamed).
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

final class Check_Email_Validity extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'check-email-validity',
			'slug_label'     => __( 'Check MailerPress email validity', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/check-email-validity',
			'args'           => array(
				'label'               => __( 'Check MailerPress email validity', 'devxpert-pro' ),
				'description'         => __( 'Test whether an email already exists as a contact on this site. Returns `{exists: bool}`. Use before create-contact to avoid dup errors, or during import prep. `exclude_id` skips one contact (useful when checking against a contact being renamed).', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'email' ),
					'properties' => array(
						'email' => array( 'type' => 'string', 'minLength' => 3, 'maxLength' => 254, 'description' => 'Email to check.' ),
						'exclude_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Optional. Contact id to exclude from the check.' ),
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
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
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
			$params = array( 'email' => (string) ( $input['email'] ?? '' ) );
			if ( isset( $input['exclude_id'] ) ) { $params['exclude_id'] = (int) $input['exclude_id']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'contact/check-email', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
