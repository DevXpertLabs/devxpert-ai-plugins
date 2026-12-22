<?php
/**
 * Ability: mailerpress/resume-campaign-batch
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaign/resume_batch`.
 *
 * Flip a paused batch back to `pending` so Action Scheduler picks it up on the next tick. Only affects the batch state — cancelled Action Scheduler actions are NOT recreated; MailerPress reissues them.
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

final class Resume_Campaign_Batch extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'resume-campaign-batch',
			'slug_label'     => __( 'Resume a paused MailerPress campaign send batch', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/resume-campaign-batch',
			'args'           => array(
				'label'               => __( 'Resume a paused MailerPress campaign send batch', 'devxpert-mcp' ),
				'description'         => __( 'Flip a paused batch back to `pending` so Action Scheduler picks it up on the next tick. Only affects the batch state — cancelled Action Scheduler actions are NOT recreated; MailerPress reissues them.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'batchId' ),
					'properties' => array(
						'batchId' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Batch id.' ),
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
			$params = array( 'batchId' => (int) ( $input['batchId'] ?? 0 ) );
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'campaign/resume_batch', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
