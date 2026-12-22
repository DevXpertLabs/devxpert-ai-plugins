<?php
/**
 * Ability: mailerpress-pro/send-test-woocommerce-email
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/woocommerce-emails/{type . /test`.
 *
 * Send a test rendering of the currently-configured template for a WooCommerce email type. Requires WooCommerce to be active. Has an external side effect.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro/WooCommerceEmails
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro\WooCommerceEmails;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPressPro\MailerPress_Pro_Guard;

defined( 'ABSPATH' ) || exit;

final class Send_Test_WooCommerce_Email extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'send-test-woocommerce-email',
			'slug_label'     => __( 'Send a test MailerPress Pro WooCommerce transactional email', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/send-test-woocommerce-email',
			'args'           => array(
				'label'               => __( 'Send a test MailerPress Pro WooCommerce transactional email', 'devxpert-mcp' ),
				'description'         => __( 'Send a test rendering of the currently-configured template for a WooCommerce email type. Requires WooCommerce to be active. Has an external side effect.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'type', 'to' ),
					'properties' => array(
						'type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'WooCommerce email type slug.' ),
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
						'sub_group' => 'wc-emails',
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
		if ( ! MailerPress_Pro_Guard::has_woocommerce() ) {
			return array(
				'success'    => false,
				'message'    => __( 'WooCommerce is not active on this site. This ability requires both MailerPress Pro AND WooCommerce.', 'devxpert-mcp' ),
				'error_code' => 'woocommerce_unavailable',
			);
		}
		try {
			$type = trim( (string) ( $input['type'] ?? '' ) ); if ( '' === $type ) { return array( 'success' => false, 'message' => __( 'A non-empty type slug is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_email_type' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'POST', 'woocommerce-emails/' . $type . '/test', array( 'to' => (string) ( $input['to'] ?? '' ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
