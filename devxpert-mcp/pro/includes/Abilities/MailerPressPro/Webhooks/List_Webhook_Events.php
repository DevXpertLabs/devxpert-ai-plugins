<?php
/**
 * Ability: mailerpress-pro/list-webhook-events
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/webhooks/events`.
 *
 * Enumerate every outgoing webhook event type (name, description, sample payload shape). Use this before authoring a save-webhook call so you know which events to subscribe to. Read-only.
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

final class List_Webhook_Events extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'list-webhook-events',
			'slug_label'     => __( 'List MailerPress Pro webhook event catalogue', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/list-webhook-events',
			'args'           => array(
				'label'               => __( 'List MailerPress Pro webhook event catalogue', 'devxpert-mcp' ),
				'description'         => __( 'Enumerate every outgoing webhook event type (name, description, sample payload shape). Use this before authoring a save-webhook call so you know which events to subscribe to. Read-only.', 'devxpert-mcp' ),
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
						'sub_group' => 'webhooks',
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
		try {
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'GET', 'webhooks/events', array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
