<?php
/**
 * Ability: mailerpress/get-contact-by-email
 *
 * Locates a single contact by email via `Contacts::all()` with a search
 * filter. MailerPress does not expose a `getContact($id)` REST endpoint, so
 * email-based lookup is the primary single-contact retrieval path.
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

final class Get_Contact_By_Email extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-contact-by-email',
			'slug_label'     => __( 'MailerPress Get Contact By Email', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-contact-by-email',
			'args' => array(
				'label'               => __( 'Get MailerPress contact by email', 'devxpert-pro' ),
				'description'         => __( 'Locate a single MailerPress contact by exact email match. Returns the contact record with lists, tags, custom fields, and current status. Read-only.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'email' ),
					'properties' => array(
						'email' => array(
							'type'        => 'string',
							'format'      => 'email',
							'description' => 'Contact email address (exact match).',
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
						'readonly'    => true,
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
		$email = trim( (string) ( $input['email'] ?? '' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'A valid email address is required.', 'devxpert-pro' ),
				'error_code' => 'invalid_email',
			);
		}
		$response = MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest(
				'GET',
				'contacts/all',
				array(
					'search'   => $email,
					'perPages' => 5, // Small window — MailerPress returns first match on exact email.
					'paged'    => 1,
				)
			)
		);
		if ( empty( $response['success'] ) || empty( $response['data'] ) ) {
			return $response;
		}
		// MailerPress `all()` wraps results in `{posts: [...], pages, count}`.
		// Older / alternate shapes surface rows under `contacts` or as a bare
		// array — try each in that order so the ability stays resilient.
		$rows = $response['data'];
		if ( is_array( $rows ) && isset( $rows['posts'] ) && is_array( $rows['posts'] ) ) {
			$items = $rows['posts'];
		} elseif ( is_array( $rows ) && isset( $rows['contacts'] ) && is_array( $rows['contacts'] ) ) {
			$items = $rows['contacts'];
		} else {
			$items = is_array( $rows ) ? $rows : array();
		}
		foreach ( (array) $items as $row ) {
			$row_email = is_array( $row ) ? (string) ( $row['email'] ?? '' ) : (string) ( is_object( $row ) ? ( $row->email ?? '' ) : '' );
			if ( 0 === strcasecmp( $row_email, $email ) ) {
				return array(
					'success' => true,
					'data'    => $row,
				);
			}
		}
		return array(
			'success'    => false,
			'message'    => sprintf( /* translators: %s: email address */ __( 'No MailerPress contact found with email "%s".', 'devxpert-pro' ), $email ),
			'error_code' => 'contact_not_found',
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
