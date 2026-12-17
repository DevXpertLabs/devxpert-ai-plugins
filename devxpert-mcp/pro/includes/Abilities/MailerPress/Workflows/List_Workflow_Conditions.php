<?php
/**
 * Ability: mailerpress/list-workflow-conditions
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/workflows/conditions`
 * (MailerPress `Workflows::*`).
 *
 * Available condition operators + fields for workflow rules. Already envelope-shaped `{operators: [...], fields: [...]}` — no wrapping needed.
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

final class List_Workflow_Conditions extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-workflow-conditions',
			'slug_label'     => __( 'List MailerPress workflow conditions', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-workflow-conditions',
			'args'           => array(
				'label'               => __( 'List MailerPress workflow conditions', 'devxpert-pro' ),
				'description'         => __( 'Available condition operators + fields for workflow rules. Already envelope-shaped `{operators: [...], fields: [...]}` — no wrapping needed.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(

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
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows/conditions', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
