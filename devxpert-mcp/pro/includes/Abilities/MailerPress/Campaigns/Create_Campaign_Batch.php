<?php
/**
 * Ability: mailerpress/create-campaign-batch
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaign/create_batch_V2`.
 *
 * Initialize the send batch (queue) for a compiled campaign. Splits recipients into chunks and hands off to Action Scheduler. Requires the compiled HTML + sender config + audience targeting. `sendType='immediate'` sends right away; `sendType='future'` schedules for `scheduledAt`.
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

final class Create_Campaign_Batch extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'create-campaign-batch',
			'slug_label'     => __( 'Create a MailerPress campaign send batch', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/create-campaign-batch',
			'args'           => array(
				'label'               => __( 'Create a MailerPress campaign send batch', 'devxpert-mcp' ),
				'description'         => __( 'Initialize the send batch (queue) for a compiled campaign. Splits recipients into chunks and hands off to Action Scheduler. Requires the compiled HTML + sender config + audience targeting. `sendType=\'immediate\'` sends right away; `sendType=\'future\'` schedules for `scheduledAt`.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'sendType', 'postEdit', 'html', 'config' ),
					'properties' => array(
						'sendType' => array( 'type' => 'string', 'enum' => array( 'immediate', 'future' ), 'description' => 'Whether to fire immediately or schedule.' ),
						'postEdit' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Campaign id being sent.' ),
						'html' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 1048576, 'description' => 'Compiled email HTML.' ),
						'config' => array( 'type' => 'object', 'description' => 'Sender/subject config (senderName, senderEmail, campaignSubject, etc.).' ),
						'scheduledAt' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 100, 'description' => 'Only when `sendType=\'future\'`. ISO 8601 or `Y-m-d H:i:s`.' ),
						'recipientTargeting' => array( 'type' => 'string', 'enum' => array( 'classic', 'segment' ), 'description' => 'Audience source. Default `classic`.' ),
						'lists' => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'description' => 'List ids (for classic targeting).' ),
						'tags' => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'description' => 'Tag ids (for classic targeting).' ),
						'segment' => array( 'type' => 'object', 'description' => 'Segment config (for segment targeting). Match shape from list-segment-condition-metadata.' ),
						'openTracking' => array( 'type' => 'string', 'enum' => array( 'yes', 'no' ), 'description' => 'Default yes.' ),
						'clickTracking' => array( 'type' => 'string', 'enum' => array( 'yes', 'no' ), 'description' => 'Default yes.' ),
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
				'sendType' => (string) ( $input['sendType'] ?? '' ),
				'postEdit' => (int) ( $input['postEdit'] ?? 0 ),
				'html'     => (string) ( $input['html'] ?? '' ),
				'config'   => (array) ( $input['config'] ?? array() ),
			);
			foreach ( array( 'scheduledAt', 'recipientTargeting', 'openTracking', 'clickTracking' ) as $key ) {
				if ( isset( $input[ $key ] ) ) { $params[ $key ] = (string) $input[ $key ]; }
			}
			foreach ( array( 'lists', 'tags', 'segment' ) as $key ) {
				if ( isset( $input[ $key ] ) && ( is_array( $input[ $key ] ) || is_object( $input[ $key ] ) ) ) { $params[ $key ] = (array) $input[ $key ]; }
			}
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'campaign/create_batch_V2', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
