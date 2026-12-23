<?php
/**
 * Ability: mailerpress/rename-campaign
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaign/rename` (MailerPress
 * `Campaigns::rename`). Renames a campaign's internal name (visible in the
 * admin only — does not change the email subject line).
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Rename_Campaign extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'rename-campaign',
			'slug_label'     => __( 'MailerPress Rename Campaign', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/rename-campaign',
			'args' => array(
				'label'               => __( 'Rename a MailerPress campaign', 'devxpert-mcp' ),
				'description'         => __( 'Rename a MailerPress campaign\'s internal name (visible to admins in the campaign list). Does NOT change the email subject line or the sent campaign\'s recipient-facing content.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'name' ),
					'properties' => array(
						'id'   => array( 'type' => 'integer', 'minimum' => 1 ),
						'name' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => 'New internal name for the campaign.',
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
						'sub_group' => 'campaigns',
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
		$id   = (int) ( $input['id'] ?? 0 );
		$name = trim( (string) ( $input['name'] ?? '' ) );
		if ( $id <= 0 || '' === $name ) {
			return array(
				'success'    => false,
				'message'    => __( 'id (positive int) and name (non-empty) are both required.', 'devxpert-mcp' ),
				'error_code' => 'invalid_rename_input',
			);
		}
		// MailerPress route is `PUT /campaign/{id}/rename` with body `title`
		// (the model column is `name` but the REST payload key is `title`).
		return MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest(
				'PUT',
				'campaign/' . $id . '/rename',
				array( 'title' => $name )
			)
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
