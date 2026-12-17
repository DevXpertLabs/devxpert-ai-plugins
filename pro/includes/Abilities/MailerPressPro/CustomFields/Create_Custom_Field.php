<?php
/**
 * Ability: mailerpress-pro/create-custom-field
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/custom-fields`.
 *
 * Register a new contact custom-field definition. `field_key` must be a stable machine slug (alphanum + underscore/hyphen) — MailerPress uses it as the storage key.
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

final class Create_Custom_Field extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'create-custom-field',
			'slug_label'     => __( 'Create a MailerPress Pro contact custom field', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/create-custom-field',
			'args'           => array(
				'label'               => __( 'Create a MailerPress Pro contact custom field', 'devxpert-pro' ),
				'description'         => __( 'Register a new contact custom-field definition. `field_key` must be a stable machine slug (alphanum + underscore/hyphen) — MailerPress uses it as the storage key.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'field_key', 'label', 'type' ),
					'properties' => array(
						'field_key' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Machine slug. Lowercase / underscore / hyphen only.' ),
						'label' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Human display label.' ),
						'type' => array( 'type' => 'string', 'enum' => array( 'text', 'number', 'select', 'checkbox', 'date' ), 'description' => 'Field type.' ),
						'options' => array( 'type' => 'array', 'description' => 'For type=select: array of {label, value} objects. Ignored for other types.' ),
						'required' => array( 'type' => 'boolean', 'description' => 'Whether the field is required on contact-facing forms.' ),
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
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'POST', 'custom-fields', array( 'field_key' => (string) ( $input['field_key'] ?? '' ), 'label' => (string) ( $input['label'] ?? '' ), 'type' => (string) ( $input['type'] ?? '' ), 'options' => (array) ( $input['options'] ?? array() ), 'required' => (bool) ( $input['required'] ?? false ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
