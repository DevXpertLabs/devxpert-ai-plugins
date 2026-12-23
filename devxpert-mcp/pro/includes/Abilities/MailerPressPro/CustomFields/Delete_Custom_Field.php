<?php
/**
 * Ability: mailerpress-pro/delete-custom-field
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/custom-fields/{field_key`.
 *
 * Permanently delete a contact custom-field definition AND every stored value across all contacts. Requires confirm_field_key matching the field_key as guardrail.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro/CustomFields
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro\CustomFields;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPressPro\MailerPress_Pro_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Custom_Field extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-custom-field',
			'slug_label'     => __( 'Delete a MailerPress Pro custom field (destructive)', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/delete-custom-field',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress Pro custom field (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete a contact custom-field definition AND every stored value across all contacts. Requires confirm_field_key matching the field_key as guardrail.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'field_key', 'confirm_field_key' ),
					'properties' => array(
						'field_key' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Machine slug of the field to delete.' ),
						'confirm_field_key' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'MUST equal `field_key` exactly. Aborts otherwise.' ),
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
						'sub_group' => 'custom-fields-destructive',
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
			$field_key = trim( (string) ( $input['field_key'] ?? '' ) );
			$confirm_field_key = trim( (string) ( $input['confirm_field_key'] ?? '' ) );
			if ( '' === $field_key || '' === $confirm_field_key ) { return array( 'success' => false, 'message' => __( 'field_key and confirm_field_key are both required.', 'devxpert-mcp' ), 'error_code' => 'invalid_delete_input' ); }
			if ( $field_key !== $confirm_field_key ) { return array( 'success' => false, 'message' => sprintf( /* translators: 1: confirm_field_key value, 2: field_key value */ __( 'Guardrail mismatch: confirm_field_key %1$s does not equal field_key %2$s. Delete aborted.', 'devxpert-mcp' ), $confirm_field_key, $field_key ), 'error_code' => 'delete_guardrail_mismatch' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'DELETE', 'custom-fields/' . $field_key, array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
