<?php
/**
 * Ability: mailerpress/update-workflow-status
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/workflows/status` (MailerPress
 * `Workflows::updateStatus`). Bulk endpoint — takes `ids` array (or the literal string
 * `"all"`) + one `status`.
 *
 * Use this to flip a workflow's activation state without touching its node graph. When
 * `status = ENABLED`, MailerPress fires `mailerpress_workflow_status_changed` so custom
 * triggers can re-register their hooks; going to DISABLED tears those hooks back down.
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

final class Update_Workflow_Status extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'update-workflow-status',
			'slug_label'     => __( 'Update MailerPress workflow status (bulk)', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/update-workflow-status',
			'args'           => array(
				'label'               => __( 'Update MailerPress workflow status (bulk)', 'devxpert-pro' ),
				'description'         => __( 'Bulk-flip workflow status. Provide `ids` (array of workflow ids) OR the literal string `all` to hit every workflow. `status` is DRAFT | ENABLED | DISABLED. When flipping to ENABLED, custom-trigger hooks re-register; DISABLED tears them down.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'status' ),
					'properties' => array(
						'ids'    => array(
							'description' => 'Array of workflow ids to update, OR the literal string `all`. Omit for `all` semantics.',
							'oneOf'       => array(
								array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ) ),
								array( 'type' => 'string', 'enum' => array( 'all' ) ),
							),
						),
						'status' => array( 'type' => 'string', 'enum' => array( 'DRAFT', 'ENABLED', 'DISABLED' ) ),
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
			$body = array( 'status' => (string) ( $input['status'] ?? '' ) );
			if ( array_key_exists( 'ids', $input ) ) {
				$body['ids'] = $input['ids'];
			}
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'PUT', 'workflows/status', $body ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
