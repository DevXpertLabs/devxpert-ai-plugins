<?php
/**
 * Ability: mailerpress/get-workflow-logs
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/workflows//{id}//logs`
 * (MailerPress `Workflows::*`).
 *
 * Paginated per-job execution log for a workflow. `status` filter accepts only FAILED or COMPLETED — MailerPress internally normalizes EXITED to FAILED for display. Use for post-run diagnostics.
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

final class Get_Workflow_Logs extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-workflow-logs',
			'slug_label'     => __( 'Get MailerPress workflow execution logs', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-workflow-logs',
			'args'           => array(
				'label'               => __( 'Get MailerPress workflow execution logs', 'devxpert-mcp' ),
				'description'         => __( 'Paginated per-job execution log for a workflow. `status` filter accepts only FAILED or COMPLETED — MailerPress internally normalizes EXITED to FAILED for display. Use for post-run diagnostics.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Workflow id.' ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Rows per page. Default 20.' ),
						'page' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number (1-indexed).' ),
						'status' => array( 'type' => 'string', 'enum' => array( 'FAILED', 'COMPLETED' ), 'description' => 'Filter to failed or completed jobs. EXITED jobs are normalized to FAILED server-side.' ),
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
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive workflow id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_workflow_id' ); }
			$params = array( 'per_page' => (int) ( $input['per_page'] ?? 20 ), 'page' => (int) ( $input['page'] ?? 1 ) );
			if ( isset( $input['status'] ) ) { $params['status'] = (string) $input['status']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows/' . $id . '/logs', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
