<?php
/**
 * Ability: mailerpress/rename-list
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/list/{id}/rename`
 * (MailerPress `Lists::rename`). Renames a subscriber list. MailerPress
 * embeds the id in the URL path and reads the new label from the body
 * key `title` (matching how POST /list creates one).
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

final class Rename_List extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'rename-list',
			'slug_label'     => __( 'MailerPress Rename List', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/rename-list',
			'args'           => array(
				'label'               => __( 'Rename a MailerPress subscriber list', 'devxpert-mcp' ),
				'description'         => __( 'Rename an existing MailerPress subscriber list. Accepts a `name` param for consistency with other rename abilities; MailerPress\'s underlying endpoint reads it as `title` (translated internally).', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'name' ),
					'properties' => array(
						'id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'List id.',
						),
						'name' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => 'New list name.',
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
			$id   = (int) ( $input['id'] ?? 0 );
			$name = trim( (string) ( $input['name'] ?? '' ) );
			if ( $id <= 0 || '' === $name ) {
				return array(
					'success'    => false,
					'message'    => __( 'positive list id and name (non-empty) are both required.', 'devxpert-mcp' ),
					'error_code' => 'invalid_rename_input',
				);
			}

			// MailerPress reads the new label from the body key `title` on
			// the rename endpoint (matches how POST /list uses `title`
			// during creation). Translate `name` → `title` at the boundary.
			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest(
					'PUT',
					'list/' . $id . '/rename',
					array( 'title' => $name )
				)
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
