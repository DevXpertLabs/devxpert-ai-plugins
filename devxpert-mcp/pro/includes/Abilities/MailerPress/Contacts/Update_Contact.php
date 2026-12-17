<?php
/**
 * Ability: mailerpress/update-contact
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/contact/{id}` (MailerPress
 * `Contacts::editSingle`). Updates a single contact's email / name /
 * status / list-membership / tag-attachment / custom-field values.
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

final class Update_Contact extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'update-contact',
			'slug_label'     => __( 'MailerPress Update Contact', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/update-contact',
			'args'           => array(
				'label'               => __( 'Update a MailerPress contact', 'devxpert-pro' ),
				'description'         => __( 'Modify a single MailerPress contact by id — email, first/last name, status, list add/remove, tag add/remove, custom-field values. Only supplied fields are changed; omitted fields are preserved.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'            => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'email'         => array(
							'type'   => 'string',
							'format' => 'email',
						),
						'first_name'    => array( 'type' => 'string' ),
						'last_name'     => array( 'type' => 'string' ),
						'status'        => array(
							'type'        => 'string',
							'enum'        => array( 'subscribed', 'unsubscribed', 'pending', 'bounced' ),
							'description' => 'New subscription status.',
						),
						'add_tags'      => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'remove_tags'   => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'add_lists'     => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'remove_lists'  => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'custom_fields' => array( 'type' => 'object' ),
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
					'devxpert'    => array(
						'sub_group' => 'contacts',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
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
		if ( ! MailerPress_Guard::is_available() ) {
			return MailerPress_Guard::unavailable_envelope();
		}
		try {
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive contact id is required.', 'devxpert-pro' ),
					'error_code' => 'invalid_contact_id',
				);
			}
			// Tags and lists must be `{id: N}` objects: `Contacts::editSingle`
			// reads `$tag['id']` with no normalization, so a bare int throws.
			$params = array(
				'tags'        => MailerPress_Guard::relation_ids( $input['add_tags'] ?? array() ),
				'removeTags'  => MailerPress_Guard::relation_ids( $input['remove_tags'] ?? array() ),
				'lists'       => MailerPress_Guard::relation_ids( $input['add_lists'] ?? array() ),
				'removeLists' => MailerPress_Guard::relation_ids( $input['remove_lists'] ?? array() ),
			);

			// Forward a field ONLY when the caller supplied it. `editSingle` guards
			// the names with `isset()`, and `isset('')` is true — so sending an
			// empty string writes an empty string, and an update that only meant to
			// add a tag silently wiped the contact's stored name. Confirmed on a
			// live contact (issue #120).
			//
			// `array_key_exists` rather than `! empty` for the names, so clearing a
			// name on purpose stays possible.
			if ( array_key_exists( 'first_name', $input ) ) {
				$params['first_name'] = (string) $input['first_name'];
			}
			if ( array_key_exists( 'last_name', $input ) ) {
				$params['last_name'] = (string) $input['last_name'];
			}

			// Email and status are different: MailerPress treats an empty value as
			// "no change", and an empty email would fail validation anyway, so
			// there is no legitimate "clear it" case to preserve here.
			if ( ! empty( $input['email'] ) ) {
				$params['email'] = (string) $input['email'];
			}
			if ( ! empty( $input['status'] ) ) {
				$params['newStatus'] = (string) $input['status'];
			}
			if ( ! empty( $input['custom_fields'] ) ) {
				$params['custom_fields'] = (array) $input['custom_fields'];
			}
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'PUT', 'contact/' . $id, $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
