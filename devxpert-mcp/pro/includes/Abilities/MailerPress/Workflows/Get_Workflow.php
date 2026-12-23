<?php
/**
 * Ability: mailerpress/get-workflow
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/workflows//{id}`
 * (MailerPress `Workflows::*`).
 *
 * Fetch one workflow by id including its automation metadata + full node tree. Node `type` is server-normalized to uppercase (TRIGGER / ACTION / CONDITION / etc.). Node position metadata (`_position`) is extracted from `settings` and surfaced at the top level.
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

final class Get_Workflow extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-workflow',
			'slug_label'     => __( 'Get a MailerPress workflow', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-workflow',
			'args'           => array(
				'label'               => __( 'Get a MailerPress workflow', 'devxpert-mcp' ),
				'description'         => __( 'Fetch one workflow by id including its automation metadata + full node tree. Node `type` is server-normalized to uppercase (TRIGGER / ACTION / CONDITION / etc.). Node position metadata (`_position`) is extracted from `settings` and surfaced at the top level.', 'devxpert-mcp' ),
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
			$params = array();
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows/' . $id, $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
