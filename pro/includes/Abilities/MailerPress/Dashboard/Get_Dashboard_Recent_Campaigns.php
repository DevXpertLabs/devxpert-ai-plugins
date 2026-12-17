<?php
/**
 * Ability: mailerpress/get-dashboard-recent-campaigns
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/dashboard/recent-campaigns`
 * (MailerPress `Dashboard::*`).
 *
 * Top-N most-recent campaigns with their headline stats. Default `limit` is 5 to match the MailerPress admin dashboard widget.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Dashboard
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Dashboard;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Dashboard_Recent_Campaigns extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-dashboard-recent-campaigns',
			'slug_label'     => __( 'Get MailerPress dashboard recent-campaigns list', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-dashboard-recent-campaigns',
			'args'           => array(
				'label'               => __( 'Get MailerPress dashboard recent-campaigns list', 'devxpert-pro' ),
				'description'         => __( 'Top-N most-recent campaigns with their headline stats. Default `limit` is 5 to match the MailerPress admin dashboard widget.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Row cap. Default 5.' ),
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
						'sub_group' => 'dashboard',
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
			$params = array( 'limit' => (int) ( $input['limit'] ?? 5 ) );
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'dashboard/recent-campaigns', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
