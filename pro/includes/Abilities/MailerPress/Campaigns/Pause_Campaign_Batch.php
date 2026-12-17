<?php
/**
 * Ability: mailerpress/pause-campaign-batch
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaign/pause_batch`.
 *
 * Cancel pending Action Scheduler actions for a running send batch and set the campaign back to draft. Chunks not yet dispatched are deleted. Contacts already emailed in earlier chunks stay emailed.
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

final class Pause_Campaign_Batch extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'pause-campaign-batch',
			'slug_label'     => __( 'Pause an in-flight MailerPress campaign send batch', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/pause-campaign-batch',
			'args'           => array(
				'label'               => __( 'Pause an in-flight MailerPress campaign send batch', 'devxpert-pro' ),
				'description'         => __( 'Cancel pending Action Scheduler actions for a running send batch and set the campaign back to draft. Chunks not yet dispatched are deleted. Contacts already emailed in earlier chunks stay emailed.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'batchId', 'campaignId' ),
					'properties' => array(
						'batchId' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Batch id.' ),
						'campaignId' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Owning campaign id.' ),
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
						'idempotent'  => false,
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
				'batchId'    => (int) ( $input['batchId'] ?? 0 ),
				'campaignId' => (int) ( $input['campaignId'] ?? 0 ),
			);
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'campaign/pause_batch', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
