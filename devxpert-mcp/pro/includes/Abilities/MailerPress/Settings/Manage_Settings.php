<?php
/**
 * Ability: mailerpress/manage-settings
 *
 * Omnibus settings management. One ability, one `action` param — each
 * action dispatches to a different MailerPress endpoint. Consolidates
 * 6 endpoints into a single agent-facing surface per user's F016 scoping
 * decision (see DEC-ABILITY-OMNIBUS-SETTINGS-CONSOLIDATION).
 *
 * Actions:
 *   - `get-active-provider`      → POST /get-active-provider
 *   - `connect-provider`         → POST /connect-provider  (key, activated, config)
 *   - `disconnect-provider`      → GET  /disconnect-provider  (no params — kills the active connection wholesale)
 *   - `set-primary-email-service` → POST /set-primary-email-service (key)
 *   - `export-settings`          → POST /export-settings (groups)
 *   - `import-settings`          → POST /import-settings (data, groups)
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

final class Manage_Settings extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-settings',
			'slug_label'     => __( 'MailerPress Manage Settings (omnibus)', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/manage-settings',
			'args'           => array(
				'label'               => __( 'Manage MailerPress settings (omnibus)', 'devxpert-pro' ),
				'description'         => __( 'Read / write MailerPress plugin settings via a single omnibus surface. `action` picks the operation: `get-active-provider` (info read), `connect-provider` (add or update a provider), `disconnect-provider` (drop the active provider), `set-primary-email-service` (choose active provider), `export-settings` (dump), `import-settings` (restore). Sub-params depend on the action — see per-action notes.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'    => array(
							'type'        => 'string',
							'enum'        => array( 'get-active-provider', 'connect-provider', 'disconnect-provider', 'set-primary-email-service', 'export-settings', 'import-settings' ),
							'description' => 'Operation to perform.',
						),
						'key'       => array(
							'type'        => 'string',
							'maxLength'   => 100,
							'description' => 'Provider service key (e.g., `php`, `sendgrid`, `smtp`). Required by: connect-provider, set-primary-email-service.',
						),
						'activated' => array(
							'type'        => 'boolean',
							'description' => 'Whether the provider being connected should be active. Used by connect-provider (default true).',
						),
						'config'    => array(
							'type'        => 'object',
							'description' => 'Provider-specific credential/config blob (API key, SMTP host, port, etc.). Used by connect-provider.',
						),
						'groups'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Setting-group names to include. Used by export-settings + import-settings. Empty = all groups.',
						),
						'data'      => array(
							'type'        => 'object',
							'description' => 'Import payload (obtained from a prior export-settings call). Used by import-settings.',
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
			$action = (string) ( $input['action'] ?? '' );
			switch ( $action ) {
				case 'get-active-provider':
					// MailerPress uses POST for this "get" operation (Options.php:42).
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'POST', 'get-active-provider', array() )
					);

				case 'connect-provider':
					$key = trim( (string) ( $input['key'] ?? '' ) );
					if ( '' === $key ) {
						return array( 'success' => false, 'message' => __( '`key` is required for action=connect-provider.', 'devxpert-pro' ), 'error_code' => 'invalid_settings_input' );
					}
					$params = array( 'key' => $key );
					if ( array_key_exists( 'activated', $input ) ) {
						$params['activated'] = (bool) $input['activated'];
					}
					if ( isset( $input['config'] ) && ( is_array( $input['config'] ) || is_object( $input['config'] ) ) ) {
						$params['config'] = (array) $input['config'];
					}
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'POST', 'connect-provider', $params )
					);

				case 'disconnect-provider':
					// MailerPress registered this as GET (Options.php:225 — unusual for a state-mutating op).
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'GET', 'disconnect-provider', array() )
					);

				case 'set-primary-email-service':
					$key = trim( (string) ( $input['key'] ?? '' ) );
					if ( '' === $key ) {
						return array( 'success' => false, 'message' => __( '`key` is required for action=set-primary-email-service.', 'devxpert-pro' ), 'error_code' => 'invalid_settings_input' );
					}
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'POST', 'set-primary-email-service', array( 'key' => $key ) )
					);

				case 'export-settings':
					$params = array();
					if ( isset( $input['groups'] ) && is_array( $input['groups'] ) ) {
						$params['groups'] = array_values( array_map( 'strval', $input['groups'] ) );
					}
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'POST', 'export-settings', $params )
					);

				case 'import-settings':
					$params = array();
					if ( isset( $input['data'] ) && ( is_array( $input['data'] ) || is_object( $input['data'] ) ) ) {
						$params['data'] = (array) $input['data'];
					}
					if ( isset( $input['groups'] ) && is_array( $input['groups'] ) ) {
						$params['groups'] = array_values( array_map( 'strval', $input['groups'] ) );
					}
					if ( empty( $params['data'] ) ) {
						return array( 'success' => false, 'message' => __( '`data` (non-empty) is required for action=import-settings.', 'devxpert-pro' ), 'error_code' => 'invalid_settings_input' );
					}
					return MailerPress_Guard::to_envelope(
						MailerPress_Guard::dispatch_rest( 'POST', 'import-settings', $params )
					);

				default:
					return array(
						'success'    => false,
						'message'    => __( 'Unknown `action`. Valid: get-active-provider, connect-provider, disconnect-provider, set-primary-email-service, export-settings, import-settings.', 'devxpert-pro' ),
						'error_code' => 'invalid_settings_action',
					);
			}
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
