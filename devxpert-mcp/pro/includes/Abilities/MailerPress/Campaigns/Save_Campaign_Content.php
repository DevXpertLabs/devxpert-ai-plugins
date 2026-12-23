<?php
/**
 * Ability: mailerpress/save-campaign-content
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/campaign/save-content//{id}`.
 *
 * Persist the campaign's email body — either the block-editor JSON tree (`content`), the compiled HTML (`html`), or both. Locks are validated by MailerPress side.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Save_Campaign_Content extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'save-campaign-content',
			'slug_label'     => __( 'Save MailerPress campaign email content', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/save-campaign-content',
			'args'           => array(
				'label'               => __( 'Save MailerPress campaign email content', 'devxpert-mcp' ),
				'description'         => __( 'Persist the campaign\'s email body — either the block-editor JSON tree (`content`), the compiled HTML (`html`), or both. Locks are validated by MailerPress side.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Campaign id.' ),
						'content' => array( 'type' => 'object', 'description' => 'Block-editor JSON tree. When present, stored as the campaign\'s authoring source.' ),
						'html' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 1048576, 'description' => 'Compiled email HTML. When present, triggers HTML-storage side-effect.' ),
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
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive campaign id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_campaign_id' ); }
			$params = array();
			if ( isset( $input['content'] ) && ( is_array( $input['content'] ) || is_object( $input['content'] ) ) ) { $params['content'] = (array) $input['content']; }
			if ( isset( $input['html'] ) ) { $params['html'] = (string) $input['html']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'PUT', 'campaign/save-content/' . $id, $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
