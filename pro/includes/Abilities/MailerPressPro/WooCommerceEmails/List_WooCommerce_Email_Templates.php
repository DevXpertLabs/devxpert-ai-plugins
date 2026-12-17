<?php
/**
 * Ability: mailerpress-pro/list-woocommerce-email-templates
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/woocommerce-emails`.
 *
 * Return every WooCommerce transactional email type and its MailerPress override state. Read-only. Requires WooCommerce to be active.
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

final class List_WooCommerce_Email_Templates extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'list-woocommerce-email-templates',
			'slug_label'     => __( 'List MailerPress Pro WooCommerce transactional-email templates', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/list-woocommerce-email-templates',
			'args'           => array(
				'label'               => __( 'List MailerPress Pro WooCommerce transactional-email templates', 'devxpert-pro' ),
				'description'         => __( 'Return every WooCommerce transactional email type and its MailerPress override state. Read-only. Requires WooCommerce to be active.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(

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
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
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
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'GET', 'woocommerce-emails', array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
