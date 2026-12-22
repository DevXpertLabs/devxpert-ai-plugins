<?php
/**
 * Ability: mailerpress/get-contact-campaign-history
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/contact//{contact_id}//campaigns`.
 *
 * Every campaign that reached this contact (via list membership or tag targeting at the time of send). Complements get-contact-activity by pivoting on the campaign axis.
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

final class Get_Contact_Campaign_History extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-contact-campaign-history',
			'slug_label'     => __( 'Get MailerPress campaigns a contact received', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-contact-campaign-history',
			'args'           => array(
				'label'               => __( 'Get MailerPress campaigns a contact received', 'devxpert-mcp' ),
				'description'         => __( 'Every campaign that reached this contact (via list membership or tag targeting at the time of send). Complements get-contact-activity by pivoting on the campaign axis.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'contact_id' ),
					'properties' => array(
						'contact_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Contact id.' ),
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
			$contact_id = (int) ( $input['contact_id'] ?? 0 );
			if ( $contact_id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive contact id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_contact_id' ); }
			$params = array();
			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'contact/' . $contact_id . '/campaigns', $params ) );
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && is_array( $envelope['data'] ) && ( empty( $envelope['data'] ) || array_keys( $envelope['data'] ) === range( 0, count( $envelope['data'] ) - 1 ) ) ) {
				$envelope['data'] = array( 'campaigns' => $envelope['data'] );
			}
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && ! is_array( $envelope['data'] ) && ! is_object( $envelope['data'] ) ) {
				$envelope['data'] = array( 'campaigns' => $envelope['data'] );
			}
			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
