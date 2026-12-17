<?php
/**
 * Ability: mailerpress/delete-list
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/list` (MailerPress
 * `Lists::deleteList`). **Destructive** — permanently deletes a
 * subscriber list. Requires `confirm_name` matching the list's current
 * name on this site (looked up + compared at runtime) as the guardrail
 * against id-only mass deletion, mirroring Delete_Segment (F015) +
 * Delete_Contact (F014).
 *
 * MailerPress's endpoint takes an `ids` ARRAY (it's a bulk-delete route);
 * we expose a single-entity surface here (one `id`) and dispatch as
 * `{ids: [id]}` so operators see a clean "delete this list" ability
 * with a per-name guardrail. Bulk deletion is a separate ability class
 * if/when needed.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Lists
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Lists;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_List extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-list',
			'slug_label'     => __( 'MailerPress Delete List (destructive)', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/delete-list',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress subscriber list (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Permanently delete a MailerPress subscriber list and every contact-membership row that references it. Requires `confirm_name` matching the list\'s current name on this site as the guardrail against id-only mass deletion.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'List id.',
						),
						'confirm_name' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => "MUST equal the list's current `name` on this site. Aborts otherwise.",
						),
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
						'sub_group' => 'lists-destructive',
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
			$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );
			if ( $id <= 0 || '' === $confirm_name ) {
				return array(
					'success'    => false,
					'message'    => __( 'positive list id and confirm_name (non-empty) are both required.', 'devxpert-pro' ),
					'error_code' => 'invalid_delete_input',
				);
			}

			// MailerPress does not expose a `GET /list/{id}` route; scan the
			// list endpoint (perPages=200 as upper bound for realistic
			// deployments) and normalize stdClass rows per B12.
			$lookup      = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'list', array( 'perPages' => 200, 'paged' => 1 ) ) );
			$rows        = ( ! empty( $lookup['success'] ) && ( is_array( $lookup['data'] ?? null ) || is_object( $lookup['data'] ?? null ) ) ) ? (array) $lookup['data'] : array();
			$raw_items   = $rows['posts'] ?? ( is_array( $rows ) ? $rows : array() );
			$actual_name = '';
			foreach ( (array) $raw_items as $row ) {
				$row = is_object( $row ) ? (array) $row : ( is_array( $row ) ? $row : array() );
				// MailerPress rows expose either `list_id` or `id` depending on version — try both.
				$row_id = (int) ( $row['list_id'] ?? $row['id'] ?? 0 );
				if ( $row_id === $id ) {
					$actual_name = (string) ( $row['name'] ?? '' );
					break;
				}
			}
			if ( '' === $actual_name ) {
				return array(
					'success'    => false,
					'message'    => sprintf( /* translators: %d: list id */ __( 'Guardrail lookup failed — list id %d not found in the first 200 lists. Delete aborted.', 'devxpert-pro' ), $id ),
					'error_code' => 'delete_guardrail_lookup_failed',
				);
			}
			if ( 0 !== strcasecmp( $actual_name, $confirm_name ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted confirm_name, 2: list id, 3: actual list name */
						__( 'Guardrail mismatch: confirm_name %1$s does not match list %2$d\'s current name %3$s. Delete aborted.', 'devxpert-pro' ),
						$confirm_name,
						$id,
						$actual_name
					),
					'error_code' => 'delete_guardrail_mismatch',
				);
			}

			// MailerPress's DELETE /list endpoint is a bulk route (takes `ids` array).
			// Wrap our single id in a one-element array so the destructive-tier
			// guardrail semantics stay per-record.
			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'DELETE', 'list', array( 'ids' => array( $id ) ) )
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
