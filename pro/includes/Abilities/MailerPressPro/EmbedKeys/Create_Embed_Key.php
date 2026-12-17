<?php
/**
 * Ability: mailerpress-pro/create-embed-key
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/embed/keys`.
 *
 * Create a new embed-form API key. The raw `key` value is ONLY returned in this response — store it immediately, MailerPress cannot re-issue it later.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro/EmbedKeys
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro\EmbedKeys;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPressPro\MailerPress_Pro_Guard;

defined( 'ABSPATH' ) || exit;

final class Create_Embed_Key extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'create-embed-key',
			'slug_label'     => __( 'Create a MailerPress Pro embed API key', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/create-embed-key',
			'args'           => array(
				'label'               => __( 'Create a MailerPress Pro embed API key', 'devxpert-pro' ),
				'description'         => __( 'Create a new embed-form API key. The raw `key` value is ONLY returned in this response — store it immediately, MailerPress cannot re-issue it later.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'name' ),
					'properties' => array(
						'name' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Human name for the key.' ),
						'allowed_domain' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Optional origin domain to lock the key to. Empty = any domain.' ),
						'rate_limit_requests' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 10000, 'description' => 'Max requests per window. Default 5.' ),
						'rate_limit_window' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 86400, 'description' => 'Rate-limit window in seconds. Default 60.' ),
						'notes' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 2000, 'description' => 'Optional freeform notes.' ),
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
						'sub_group' => 'embed-keys',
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
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'POST', 'embed/keys', array( 'name' => (string) ( $input['name'] ?? '' ), 'allowed_domain' => (string) ( $input['allowed_domain'] ?? '' ), 'rate_limit_requests' => (int) ( $input['rate_limit_requests'] ?? 5 ), 'rate_limit_window' => (int) ( $input['rate_limit_window'] ?? 60 ), 'notes' => (string) ( $input['notes'] ?? '' ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
