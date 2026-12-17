<?php
/**
 * Ability: mailerpress/delete-contact
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/contacts/{id}` (MailerPress
 * `Contacts::delete`). **Destructive & irreversible** — deletes the contact
 * record + engagement history from the MailerPress tables.
 *
 * Guardrail: caller MUST supply the exact contact email as `confirm_email`;
 * the ability first looks up the contact and refuses if the emails don't
 * match. This prevents an AI agent from deleting a contact just from a
 * remembered id.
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

final class Delete_Contact extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-contact',
			'slug_label'     => __( 'MailerPress Delete Contact', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/delete-contact',
			'args' => array(
				'label'               => __( 'Delete a MailerPress contact (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Delete a single MailerPress contact record + associated engagement history. IRREVERSIBLE. Requires confirm_email to exactly match the contact\'s stored email as a guardrail against id-only deletion.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_email' ),
					'properties' => array(
						'id'            => array( 'type' => 'integer', 'minimum' => 1 ),
						'confirm_email' => array(
							'type'        => 'string',
							'format'      => 'email',
							'description' => 'The contact\'s CURRENT email address. Must match exactly (case-insensitive). Guardrail — if the caller only knows the id but not the email, they should call get-contact-by-email first to confirm identity.',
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
						'sub_group' => 'contacts-bulk-destructive',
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
		$id            = (int) ( $input['id'] ?? 0 );
		$confirm_email = strtolower( trim( (string) ( $input['confirm_email'] ?? '' ) ) );
		if ( $id <= 0 || '' === $confirm_email ) {
			return array(
				'success'    => false,
				'message'    => __( 'id (positive int) and confirm_email are both required.', 'devxpert-pro' ),
				'error_code' => 'invalid_delete_input',
			);
		}

		// Guardrail — verify the confirm_email matches the record.
		$lookup = MailerPress_Guard::dispatch_rest(
			'GET',
			'contacts/all',
			array(
				'search'   => $confirm_email,
				'perPages' => 5,
				'paged'    => 1,
			)
		);
		$check = MailerPress_Guard::to_envelope( $lookup );
		if ( empty( $check['success'] ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'Guardrail lookup failed — could not verify contact identity before delete.', 'devxpert-pro' ),
				'error_code' => 'delete_guardrail_lookup_failed',
			);
		}
		$rows       = $check['data'];
		// MailerPress's `contacts/all` returns its rows under `posts`, NOT
		// `contacts` (Api/Contacts.php:819, and :715/:737 for the empty cases).
		// Reading the wrong key made the ternary fall through to `$rows`
		// itself, so the loop below iterated the ENVELOPE — the posts array,
		// then the `pages` int, then the `count` int — none of which has an
		// `email`. $matched_id therefore stayed 0 and the guardrail rejected
		// EVERY id/email pair, including correct ones. `posts` is checked
		// first; `contacts` is kept as a fallback in case the shape changes.
		$items = array();
		if ( is_array( $rows ) && isset( $rows['posts'] ) && is_array( $rows['posts'] ) ) {
			$items = $rows['posts'];
		} elseif ( is_array( $rows ) && isset( $rows['contacts'] ) && is_array( $rows['contacts'] ) ) {
			$items = $rows['contacts'];
		} elseif ( is_array( $rows ) ) {
			$items = $rows;
		}
		$matched_id = 0;
		foreach ( (array) $items as $row ) {
			$row_email = is_array( $row ) ? (string) ( $row['email'] ?? '' ) : (string) ( is_object( $row ) ? ( $row->email ?? '' ) : '' );
			$row_id    = is_array( $row ) ? (int) ( $row['id'] ?? 0 ) : (int) ( is_object( $row ) ? ( $row->id ?? 0 ) : 0 );
			if ( 0 === strcasecmp( $row_email, $confirm_email ) ) {
				$matched_id = $row_id;
				break;
			}
		}
		if ( $matched_id !== $id ) {
			return array(
				'success'    => false,
				'message'    => sprintf(
					/* translators: 1: confirm_email 2: supplied id */
					__( 'Guardrail mismatch: confirm_email "%1$s" does not resolve to contact id %2$d on this site. Delete aborted.', 'devxpert-pro' ),
					$confirm_email,
					$id
				),
				'error_code' => 'delete_guardrail_mismatch',
			);
		}

		return MailerPress_Guard::to_envelope(
			// The route is `/contact` (singular), not `contacts/{id}` —
			// Api/Contacts.php:1739-1744, reading an `ids` array from the body.
			// There is no `contacts/{id}` path at all, so the previous form
			// returned rest_no_route and deleted nothing. MailerPress's own
			// naming is inconsistent across resources (e.g. `template/{id}` for
			// GET/PUT but `templates/{id}` for DELETE), which is how this drifted.
			MailerPress_Guard::dispatch_rest( 'DELETE', 'contact', array( 'ids' => array( $id ) ) )
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
