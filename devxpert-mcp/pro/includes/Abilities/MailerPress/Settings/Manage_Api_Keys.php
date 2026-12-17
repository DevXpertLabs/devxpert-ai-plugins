<?php
/**
 * Ability: mailerpress/manage-api-keys
 *
 * Omnibus API-key management. One ability, one `action` param — each
 * action dispatches to a different MailerPress endpoint. Consolidates
 * the 6 API-key endpoints (list / create / update / revoke / reactivate
 * / hard-delete) into a single agent-facing surface. Kept separate from
 * `manage-settings` because API keys are an authentication surface, not
 * a plugin-setting mutation (parallel to how Feature 015 kept embed-keys
 * as their own domain).
 *
 * Actions:
 *   - `list`       → GET    /api-keys
 *   - `create`     → POST   /api-keys                  (name, allowed_domain, notes, ...)
 *   - `update`     → PUT    /api-keys/{id}             (id, name, notes, ...)
 *   - `revoke`     → DELETE /api-keys/{id}             (id) — soft (marks inactive)
 *   - `reactivate` → POST   /api-keys/{id}/reactivate  (id)
 *   - `delete`     → DELETE /api-keys/{id}/delete      (id, confirm_id) — HARD delete + guardrail
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Settings
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Settings;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Api_Keys extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-api-keys',
			'slug_label'     => __( 'MailerPress Manage API Keys (omnibus)', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/manage-api-keys',
			'args'           => array(
				'label'               => __( 'Manage MailerPress API keys (omnibus)', 'devxpert-pro' ),
				'description'         => __( 'MailerPress API-key lifecycle via a single omnibus surface. `action` picks the operation: `list`, `create` (metadata only — the raw key is returned once), `update` (metadata), `revoke` (soft: marks inactive), `reactivate`, `delete` (hard: requires `confirm_id` guardrail matching `id`). Distinct from Pro embed-keys — these are integration API keys for MailerPress\'s own admin API.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'         => array(
							'type'        => 'string',
							'enum'        => array( 'list', 'create', 'update', 'revoke', 'reactivate', 'delete' ),
							'description' => 'Operation to perform.',
						),
						'id'             => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Key id. Required for update / revoke / reactivate / delete.',
						),
						'name'           => array(
							'type'        => 'string',
							'maxLength'   => 200,
							'description' => 'Human name for the key. Used by create + update.',
						),
						'allowed_domain' => array(
							'type'        => 'string',
							'maxLength'   => 200,
							'description' => 'Optional origin domain lock. Used by create + update.',
						),
						'notes'          => array(
							'type'        => 'string',
							'maxLength'   => 2000,
							'description' => 'Optional freeform notes.',
						),
						'confirm_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'REQUIRED for action=delete. MUST equal `id`. Guardrail against accidental hard delete.',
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
						'sub_group' => 'settings',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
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
			$action = (string) ( $input['action'] ?? '' );

			// Actions that require an id up-front.
			$id = (int) ( $input['id'] ?? 0 );
			if ( in_array( $action, array( 'update', 'revoke', 'reactivate', 'delete' ), true ) && $id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => sprintf( /* translators: %s: action name */ __( 'A positive `id` is required for action=%s.', 'devxpert-pro' ), $action ),
					'error_code' => 'invalid_api_key_id',
				);
			}

			switch ( $action ) {
				case 'list':
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'GET', 'api-keys', array() )
					);

				case 'create':
					$params = $this->build_metadata_params( $input );
					if ( empty( $params['name'] ) ) {
						return array( 'success' => false, 'message' => __( '`name` (non-empty) is required for action=create.', 'devxpert-pro' ), 'error_code' => 'invalid_api_key_input' );
					}
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'POST', 'api-keys', $params )
					);

				case 'update':
					$params = $this->build_metadata_params( $input );
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'PUT', 'api-keys/' . $id, $params )
					);

				case 'revoke':
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'DELETE', 'api-keys/' . $id, array() )
					);

				case 'reactivate':
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'POST', 'api-keys/' . $id . '/reactivate', array() )
					);

				case 'delete':
					$confirm_id = (int) ( $input['confirm_id'] ?? 0 );
					if ( $confirm_id !== $id ) {
						return array(
							'success'    => false,
							'message'    => sprintf(
								/* translators: 1: confirm_id, 2: id */
								__( 'Guardrail mismatch: confirm_id (%1$d) must equal id (%2$d). Hard delete aborted.', 'devxpert-pro' ),
								$confirm_id,
								$id
							),
							'error_code' => 'delete_guardrail_mismatch',
						);
					}
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'DELETE', 'api-keys/' . $id . '/delete', array() )
					);

				default:
					return array(
						'success'    => false,
						'message'    => __( 'Unknown `action`. Valid: list, create, update, revoke, reactivate, delete.', 'devxpert-pro' ),
						'error_code' => 'invalid_api_key_action',
					);
			}
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}

	/**
	 * Copy just the metadata fields (name / allowed_domain / notes) from
	 * the ability input into an outbound param array. Shared between
	 * action=create and action=update.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, string>
	 */
	private function build_metadata_params( array $input ): array {
		$params = array();
		if ( isset( $input['name'] ) ) {
			$params['name'] = (string) $input['name'];
		}
		if ( isset( $input['allowed_domain'] ) ) {
			$params['allowed_domain'] = (string) $input['allowed_domain'];
		}
		if ( isset( $input['notes'] ) ) {
			$params['notes'] = (string) $input['notes'];
		}
		return $params;
	}
}
