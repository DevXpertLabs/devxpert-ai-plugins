<?php
/**
 * Ability: mailerpress/list-workflows
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/workflows`
 * (MailerPress `Workflows::*`).
 *
 * Paginated list of MailerPress workflows (automations). Filters by status + trigger_type. Each row includes stats + A/B test info. Non-standard MailerPress param name `perPages` is translated from our clean `per_page`. `status` values are unvalidated server-side; agents should filter to known workflow statuses (DRAFT, ENABLED, DISABLED).
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Workflows
 * @since      0.9.7
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Workflows;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Workflows extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-workflows',
			'slug_label'     => __( 'List MailerPress workflows', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-workflows',
			'args'           => array(
				'label'               => __( 'List MailerPress workflows', 'devxpert-pro' ),
				'description'         => __( 'Paginated list of MailerPress workflows (automations). Filters by status + trigger_type. Each row includes stats + A/B test info. Non-standard MailerPress param name `perPages` is translated from our clean `per_page`. `status` values are unvalidated server-side; agents should filter to known workflow statuses (DRAFT, ENABLED, DISABLED).', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(
						'search' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Free-text search on workflow name.' ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Rows per page. Default 20. Translated to MailerPress\'s `perPages` at dispatch.' ),
						'page' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number (1-indexed).' ),
						'status' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 50, 'description' => 'Filter by workflow status (DRAFT | ENABLED | DISABLED).' ),
						'trigger_type' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 100, 'description' => 'Legacy filter by trigger key. Uses a JOIN on the automations_steps table.' ),
						'orderby' => array( 'type' => 'string', 'enum' => array( 'name', 'id', 'created_at', 'updated_at' ), 'description' => 'Sort column. Default `updated_at`.' ),
						'order' => array( 'type' => 'string', 'enum' => array( 'ASC', 'DESC' ), 'description' => 'Sort direction. Default DESC.' ),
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
						'sub_group' => 'workflows',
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
			if ( isset( $input['search'] ) ) { $params['search'] = (string) $input['search']; }
			$params['perPages'] = (int) ( $input['per_page'] ?? 20 );
			$params['paged']    = (int) ( $input['page'] ?? 1 );
			foreach ( array( 'status', 'trigger_type', 'orderby', 'order' ) as $k ) { if ( isset( $input[ $k ] ) ) { $params[ $k ] = (string) $input[ $k ]; } }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
