<?php
/**
 * Ability: mailerpress/get-campaign-status-summary
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/campaign-status`.
 *
 * Bulk read: for a comma-separated list of campaign ids, return the current status + batch state + statistics (opens, clicks, unsubscribes, revenue) for each. One round-trip replaces N `get-campaign-stats` calls. MailerPress returns a bare array — this ability wraps into `{campaigns: [...]}` (B15 pattern).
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

final class Get_Campaign_Status_Summary extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-campaign-status-summary',
			'slug_label'     => __( 'Get MailerPress multi-campaign status snapshot', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-campaign-status-summary',
			'args'           => array(
				'label'               => __( 'Get MailerPress multi-campaign status snapshot', 'devxpert-mcp' ),
				'description'         => __( 'Bulk read: for a comma-separated list of campaign ids, return the current status + batch state + statistics (opens, clicks, unsubscribes, revenue) for each. One round-trip replaces N `get-campaign-stats` calls. MailerPress returns a bare array — this ability wraps into `{campaigns: [...]}` (B15 pattern).', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'ids' ),
					'properties' => array(
						'ids' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 1000, 'description' => 'Comma-separated campaign ids (e.g. \'1,5,12\').' ),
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
			$params = array( 'ids' => (string) ( $input['ids'] ?? '' ) );
			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'campaign-status', $params ) );
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && is_array( $envelope['data'] ) && array_keys( $envelope['data'] ) === range( 0, count( $envelope['data'] ) - 1 ) ) {
				$envelope['data'] = array( 'campaigns' => $envelope['data'] );
			}
			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
