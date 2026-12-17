<?php
/**
 * Ability: mailerpress/create-free-custom-field
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/custom-field`.
 *
 * Create a contact custom-field definition via the FREE plugin's endpoint (`POST /custom-field`). Distinct from `mailerpress-pro/create-custom-field` which uses the Pro-only `/custom-fields` (plural) route. Use this on sites without MailerPress Pro.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Contacts
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Contacts;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Create_Free_Custom_Field extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'create-free-custom-field',
			'slug_label'     => __( 'Create a MailerPress custom-field definition (free plugin)', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/create-free-custom-field',
			'args'           => array(
				'label'               => __( 'Create a MailerPress custom-field definition (free plugin)', 'devxpert-pro' ),
				'description'         => __( 'Create a contact custom-field definition via the FREE plugin\'s endpoint (`POST /custom-field`). Distinct from `mailerpress-pro/create-custom-field` which uses the Pro-only `/custom-fields` (plural) route. Use this on sites without MailerPress Pro.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'field_key', 'label', 'type' ),
					'properties' => array(
						'field_key' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Machine slug (alphanumeric + underscore + hyphen).' ),
						'label' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Human display label.' ),
						'type' => array( 'type' => 'string', 'enum' => array( 'text', 'number', 'select', 'checkbox', 'date' ), 'description' => 'Field type.' ),
						'options' => array( 'type' => 'object', 'description' => 'For type=select: array of {label, value} options.' ),
						'required' => array( 'type' => 'boolean', 'description' => 'Whether required on contact-facing forms.' ),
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
						'sub_group' => 'contacts',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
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
		if ( ! MailerPress_Guard::is_available() ) {
			return MailerPress_Guard::unavailable_envelope();
		}
		try {
			$params = array(
				'field_key' => (string) ( $input['field_key'] ?? '' ),
				'label'     => (string) ( $input['label'] ?? '' ),
				'type'      => (string) ( $input['type'] ?? '' ),
				'options'   => isset( $input['options'] ) ? (array) $input['options'] : array(),
				'required'  => (bool) ( $input['required'] ?? false ),
			);
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'custom-field', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
