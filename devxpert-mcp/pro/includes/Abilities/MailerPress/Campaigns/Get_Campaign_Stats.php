<?php
/**
 * Ability: mailerpress/get-campaign-stats
 *
 * Delegates to `\MailerPress\Api\Campaigns::campaignStatus()`. Returns
 * open/click/unsubscribe counts + delivery status for a set of campaign
 * ids in one call.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Campaign_Stats extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-campaign-stats',
			'slug_label'     => __( 'MailerPress Get Campaign Stats', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-campaign-stats',
			'args' => array(
				'label'               => __( 'Get MailerPress campaign statistics', 'devxpert-pro' ),
				'description'         => __( 'Bulk-fetch engagement statistics (opens, clicks, unsubscribes, delivery status) for one or more MailerPress campaigns in a single call. Read-only.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'ids' ),
					'properties' => array(
						'ids' => array(
							'type'        => 'array',
							'items'       => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'minItems'    => 1,
							'maxItems'    => 100,
							'description' => 'Campaign ids to fetch statistics for.',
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
		$ids = array_values( array_filter( array_map( 'intval', (array) ( $input['ids'] ?? array() ) ), static fn( $i ) => $i > 0 ) );
		if ( empty( $ids ) ) {
			return array(
				'success'    => false,
				'message'    => __( 'At least one positive campaign id is required.', 'devxpert-pro' ),
				'error_code' => 'invalid_campaign_ids',
			);
		}
		return MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest(
				'GET',
				'campaign-status',
				array( 'ids' => implode( ',', $ids ) )
			)
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
