<?php
/**
 * Ability: mailerpress-pro/update-custom-field
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/custom-fields/{field_key`.
 *
 * Update an existing custom-field definition. Identified by `field_key`; MailerPress also accepts an `id` in the body for extra safety.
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

final class Update_Custom_Field extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'update-custom-field',
			'slug_label'     => __( 'Update a MailerPress Pro contact custom field', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/update-custom-field',
			'args'           => array(
				'label'               => __( 'Update a MailerPress Pro contact custom field', 'devxpert-pro' ),
				'description'         => __( 'Update an existing custom-field definition. Identified by `field_key`; MailerPress also accepts an `id` in the body for extra safety.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'field_key' ),
					'properties' => array(
						'field_key' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Machine slug of the existing field.' ),
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Optional numeric id. Sent verbatim in the JSON body.' ),
						'label' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Updated display label.' ),
						'type' => array( 'type' => 'string', 'enum' => array( 'text', 'number', 'select', 'checkbox', 'date' ) ),
						'options' => array( 'type' => 'object', 'description' => 'Updated select options.' ),
						'required' => array( 'type' => 'boolean', 'description' => 'Whether the field is required.' ),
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
						'sub_group' => 'custom-fields',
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
			$field_key = trim( (string) ( $input['field_key'] ?? '' ) ); if ( '' === $field_key ) { return array( 'success' => false, 'message' => __( 'field_key is required.', 'devxpert-pro' ), 'error_code' => 'invalid_field_key' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'PUT', 'custom-fields/' . $field_key, array( 'id' => (int) ( $input['id'] ?? 0 ), 'label' => (string) ( $input['label'] ?? '' ), 'type' => (string) ( $input['type'] ?? '' ), 'options' => (array) ( $input['options'] ?? array() ), 'required' => (bool) ( $input['required'] ?? false ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
