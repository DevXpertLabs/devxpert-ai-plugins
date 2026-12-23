<?php
/**
 * Ability: mailerpress/delete-all-workflows
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/workflows/all` (MailerPress
 * `Workflows::deleteAll`).
 *
 * HIGHLY destructive: wipes every automation + its step tree + its A/B tests from the
 * MailerPress database in one call. Cannot be undone.
 *
 * Double guardrail:
 *   1. `confirm_count` must equal `list-workflows` current total_count.
 *   2. `confirm_phrase` must be the literal string `DELETE ALL WORKFLOWS` (case-sensitive).
 *
 * Both are enforced before the destructive dispatch fires.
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

final class Delete_All_Workflows extends Ability_Definition {

	private const CONFIRM_PHRASE = 'DELETE ALL WORKFLOWS';

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-all-workflows',
			'slug_label'     => __( 'Delete ALL MailerPress workflows', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/delete-all-workflows',
			'args'           => array(
				'label'               => __( 'Delete ALL MailerPress workflows', 'devxpert-mcp' ),
				'description'         => __( 'HIGHLY destructive: wipes every workflow + steps + A/B tests. Double guardrail required — `confirm_count` must equal the current total workflow count (fetch via `list-workflows` first) AND `confirm_phrase` must be the literal string `DELETE ALL WORKFLOWS` (case-sensitive).', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'confirm_count', 'confirm_phrase' ),
					'properties' => array(
						'confirm_count'  => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Must equal the current total number of workflows (fetch via `list-workflows`).' ),
						'confirm_phrase' => array( 'type' => 'string', 'enum' => array( self::CONFIRM_PHRASE ), 'description' => 'Must be the literal string `DELETE ALL WORKFLOWS` (case-sensitive).' ),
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
			$confirm_count  = (int) ( $input['confirm_count'] ?? -1 );
			$confirm_phrase = (string) ( $input['confirm_phrase'] ?? '' );
			if ( self::CONFIRM_PHRASE !== $confirm_phrase ) {
				return array( 'success' => false, 'message' => __( 'confirm_phrase must be the literal string DELETE ALL WORKFLOWS (case-sensitive).', 'devxpert-mcp' ), 'error_code' => 'delete_all_guardrail_phrase_mismatch' );
			}

			// Fetch current total via a 1-row page so we can validate confirm_count.
			$lookup = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'workflows', array( 'perPages' => 1, 'paged' => 1 ) ) );
			if ( empty( $lookup['success'] ) || ! isset( $lookup['data']['count'] ) ) {
				return array( 'success' => false, 'message' => __( 'Could not verify current workflow count — refusing to proceed.', 'devxpert-mcp' ), 'error_code' => 'delete_all_guardrail_count_lookup_failed' );
			}
			$actual_count = (int) $lookup['data']['count'];
			if ( $actual_count !== $confirm_count ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: expected count, 2: actual count. */
						__( 'confirm_count %1$d does not match current total workflow count %2$d.', 'devxpert-mcp' ),
						$confirm_count,
						$actual_count
					),
					'error_code' => 'delete_all_guardrail_count_mismatch',
				);
			}

			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'DELETE', 'workflows/all', array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
