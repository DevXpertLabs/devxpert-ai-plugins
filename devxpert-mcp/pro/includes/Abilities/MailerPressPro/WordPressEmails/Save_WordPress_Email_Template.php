<?php
/**
 * Ability: mailerpress-pro/save-wordpress-email-template
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/wordpress-emails/{type`.
 *
 * Attach a MailerPress campaign as the template for a specific WP transactional email type (e.g. new-user, password-reset). Set status to `custom` to enable, `default` to fall back to WP's own template, `disabled` to suppress the email entirely.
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

final class Save_WordPress_Email_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'save-wordpress-email-template',
			'slug_label'     => __( 'Save a MailerPress Pro WordPress transactional-email template override', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/save-wordpress-email-template',
			'args'           => array(
				'label'               => __( 'Save a MailerPress Pro WordPress transactional-email template override', 'devxpert-mcp' ),
				'description'         => __( 'Attach a MailerPress campaign as the template for a specific WP transactional email type (e.g. new-user, password-reset). Set status to `custom` to enable, `default` to fall back to WP\'s own template, `disabled` to suppress the email entirely.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'type' ),
					'properties' => array(
						'type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'WordPress email type slug (e.g. `new_user`, `password_reset`).' ),
						'status' => array( 'type' => 'string', 'enum' => array( 'default', 'custom', 'disabled' ) ),
						'campaign_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'MailerPress campaign id to use as the template. Required when status=custom.' ),
						'subject' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Optional subject override.' ),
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
			$type = trim( (string) ( $input['type'] ?? '' ) ); if ( '' === $type ) { return array( 'success' => false, 'message' => __( 'A non-empty type slug is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_email_type' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'POST', 'wordpress-emails/' . $type, array( 'status' => (string) ( $input['status'] ?? '' ), 'campaign_id' => (int) ( $input['campaign_id'] ?? 0 ), 'subject' => (string) ( $input['subject'] ?? '' ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
