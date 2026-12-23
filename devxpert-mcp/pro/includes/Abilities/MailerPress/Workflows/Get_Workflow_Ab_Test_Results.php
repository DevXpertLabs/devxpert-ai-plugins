<?php
/**
 * Ability: mailerpress/get-workflow-ab-test-results
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/workflows/ab-tests//{automationId}`
 * (MailerPress `Workflows::*`).
 *
 * A/B test results for one workflow — metrics (open_rate, click_rate, conversion_rate) per version, winner declared, winning_criteria. `automationId` is the workflow's automation_id (not the workflow row id). MailerPress returns a bare array; ability wraps as `{ab_tests: [...]}`.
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

final class Get_Workflow_Ab_Test_Results extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-workflow-ab-test-results',
			'slug_label'     => __( 'Get MailerPress workflow A/B test results', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-workflow-ab-test-results',
			'args'           => array(
				'label'               => __( 'Get MailerPress workflow A/B test results', 'devxpert-mcp' ),
				'description'         => __( 'A/B test results for one workflow — metrics (open_rate, click_rate, conversion_rate) per version, winner declared, winning_criteria. `automationId` is the workflow\'s automation_id (not the workflow row id). MailerPress returns a bare array; ability wraps as `{ab_tests: [...]}`.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'automationId' ),
					'properties' => array(
						'automationId' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Automation id (workflow\'s `automation_id` field, NOT the workflow row id).' ),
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
			$automationId = (int) ( $input['automationId'] ?? 0 );
			if ( $automationId <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive automationId is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_automation_id' ); }
			$params = array();
			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows/ab-tests/' . $automationId, $params ) );
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && is_array( $envelope['data'] ) && ( empty( $envelope['data'] ) || array_keys( $envelope['data'] ) === range( 0, count( $envelope['data'] ) - 1 ) ) ) {
				$envelope['data'] = array( 'ab_tests' => $envelope['data'] );
			}
			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
