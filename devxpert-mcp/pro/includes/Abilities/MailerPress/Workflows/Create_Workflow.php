<?php
/**
 * Ability: mailerpress/create-workflow
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/workflows` (MailerPress
 * `Workflows::createWorkflow`).
 *
 * Creates a MailerPress workflow (automation) with its full node graph in one atomic call.
 * MailerPress accepts a JSON body of `{automation: {...}, nodes: [...]}`. The `automation`
 * object carries top-level metadata (name, status, run_once_per_subscriber); the `nodes`
 * array is the DAG of TRIGGER + ACTION + CONDITION + DELAY steps wired via
 * `next_step_id` / `alternative_step_id` references.
 *
 * IMPORTANT — Pro gate: MailerPress rejects non-template workflows with any non-TRIGGER
 * step unless MailerPress Pro is active (400 `pro_required`). Trigger-only workflows are
 * allowed on the free tier as a stub.
 *
 * Before calling this ability, agents should discover the composition surface via:
 *   - `mailerpress/list-workflow-triggers`  (available trigger keys + settings_schema)
 *   - `mailerpress/list-workflow-actions`   (available action keys + settings_schema)
 *   - `mailerpress/list-workflow-conditions` (operators + fields for CONDITION steps)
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

final class Create_Workflow extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'create-workflow',
			'slug_label'     => __( 'Create a MailerPress workflow', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/create-workflow',
			'args'           => array(
				'label'               => __( 'Create a MailerPress workflow', 'devxpert-mcp' ),
				'description'         => __( 'Create a MailerPress workflow (automation) atomically from an automation + nodes payload. Non-template workflows with any non-TRIGGER step require MailerPress Pro. Discover valid trigger/action/condition keys via `mailerpress/list-workflow-triggers`, `list-workflow-actions`, and `list-workflow-conditions` before composing nodes. Node wiring uses `step_id` string handles + `next_step_id` / `alternative_step_id` pointers; CONDITION nodes carry `settings.branches` for multi-way splits.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'automation', 'nodes' ),
					'properties' => array(
						'automation'   => array(
							'type'        => 'object',
							'description' => 'Workflow top-level metadata. Required: `name`. Optional: `status` (DRAFT|ENABLED|DISABLED, default DRAFT), `run_once_per_subscriber` (bool).',
							'properties'  => array(
								'name'                    => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ),
								'status'                  => array( 'type' => 'string', 'enum' => array( 'DRAFT', 'ENABLED', 'DISABLED' ) ),
								'run_once_per_subscriber' => array( 'type' => 'boolean' ),
							),
							'required'    => array( 'name' ),
						),
						'nodes'        => array(
							'type'        => 'array',
							'description' => 'Ordered array of workflow nodes. Each node needs `step_id` (agent-chosen string handle used for wiring), `type` (TRIGGER|ACTION|CONDITION|DELAY), `key` (trigger/action/condition key from the discovery abilities), `settings` (object matching the node key\'s `settings_schema`), and optional `next_step_id` / `alternative_step_id` pointers.',
							'items'       => array(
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
						'template_id'  => array(
							'type'        => 'string',
							'description' => 'Optional. When set, MailerPress marks the workflow as instantiated from a template — free tier can then include Pro-restricted step types if the template is a free-listed one.',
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
			// MailerPress's tag / list step handlers require a numeric id where
			// their settings schema advertises free text, and store a name
			// without complaint before failing every job at run time.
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
			if ( isset( $input['template_id'] ) ) {
				$body['template_id'] = (string) $input['template_id'];
			}

			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'workflows', $body ) );
			if ( ! empty( $refs['notes'] ) && ! empty( $envelope['success'] ) ) {
				$envelope['normalized'] = $refs['notes'];
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
