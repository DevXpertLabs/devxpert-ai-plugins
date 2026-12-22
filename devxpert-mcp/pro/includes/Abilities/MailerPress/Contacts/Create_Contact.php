<?php
/**
 * Ability: mailerpress/create-contact
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/contact` (MailerPress
 * `Contacts::add`). Creates a new contact with email + optional name +
 * optional list/tag/custom-field assignments. May trigger double-opt-in
 * confirmation email if configured in MailerPress settings.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Contacts
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Contacts;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Create_Contact extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'create-contact',
			'slug_label'     => __( 'MailerPress Create Contact', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/create-contact',
			'args' => array(
				'label'               => __( 'Create a MailerPress contact', 'devxpert-mcp' ),
				'description'         => __( 'Create a single MailerPress contact with email, optional first/last name, and optional list / tag / custom-field assignments. Behavior depends on MailerPress settings — double-opt-in installations will trigger a confirmation email; single-opt-in creates immediately.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'email' ),
					'properties' => array(
						'email'         => array( 'type' => 'string', 'format' => 'email' ),
						'first_name'    => array( 'type' => 'string' ),
						'last_name'     => array( 'type' => 'string' ),
						'lists'         => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer', 'minimum' => 1 ),
							'description' => 'MailerPress list ids to add the contact to. Omit to use the default list.',
						),
						'tags'          => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer', 'minimum' => 1 ),
							'description' => 'MailerPress tag ids to attach.',
						),
						'custom_fields' => array(
							'type'                 => 'object',
							'additionalProperties' => array( 'type' => array( 'string', 'number', 'boolean', 'null' ) ),
							'description'          => 'Custom field values keyed by MailerPress custom_field_definition id.',
						),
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
		$email = trim( (string) ( $input['email'] ?? '' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'A valid email address is required.', 'devxpert-mcp' ),
				'error_code' => 'invalid_email',
			);
		}
		$params = array(
			'contactEmail'     => $email,
			'contactFirstName' => (string) ( $input['first_name'] ?? '' ),
			'contactLastName'  => (string) ( $input['last_name'] ?? '' ),
			'lists'            => array_values( array_map( 'intval', (array) ( $input['lists'] ?? array() ) ) ),
			'tags'             => array_values( array_map( 'intval', (array) ( $input['tags'] ?? array() ) ) ),
			'custom_fields'    => (array) ( $input['custom_fields'] ?? array() ),
		);
		return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'contact', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
