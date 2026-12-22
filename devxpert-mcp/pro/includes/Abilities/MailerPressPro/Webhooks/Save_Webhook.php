<?php
/**
 * Ability: mailerpress-pro/save-webhook
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/webhooks/{webhook_id`.
 *
 * Create or update an incoming webhook by id. If `secret` is omitted MailerPress generates a random one on first save. `webhook_id` must be alphanumeric with hyphens / underscores only.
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

final class Save_Webhook extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'save-webhook',
			'slug_label'     => __( 'Save (create or update) a MailerPress Pro webhook', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/save-webhook',
			'args'           => array(
				'label'               => __( 'Save (create or update) a MailerPress Pro webhook', 'devxpert-mcp' ),
				'description'         => __( 'Create or update an incoming webhook by id. If `secret` is omitted MailerPress generates a random one on first save. `webhook_id` must be alphanumeric with hyphens / underscores only.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'webhook_id' ),
					'properties' => array(
						'webhook_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Webhook id. Alphanumeric + underscore + hyphen only.' ),
						'secret' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Optional secret. If empty and no existing secret, MailerPress generates one.' ),
						'enabled' => array( 'type' => 'boolean', 'description' => 'Whether the webhook is active.' ),
						'description' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 500, 'description' => 'Optional human description.' ),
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
						'sub_group' => 'webhooks',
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
			$webhook_id = trim( (string) ( $input['webhook_id'] ?? '' ) ); if ( '' === $webhook_id || ! preg_match( '/^[a-zA-Z0-9_-]+$/', $webhook_id ) ) { return array( 'success' => false, 'message' => __( 'webhook_id must be non-empty and match /^[a-zA-Z0-9_-]+$/.', 'devxpert-mcp' ), 'error_code' => 'invalid_webhook_id' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'POST', 'webhooks/' . $webhook_id, array( 'secret' => (string) ( $input['secret'] ?? '' ), 'enabled' => (bool) ( $input['enabled'] ?? true ), 'description' => (string) ( $input['description'] ?? '' ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
