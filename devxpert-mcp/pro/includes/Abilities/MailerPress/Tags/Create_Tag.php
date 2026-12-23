<?php
/**
 * Ability: mailerpress/create-tag
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/tags` (MailerPress
 * `Tags::create`). Creates a new tag for contact segmentation and
 * automation triggers.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Tags
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Tags;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Create_Tag extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'create-tag',
			'slug_label'     => __( 'MailerPress Create Tag', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/create-tag',
			'args' => array(
				'label'               => __( 'Create a MailerPress tag', 'devxpert-mcp' ),
				'description'         => __( 'Create a new MailerPress tag for contact segmentation and workflow-automation triggers.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'name' ),
					'properties' => array(
						'name' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 100,
							'description' => 'Tag display name. Must be unique within the site.',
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
						'sub_group' => 'tags',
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
		$name = trim( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return array(
				'success'    => false,
				'message'    => __( 'A non-empty tag name is required.', 'devxpert-mcp' ),
				'error_code' => 'invalid_tag_name',
			);
		}
		return MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest( 'POST', 'tags', array( 'name' => $name ) )
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
