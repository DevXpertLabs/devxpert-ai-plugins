<?php
/**
 * Ability: mailerpress/add-contact-note
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/contact/note` (MailerPress
 * `Contacts::addContactNote`). Adds an internal note attached to a
 * contact record. Notes are staff-only and never visible to the contact.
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

final class Add_Contact_Note extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'add-contact-note',
			'slug_label'     => __( 'MailerPress Add Contact Note', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/add-contact-note',
			'args' => array(
				'label'               => __( 'Add a MailerPress contact note', 'devxpert-mcp' ),
				'description'         => __( 'Attach an internal, staff-only note to a MailerPress contact record. Notes are never visible to the contact.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'contact_id', 'content' ),
					'properties' => array(
						'contact_id' => array( 'type' => 'integer', 'minimum' => 1 ),
						'content'    => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 5000,
							'description' => 'Note body. Plain text — will be sanitized via WordPress `sanitize_textarea_field` on the MailerPress side.',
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
		$contact_id = (int) ( $input['contact_id'] ?? 0 );
		$content    = trim( (string) ( $input['content'] ?? '' ) );
		if ( $contact_id <= 0 || '' === $content ) {
			return array(
				'success'    => false,
				'message'    => __( 'contact_id (positive int) and content (non-empty) are both required.', 'devxpert-mcp' ),
				'error_code' => 'invalid_note_input',
			);
		}
		return MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest(
				'POST',
				'contact/note',
				array(
					'contact_id' => $contact_id,
					'content'    => $content,
				)
			)
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
