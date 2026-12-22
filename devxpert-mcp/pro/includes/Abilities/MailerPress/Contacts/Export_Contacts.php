<?php
/**
 * Ability: mailerpress/export-contacts
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/contact/export`.
 *
 * Kick off an async export job. Returns `export_id` immediately; MailerPress generates the ZIP via Action Scheduler and (if `email` is set) delivers a completion notification email with the download link. Empty `contact_ids` exports every contact.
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

final class Export_Contacts extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'export-contacts',
			'slug_label'     => __( 'Export MailerPress contacts to a downloadable ZIP', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/export-contacts',
			'args'           => array(
				'label'               => __( 'Export MailerPress contacts to a downloadable ZIP', 'devxpert-mcp' ),
				'description'         => __( 'Kick off an async export job. Returns `export_id` immediately; MailerPress generates the ZIP via Action Scheduler and (if `email` is set) delivers a completion notification email with the download link. Empty `contact_ids` exports every contact.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(
						'contact_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'description' => 'Optional. Restrict export to these contact ids. Empty = all contacts.' ),
						'email' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 254, 'description' => 'Optional. Deliver a completion-notification email with the download link to this address.' ),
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
			$params = array();
			if ( isset( $input['contact_ids'] ) && is_array( $input['contact_ids'] ) ) { $params['contact_ids'] = array_values( array_map( 'intval', $input['contact_ids'] ) ); }
			if ( isset( $input['email'] ) ) { $params['email'] = (string) $input['email']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'contact/export', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
