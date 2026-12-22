<?php
/**
 * Ability: mailerpress/list-workflow-actions
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/workflows/actions`
 * (MailerPress `Workflows::*`).
 *
 * Every registered workflow action handler — key(s), label, description, settings_schema. Agents call this before composing workflows to discover available actions and their required inputs. Bare array wrapped as `{actions: [...]}`.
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

final class List_Workflow_Actions extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-workflow-actions',
			'slug_label'     => __( 'List MailerPress workflow actions', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-workflow-actions',
			'args'           => array(
				'label'               => __( 'List MailerPress workflow actions', 'devxpert-mcp' ),
				'description'         => __( 'Every registered workflow action handler — key(s), label, description, settings_schema. Agents call this before composing workflows to discover available actions and their required inputs. Bare array wrapped as `{actions: [...]}`.', 'devxpert-mcp' ),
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
			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows/actions', $params ) );
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && is_array( $envelope['data'] ) && ( empty( $envelope['data'] ) || array_keys( $envelope['data'] ) === range( 0, count( $envelope['data'] ) - 1 ) ) ) {
				$envelope['data'] = array( 'actions' => $envelope['data'] );
			}
			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
