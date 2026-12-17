<?php
/**
 * Ability: mailerpress/create-list
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/list` (MailerPress
 * `Lists::create`). Creates a new subscriber list.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Lists
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Lists;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Create_List extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'create-list',
			'slug_label'     => __( 'MailerPress Create List', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/create-list',
			'args' => array(
				'label'               => __( 'Create a MailerPress subscriber list', 'devxpert-pro' ),
				'description'         => __( 'Create a new MailerPress subscriber list (segment). Lists are used to group contacts for targeted campaign sends.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'title' ),
					'properties' => array(
						'title'       => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => 'List display name.',
						),
						'description' => array(
							'type'        => 'string',
							'maxLength'   => 2000,
							'description' => 'Optional internal description of the list purpose.',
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
		$title = trim( (string) ( $input['title'] ?? '' ) );
		if ( '' === $title ) {
			return array(
				'success'    => false,
				'message'    => __( 'A non-empty title is required.', 'devxpert-pro' ),
				'error_code' => 'invalid_list_title',
			);
		}
		return MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest(
				'POST',
				'list',
				array(
					'title'       => $title,
					'description' => (string) ( $input['description'] ?? '' ),
				)
			)
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
