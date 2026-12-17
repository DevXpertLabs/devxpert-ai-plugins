<?php
/**
 * Ability: mailerpress/get-dashboard-campaigns
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/dashboard/campaigns`
 * (MailerPress `Dashboard::*`).
 *
 * Campaign-count time-series for the past `interval` days (default 30). Powers the campaigns-per-day chart on the MailerPress admin dashboard. Returns a per-day bucketed list.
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

final class Get_Dashboard_Campaigns extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-dashboard-campaigns',
			'slug_label'     => __( 'Get MailerPress dashboard campaign-count series', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-dashboard-campaigns',
			'args'           => array(
				'label'               => __( 'Get MailerPress dashboard campaign-count series', 'devxpert-pro' ),
				'description'         => __( 'Campaign-count time-series for the past `interval` days (default 30). Powers the campaigns-per-day chart on the MailerPress admin dashboard. Returns a per-day bucketed list.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'interval' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 365, 'description' => 'Days of history. Default 30.' ),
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
			$params = array( 'interval' => (int) ( $input['interval'] ?? 30 ) );
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'dashboard/campaigns', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
