<?php
/**
 * Ability: mailerpress-pro/delete-woocommerce-email-template
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/woocommerce-emails/{type`.
 *
 * Remove the MailerPress override for a WC email type so WooCommerce falls back to its own template. Requires confirm_type guardrail + WooCommerce active.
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

final class Delete_WooCommerce_Email_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-woocommerce-email-template',
			'slug_label'     => __( 'Delete a MailerPress Pro WooCommerce transactional-email override (destructive)', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/delete-woocommerce-email-template',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress Pro WooCommerce transactional-email override (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Remove the MailerPress override for a WC email type so WooCommerce falls back to its own template. Requires confirm_type guardrail + WooCommerce active.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'type', 'confirm_type' ),
					'properties' => array(
						'type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'WooCommerce email type slug.' ),
						'confirm_type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'MUST equal `type` exactly. Aborts otherwise.' ),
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
						'sub_group' => 'wc-emails-destructive',
						'tab_group' => MailerPress_Pro_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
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
				'message'    => __( 'WooCommerce is not active on this site. This ability requires both MailerPress Pro AND WooCommerce.', 'devxpert-mcp' ),
				'error_code' => 'woocommerce_unavailable',
			);
		}
		try {
			$type = trim( (string) ( $input['type'] ?? '' ) );
			$confirm_type = trim( (string) ( $input['confirm_type'] ?? '' ) );
			if ( '' === $type || '' === $confirm_type ) { return array( 'success' => false, 'message' => __( 'type and confirm_type are both required.', 'devxpert-mcp' ), 'error_code' => 'invalid_delete_input' ); }
			if ( $type !== $confirm_type ) { return array( 'success' => false, 'message' => sprintf( /* translators: 1: confirm_type value, 2: type value */ __( 'Guardrail mismatch: confirm_type %1$s does not equal type %2$s. Delete aborted.', 'devxpert-mcp' ), $confirm_type, $type ), 'error_code' => 'delete_guardrail_mismatch' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'DELETE', 'woocommerce-emails/' . $type, array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
