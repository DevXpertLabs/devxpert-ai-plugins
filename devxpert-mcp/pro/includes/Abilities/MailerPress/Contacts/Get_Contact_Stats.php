<?php
/**
 * Ability: mailerpress/get-contact-stats
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/stats//{contact_id}`.
 *
 * Rolled-up engagement KPIs for a contact: total opens, total clicks, total unsubscribes, total attributed revenue (WooCommerce), last-activity timestamp. Optional `campaign_id` narrows to one campaign.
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

final class Get_Contact_Stats extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-contact-stats',
			'slug_label'     => __( 'Get MailerPress contact aggregate stats', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-contact-stats',
			'args'           => array(
				'label'               => __( 'Get MailerPress contact aggregate stats', 'devxpert-mcp' ),
				'description'         => __( 'Rolled-up engagement KPIs for a contact: total opens, total clicks, total unsubscribes, total attributed revenue (WooCommerce), last-activity timestamp. Optional `campaign_id` narrows to one campaign.', 'devxpert-mcp' ),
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
						'campaign_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Optional. Restrict stats to one campaign.' ),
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
			if ( isset( $input['campaign_id'] ) ) { $params['campaign_id'] = (int) $input['campaign_id']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'stats/' . $contact_id, $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
