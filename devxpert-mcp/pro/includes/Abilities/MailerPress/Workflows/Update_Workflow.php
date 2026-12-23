<?php
/**
 * Ability: mailerpress/update-workflow
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/workflows/{id}` (MailerPress
 * `Workflows::updateWorkflow`).
 *
 * Full-replace update of a workflow's `automation` metadata + node graph. MailerPress
 * treats this as a wholesale swap of the workflow's step tree — nodes not present in the
 * request are deleted, new nodes are inserted, existing nodes (matched by `step_id`) are
 * updated in place. Fetch the current state via `mailerpress/get-workflow` first, mutate
 * the returned `automation` + `nodes` payload, then send it back here.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Workflows
 * @since      0.9.7
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Workflows;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;
use Devxpert_Pro\Includes\Abilities\Support\Workflow_Audience_Refs;

defined( 'ABSPATH' ) || exit;

final class Update_Workflow extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'update-workflow',
			'slug_label'     => __( 'Update a MailerPress workflow', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/update-workflow',
			'args'           => array(
				'label'               => __( 'Update a MailerPress workflow', 'devxpert-mcp' ),
				'description'         => __( 'Full-replace update of a workflow. The `nodes` array wholly replaces the workflow\'s current step tree — fetch first via `get-workflow`, mutate, send back. Same shape as `create-workflow`. Same Pro gate applies if new non-TRIGGER steps are added.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'automation', 'nodes' ),
					'properties' => array(
						'id'         => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Workflow id.' ),
						'automation' => array(
							'type'       => 'object',
							'required'   => array( 'name' ),
							'properties' => array(
								'name'                    => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ),
								'status'                  => array( 'type' => 'string', 'enum' => array( 'DRAFT', 'ENABLED', 'DISABLED' ) ),
								'run_once_per_subscriber' => array( 'type' => 'boolean' ),
							),
						),
						'nodes'      => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'required'   => array( 'step_id', 'type', 'key' ),
								'properties' => array(
									'step_id'             => array( 'type' => 'string' ),
									'type'                => array( 'type' => 'string', 'enum' => array( 'TRIGGER', 'ACTION', 'CONDITION', 'DELAY' ) ),
									'key'                 => array( 'type' => 'string' ),
									'settings'            => array( 'type' => 'object' ),
									'next_step_id'        => array( 'type' => array( 'string', 'null' ) ),
									'alternative_step_id' => array( 'type' => array( 'string', 'null' ) ),
									'position'            => array( 'type' => 'object' ),
								),
							),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'data'    => array( 'type' => 'object' ),
						'normalized' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Present when a tag or list was given by name: one note per reference resolved to its numeric id.',
						),
					),
				),
				'meta'                => array(
					'devxpert' => array(
						'sub_group' => 'workflows',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => false,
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
			if ( $id <= 0 ) {
				return array( 'success' => false, 'message' => __( 'A positive workflow id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_workflow_id' );
			}
			// Same tag / list id requirement as create-workflow: a name here is
			// stored without complaint and fails every job at run time.
			$refs = Workflow_Audience_Refs::normalize_nodes( (array) ( $input['nodes'] ?? array() ) );
			if ( ! empty( $refs['errors'] ) ) {
				return array(
					'success'    => false,
					'message'    => implode( ' ', $refs['errors'] ),
					'error_code' => 'workflow_audience_ref_invalid',
				);
			}

			$body = array(
				'automation' => (array) ( $input['automation'] ?? array() ),
				'nodes'      => $refs['nodes'],
			);

			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'PUT', 'workflows/' . $id, $body ) );
			if ( ! empty( $refs['notes'] ) && ! empty( $envelope['success'] ) ) {
				$envelope['normalized'] = $refs['notes'];
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
