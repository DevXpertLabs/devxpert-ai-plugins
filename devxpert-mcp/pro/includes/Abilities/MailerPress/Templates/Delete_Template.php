<?php
/**
 * Ability: mailerpress/delete-template
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/templates//{id}`.
 *
 * Permanently delete a template. Campaigns that were BASED on this template are NOT affected — they carry their own snapshot. Requires `confirm_name` matching the template's current title as guardrail.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Templates
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Templates;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-template',
			'slug_label'     => __( 'Delete a MailerPress email template (destructive)', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/delete-template',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress email template (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete a template. Campaigns that were BASED on this template are NOT affected — they carry their own snapshot. Requires `confirm_name` matching the template\'s current title as guardrail.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Template id.' ),
						'confirm_name' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'MUST equal the template\'s current title.' ),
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
						'sub_group' => 'templates-destructive',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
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
		if ( ! MailerPress_Guard::is_available() ) {
			return MailerPress_Guard::unavailable_envelope();
		}
		try {
			$id           = (int) ( $input['id'] ?? 0 );
			$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );
			if ( $id <= 0 || '' === $confirm_name ) { return array( 'success' => false, 'message' => __( 'positive template id and confirm_name are both required.', 'devxpert-mcp' ), 'error_code' => 'invalid_delete_input' ); }
			$lookup      = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'template/' . $id, array() ) );
			$actual_name = '';
			if ( ! empty( $lookup['success'] ) && ( is_array( $lookup['data'] ?? null ) || is_object( $lookup['data'] ?? null ) ) ) { $row = (array) $lookup['data']; $actual_name = (string) ( $row['title'] ?? $row['name'] ?? '' ); }
			if ( '' === $actual_name ) { return array( 'success' => false, 'message' => sprintf( /* translators: %d: template id */ __( 'Guardrail lookup failed — template id %d not found. Delete aborted.', 'devxpert-mcp' ), $id ), 'error_code' => 'delete_guardrail_lookup_failed' ); }
			if ( 0 !== strcasecmp( $actual_name, $confirm_name ) ) { return array( 'success' => false, 'message' => sprintf( /* translators: 1: confirm_name, 2: id, 3: actual */ __( 'Guardrail mismatch: confirm_name %1$s does not match template %2$d\'s current title %3$s. Delete aborted.', 'devxpert-mcp' ), $confirm_name, $id, $actual_name ), 'error_code' => 'delete_guardrail_mismatch' ); }
			$params = array();
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'DELETE', 'templates/' . $id, $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
