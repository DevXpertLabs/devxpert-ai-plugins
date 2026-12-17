<?php
/**
 * Ability: mailerpress/list-sent-campaigns
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/campaigns/sent`.
 *
 * Historical archive of every completed send. Returns campaign_id, name, created_at, updated_at. No pagination on MailerPress side. Bare-array response is wrapped into `{campaigns: [...]}` per B15.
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

final class List_Sent_Campaigns extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-sent-campaigns',
			'slug_label'     => __( 'List MailerPress campaigns that have been sent', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-sent-campaigns',
			'args'           => array(
				'label'               => __( 'List MailerPress campaigns that have been sent', 'devxpert-pro' ),
				'description'         => __( 'Historical archive of every completed send. Returns campaign_id, name, created_at, updated_at. No pagination on MailerPress side. Bare-array response is wrapped into `{campaigns: [...]}` per B15.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(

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
			$params = array();
			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'campaigns/sent', $params ) );
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && is_array( $envelope['data'] ) && array_keys( $envelope['data'] ) === range( 0, count( $envelope['data'] ) - 1 ) ) {
				$envelope['data'] = array( 'campaigns' => $envelope['data'] );
			}
			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
