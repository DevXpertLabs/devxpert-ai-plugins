<?php
/**
 * Ability: mailerpress/save-template-content
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/template//{id}//content`.
 *
 * Persist the block-editor JSON body and/or compiled HTML for a template. Analogous to save-campaign-content but for templates.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Templates
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Templates;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Save_Template_Content extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'save-template-content',
			'slug_label'     => __( 'Save MailerPress email template content', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/save-template-content',
			'args'           => array(
				'label'               => __( 'Save MailerPress email template content', 'devxpert-mcp' ),
				'description'         => __( 'Persist the block-editor JSON body and/or compiled HTML for a template. Analogous to save-campaign-content but for templates.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Template id.' ),
						'content' => array( 'type' => 'object', 'description' => 'Block-editor JSON tree.' ),
						'html' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 1048576, 'description' => 'Compiled HTML body.' ),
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
						'sub_group' => 'templates',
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
			if ( $id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive template id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_template_id' ); }
			$params = array();
			if ( isset( $input['content'] ) && ( is_array( $input['content'] ) || is_object( $input['content'] ) ) ) { $params['content'] = (array) $input['content']; }
			if ( isset( $input['html'] ) ) { $params['html'] = (string) $input['html']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'PUT', 'template/' . $id . '/content', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
