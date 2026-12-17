<?php
/**
 * Ability: mailerpress/update-campaign-status
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/campaign/status`.
 *
 * Transition one or many campaigns to a new status (draft / scheduled / sending / sent / paused / cancelled / trash). `id` can be a single int, an array of ints, a comma-separated string, or the literal 'all' (in which case optional `filter_status` + `search` narrow the scope). Handles automation restoration / cleanup on draft/trash.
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

final class Update_Campaign_Status extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'update-campaign-status',
			'slug_label'     => __( 'Update MailerPress campaign status', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/update-campaign-status',
			'args'           => array(
				'label'               => __( 'Update MailerPress campaign status', 'devxpert-pro' ),
				'description'         => __( 'Transition one or many campaigns to a new status (draft / scheduled / sending / sent / paused / cancelled / trash). `id` can be a single int, an array of ints, a comma-separated string, or the literal \'all\' (in which case optional `filter_status` + `search` narrow the scope). Handles automation restoration / cleanup on draft/trash.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'status' ),
					'properties' => array(
						'id' => array( 'type' => 'object', 'description' => 'Campaign id target. Accepts: single int, array of ints, comma-separated string of ints, or the literal string \'all\'.' ),
						'status' => array( 'type' => 'string', 'enum' => array( 'draft', 'scheduled', 'sending', 'sent', 'paused', 'cancelled', 'trash' ), 'description' => 'New status.' ),
						'campaign_type' => array( 'type' => 'object', 'description' => 'Optional. Accepts string (single) or array (multi). Filters which campaign kinds get affected when `id=\'all\'`.' ),
						'filter_status' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 50, 'description' => 'Only when `id=\'all\'`. Restricts the update to campaigns currently at this status.' ),
						'search' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Only when `id=\'all\'`. Wildcard search on campaign name.' ),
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
			$params = array(
				'id'     => $input['id'] ?? null,
				'status' => (string) ( $input['status'] ?? '' ),
			);
			if ( isset( $input['campaign_type'] ) ) { $params['campaign_type'] = $input['campaign_type']; }
			if ( isset( $input['filter_status'] ) ) { $params['filter_status'] = (string) $input['filter_status']; }
			if ( isset( $input['search'] ) ) { $params['search'] = (string) $input['search']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'PUT', 'campaign/status', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
