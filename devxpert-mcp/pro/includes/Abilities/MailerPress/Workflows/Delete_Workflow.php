<?php
/**
 * Ability: mailerpress/delete-workflow
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/workflows/{id}` (MailerPress
 * `Workflows::deleteWorkflow`). Also cascades A/B test deletion server-side.
 *
 * Destructive-tier: requires `confirm_name` matching the workflow's current `name` to
 * prevent id-only deletes by agents that don't know what they're targeting. Fetches the
 * workflow via `get-workflow` server-side to validate confirm_name before dispatching
 * the destructive call.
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

final class Delete_Workflow extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-workflow',
			'slug_label'     => __( 'Delete a MailerPress workflow', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/delete-workflow',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress workflow', 'devxpert-pro' ),
				'description'         => __( 'Destructively delete a workflow + its steps + associated A/B tests. Requires `confirm_name` matching the workflow\'s current name — a defense-in-depth guardrail against id-only deletes.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id'           => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Workflow id.' ),
						'confirm_name' => array( 'type' => 'string', 'minLength' => 1, 'description' => 'The workflow\'s current name. Must match server-side before deletion proceeds.' ),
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
						'readonly'    => false,
						'destructive' => true,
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
			$id           = (int) ( $input['id'] ?? 0 );
			$confirm_name = (string) ( $input['confirm_name'] ?? '' );
			if ( $id <= 0 ) {
				return array( 'success' => false, 'message' => __( 'A positive workflow id is required.', 'devxpert-pro' ), 'error_code' => 'invalid_workflow_id' );
			}
			if ( '' === $confirm_name ) {
				return array( 'success' => false, 'message' => __( 'confirm_name is required.', 'devxpert-pro' ), 'error_code' => 'delete_guardrail_missing_confirm' );
			}

			// Look up current name to enforce the guardrail.
			$lookup = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows/' . $id, array() ) );
			if ( empty( $lookup['success'] ) || empty( $lookup['data']['automation']['name'] ) ) {
				return array( 'success' => false, 'message' => __( 'Workflow not found — cannot verify confirm_name.', 'devxpert-pro' ), 'error_code' => 'delete_guardrail_lookup_failed' );
			}
			$actual_name = (string) $lookup['data']['automation']['name'];
			if ( $actual_name !== $confirm_name ) {
				return array( 'success' => false, 'message' => __( 'confirm_name does not match the workflow\'s current name.', 'devxpert-pro' ), 'error_code' => 'delete_guardrail_mismatch' );
			}

			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'DELETE', 'workflows/' . $id, array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
