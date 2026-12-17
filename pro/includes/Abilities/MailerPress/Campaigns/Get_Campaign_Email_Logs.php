<?php
/**
 * Ability: mailerpress/get-campaign-email-logs
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/campaigns//{id}//email-logs`.
 *
 * Paginated per-email log for a campaign, sourced from EmailLogger. Rows include to_email, subject, service (SMTP driver), status, error_message, timestamps. Use `status` to filter to 'success' / 'error' / 'pending'.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Campaign_Email_Logs extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-campaign-email-logs',
			'slug_label'     => __( 'Get MailerPress campaign per-email delivery logs', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-campaign-email-logs',
			'args'           => array(
				'label'               => __( 'Get MailerPress campaign per-email delivery logs', 'devxpert-pro' ),
				'description'         => __( 'Paginated per-email log for a campaign, sourced from EmailLogger. Rows include to_email, subject, service (SMTP driver), status, error_message, timestamps. Use `status` to filter to \'success\' / \'error\' / \'pending\'.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Campaign id.' ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Rows per page. Default 50.' ),
						'page' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number (1-indexed).' ),
						'status' => array( 'type' => 'string', 'enum' => array( 'success', 'error', 'pending' ), 'description' => 'Optional per-email status filter.' ),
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
						'sub_group' => 'campaigns',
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
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive campaign id is required.', 'devxpert-pro' ), 'error_code' => 'invalid_campaign_id' ); }
			$params = array(
				'per_page' => (int) ( $input['per_page'] ?? 50 ),
				'page'     => (int) ( $input['page'] ?? 1 ),
			);
			if ( isset( $input['status'] ) ) { $params['status'] = (string) $input['status']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'campaigns/' . $id . '/email-logs', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
