<?php
/**
 * Ability: mailerpress/list-failed-workflow-jobs
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/workflows/failed-jobs`
 * (MailerPress `Workflows::*`).
 *
 * Global list of failed workflow jobs across every workflow, capped at 500 rows by MailerPress (no pagination). Use `interval` (days) to narrow the window. The MailerPress endpoint does not accept a per-workflow filter — callers that need one must post-filter the `failed_jobs[]` array on `automation_id` client-side.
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

final class List_Failed_Workflow_Jobs extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-failed-workflow-jobs',
			'slug_label'     => __( 'List failed MailerPress workflow jobs', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-failed-workflow-jobs',
			'args'           => array(
				'label'               => __( 'List failed MailerPress workflow jobs', 'devxpert-pro' ),
				'description'         => __( 'Global list of failed workflow jobs across every workflow, capped at 500 rows by MailerPress (no pagination). Use `interval` (days) to narrow the window. The endpoint does not accept a per-workflow filter — callers that need one must post-filter the `failed_jobs[]` array on `automation_id` client-side.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(
						'interval' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 365, 'description' => 'Days of history to include. Default 30. Pass `1` for the last 24 hours (equivalent to MailerPress\'s `today` shortcut).' ),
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
			$params = array( 'interval' => (int) ( $input['interval'] ?? 30 ) );
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows/failed-jobs', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
