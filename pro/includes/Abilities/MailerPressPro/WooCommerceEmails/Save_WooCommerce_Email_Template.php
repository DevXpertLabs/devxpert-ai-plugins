<?php
/**
 * Ability: mailerpress-pro/save-woocommerce-email-template
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/woocommerce-emails/{type`.
 *
 * Attach a MailerPress campaign as the template for a specific WooCommerce transactional email type. Requires WooCommerce to be active.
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

final class Save_WooCommerce_Email_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'save-woocommerce-email-template',
			'slug_label'     => __( 'Save a MailerPress Pro WooCommerce transactional-email override', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/save-woocommerce-email-template',
			'args'           => array(
				'label'               => __( 'Save a MailerPress Pro WooCommerce transactional-email override', 'devxpert-pro' ),
				'description'         => __( 'Attach a MailerPress campaign as the template for a specific WooCommerce transactional email type. Requires WooCommerce to be active.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'type' ),
					'properties' => array(
						'type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'WooCommerce email type slug.' ),
						'status' => array( 'type' => 'string', 'enum' => array( 'default', 'custom', 'disabled' ) ),
						'campaign_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'MailerPress campaign id.' ),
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
				'message'    => __( 'WooCommerce is not active on this site. This ability requires both MailerPress Pro AND WooCommerce.', 'devxpert-pro' ),
				'error_code' => 'woocommerce_unavailable',
			);
		}
		try {
			$type = trim( (string) ( $input['type'] ?? '' ) ); if ( '' === $type ) { return array( 'success' => false, 'message' => __( 'A non-empty type slug is required.', 'devxpert-pro' ), 'error_code' => 'invalid_email_type' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'POST', 'woocommerce-emails/' . $type, array( 'status' => (string) ( $input['status'] ?? '' ), 'campaign_id' => (int) ( $input['campaign_id'] ?? 0 ), 'subject' => (string) ( $input['subject'] ?? '' ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
