<?php
/**
 * Ability: mailerpress-pro/delete-embed-key
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/embed/keys/{id`.
 *
 * Permanently delete an embed API key. Any embed form using it stops working immediately. Requires confirm_id matching id.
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

final class Delete_Embed_Key extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-embed-key',
			'slug_label'     => __( 'Delete a MailerPress Pro embed API key (destructive)', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/delete-embed-key',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress Pro embed API key (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete an embed API key. Any embed form using it stops working immediately. Requires confirm_id matching id.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Embed key id.' ),
						'confirm_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'MUST equal `id` exactly.' ),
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
						'sub_group' => 'embed-keys-destructive',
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
			$id = (int) ( $input['id'] ?? 0 );
			$confirm_id = (int) ( $input['confirm_id'] ?? 0 );
			if ( $id <= 0 || $confirm_id <= 0 ) { return array( 'success' => false, 'message' => __( 'positive id and confirm_id are both required.', 'devxpert-mcp' ), 'error_code' => 'invalid_delete_input' ); }
			if ( $id !== $confirm_id ) { return array( 'success' => false, 'message' => sprintf( /* translators: 1: confirm_id value, 2: id value */ __( 'Guardrail mismatch: confirm_id %1$d does not equal id %2$d. Delete aborted.', 'devxpert-mcp' ), $confirm_id, $id ), 'error_code' => 'delete_guardrail_mismatch' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'DELETE', 'embed/keys/' . $id, array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
