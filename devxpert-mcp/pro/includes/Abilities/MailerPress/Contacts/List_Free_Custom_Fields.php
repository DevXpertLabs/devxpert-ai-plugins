<?php
/**
 * Ability: mailerpress/list-free-custom-fields
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/custom-field/all`.
 *
 * List every contact custom-field definition registered on the site. Distinct from `mailerpress-pro/list-custom-fields` — this dispatches to the FREE plugin's endpoint (`GET /custom-field/all`) which is available on ALL MailerPress installs, not just Pro ones. Useful for agents that need to discover custom fields on sites without MailerPress Pro.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Contacts
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Contacts;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Free_Custom_Fields extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-free-custom-fields',
			'slug_label'     => __( 'List MailerPress custom-field definitions (free plugin)', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-free-custom-fields',
			'args'           => array(
				'label'               => __( 'List MailerPress custom-field definitions (free plugin)', 'devxpert-mcp' ),
				'description'         => __( 'List every contact custom-field definition registered on the site. Distinct from `mailerpress-pro/list-custom-fields` — this dispatches to the FREE plugin\'s endpoint (`GET /custom-field/all`) which is available on ALL MailerPress installs, not just Pro ones. Useful for agents that need to discover custom fields on sites without MailerPress Pro.', 'devxpert-mcp' ),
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
						'sub_group' => 'contacts',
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
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'custom-field/all', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
