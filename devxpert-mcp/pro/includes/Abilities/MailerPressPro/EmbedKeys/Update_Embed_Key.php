<?php
/**
 * Ability: mailerpress-pro/update-embed-key
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/embed/keys/{id`.
 *
 * Update the metadata of an existing embed API key. Cannot re-issue the raw key value.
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

final class Update_Embed_Key extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'update-embed-key',
			'slug_label'     => __( 'Update a MailerPress Pro embed API key', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/update-embed-key',
			'args'           => array(
				'label'               => __( 'Update a MailerPress Pro embed API key', 'devxpert-pro' ),
				'description'         => __( 'Update the metadata of an existing embed API key. Cannot re-issue the raw key value.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Embed key numeric id.' ),
						'name' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Updated name.' ),
						'allowed_domain' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Updated allowed origin domain.' ),
						'rate_limit_requests' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 10000, 'description' => 'Updated max requests per window.' ),
						'rate_limit_window' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 86400, 'description' => 'Updated window in seconds.' ),
						'notes' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 2000, 'description' => 'Updated notes.' ),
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
			$id = (int) ( $input['id'] ?? 0 ); if ( $id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive embed key id is required.', 'devxpert-pro' ), 'error_code' => 'invalid_embed_key_id' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'PUT', 'embed/keys/' . $id, array( 'name' => (string) ( $input['name'] ?? '' ), 'allowed_domain' => (string) ( $input['allowed_domain'] ?? '' ), 'rate_limit_requests' => (int) ( $input['rate_limit_requests'] ?? 5 ), 'rate_limit_window' => (int) ( $input['rate_limit_window'] ?? 60 ), 'notes' => (string) ( $input['notes'] ?? '' ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
