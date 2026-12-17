<?php
/**
 * Ability: mailerpress-pro/send-test-wordpress-email
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/wordpress-emails/{type . /test`.
 *
 * Send a test rendering of the currently-configured template for a WP email type to `to`. Has an external side effect (an email is actually sent) — always warns the operator before invoking.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro/WordPressEmails
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro\WordPressEmails;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPressPro\MailerPress_Pro_Guard;

defined( 'ABSPATH' ) || exit;

final class Send_Test_WordPress_Email extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'send-test-wordpress-email',
			'slug_label'     => __( 'Send a test MailerPress Pro WordPress transactional email', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/send-test-wordpress-email',
			'args'           => array(
				'label'               => __( 'Send a test MailerPress Pro WordPress transactional email', 'devxpert-pro' ),
				'description'         => __( 'Send a test rendering of the currently-configured template for a WP email type to `to`. Has an external side effect (an email is actually sent) — always warns the operator before invoking.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'type', 'to' ),
					'properties' => array(
						'type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'WordPress email type slug.' ),
						'to' => array( 'type' => 'string', 'minLength' => 3, 'maxLength' => 254, 'description' => 'Destination email address.' ),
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
						'sub_group' => 'wp-emails',
						'tab_group' => MailerPress_Pro_Guard::TAB_GROUP,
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
		if ( ! MailerPress_Pro_Guard::is_available() ) {
			return MailerPress_Pro_Guard::unavailable_envelope();
		}
		try {
			$type = trim( (string) ( $input['type'] ?? '' ) ); if ( '' === $type ) { return array( 'success' => false, 'message' => __( 'A non-empty type slug is required.', 'devxpert-pro' ), 'error_code' => 'invalid_email_type' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'POST', 'wordpress-emails/' . $type . '/test', array( 'to' => (string) ( $input['to'] ?? '' ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
