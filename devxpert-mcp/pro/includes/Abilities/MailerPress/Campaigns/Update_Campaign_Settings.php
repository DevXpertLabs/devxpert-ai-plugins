<?php
/**
 * Ability: mailerpress/update-campaign-settings
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/campaign//{id}//settings`.
 *
 * Update just the campaign's `emailConfig` blob (sender name/email, subject, email_type, tracking flags). MailerPress deep-merges the payload into the stored config.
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

final class Update_Campaign_Settings extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'update-campaign-settings',
			'slug_label'     => __( 'Update MailerPress campaign settings', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/update-campaign-settings',
			'args'           => array(
				'label'               => __( 'Update MailerPress campaign settings', 'devxpert-pro' ),
				'description'         => __( 'Update just the campaign\'s `emailConfig` blob (sender name/email, subject, email_type, tracking flags). MailerPress deep-merges the payload into the stored config.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'emailConfig' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Campaign id.' ),
						'emailConfig' => array( 'type' => 'object', 'description' => 'Config sub-object. Deep-merged with existing settings. Common keys: `campaignSubject`, `email_type`, `senderName`, `senderEmail`, `openTracking`, `clickTracking`.' ),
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
			if ( $id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive campaign id is required.', 'devxpert-pro' ), 'error_code' => 'invalid_campaign_id' ); }
			$params = array( 'emailConfig' => (array) ( $input['emailConfig'] ?? array() ) );
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'PUT', 'campaign/' . $id . '/settings', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
