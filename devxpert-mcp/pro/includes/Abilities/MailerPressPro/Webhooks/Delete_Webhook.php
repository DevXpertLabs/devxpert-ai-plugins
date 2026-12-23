<?php
/**
 * Ability: mailerpress-pro/delete-webhook
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/webhooks/{webhook_id`.
 *
 * Permanently delete a webhook. Requires confirm_webhook_id matching webhook_id exactly as guardrail.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro/Webhooks
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro\Webhooks;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPressPro\MailerPress_Pro_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Webhook extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-webhook',
			'slug_label'     => __( 'Delete a MailerPress Pro webhook (destructive)', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/delete-webhook',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress Pro webhook (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete a webhook. Requires confirm_webhook_id matching webhook_id exactly as guardrail.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'webhook_id', 'confirm_webhook_id' ),
					'properties' => array(
						'webhook_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Webhook id.' ),
						'confirm_webhook_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'MUST equal webhook_id exactly. Aborts otherwise.' ),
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
						'sub_group' => 'webhooks-destructive',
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
		try {
			$webhook_id = trim( (string) ( $input['webhook_id'] ?? '' ) );
			$confirm_webhook_id = trim( (string) ( $input['confirm_webhook_id'] ?? '' ) );
			if ( '' === $webhook_id || '' === $confirm_webhook_id ) { return array( 'success' => false, 'message' => __( 'webhook_id and confirm_webhook_id are both required.', 'devxpert-mcp' ), 'error_code' => 'invalid_delete_input' ); }
			if ( $webhook_id !== $confirm_webhook_id ) { return array( 'success' => false, 'message' => sprintf( /* translators: 1: confirm_webhook_id value, 2: webhook_id value */ __( 'Guardrail mismatch: confirm_webhook_id %1$s does not equal webhook_id %2$s. Delete aborted.', 'devxpert-mcp' ), $confirm_webhook_id, $webhook_id ), 'error_code' => 'delete_guardrail_mismatch' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'DELETE', 'webhooks/' . $webhook_id, array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
