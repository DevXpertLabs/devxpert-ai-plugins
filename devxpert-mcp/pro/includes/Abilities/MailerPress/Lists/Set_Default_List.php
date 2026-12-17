<?php
/**
 * Ability: mailerpress/set-default-list
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/list/{id}/set-default`
 * (MailerPress `Lists::setDefault`). Promotes the named list to be the
 * site's default — new opt-ins landing without an explicit list target
 * get added there. Body payload is empty; the id in the URL path is
 * the entire input.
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

final class Set_Default_List extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'set-default-list',
			'slug_label'     => __( 'MailerPress Set Default List', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/set-default-list',
			'args'           => array(
				'label'               => __( 'Set a MailerPress list as the site default', 'devxpert-pro' ),
				'description'         => __( 'Mark the given list as the site default — every subsequent opt-in that arrives without an explicit list target gets added here. Only one list can be the default at a time; the previous default is demoted automatically by MailerPress.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'List id to promote to default.',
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
						'sub_group' => 'lists',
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
			if ( $id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive list id is required.', 'devxpert-pro' ),
					'error_code' => 'invalid_list_id',
				);
			}
			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'PUT', 'list/' . $id . '/set-default', array() )
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
