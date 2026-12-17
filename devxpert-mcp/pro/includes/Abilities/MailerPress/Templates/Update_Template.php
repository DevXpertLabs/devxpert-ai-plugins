<?php
/**
 * Ability: mailerpress/update-template
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/template/{id}`
 * (MailerPress `Templates::update`).
 *
 * Update template metadata (name + categories + optional usage_type).
 * Content updates go through save-template-content, not this endpoint.
 * MailerPress requires name + at least one category on updates.
 *
 * B19: MailerPress uses non-standard param names (`templateName`,
 * `templateCategory`, `usage_type`). This ability presents `name` /
 * `categories` and translates at the dispatch boundary.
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

final class Update_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'update-template',
			'slug_label'     => __( 'MailerPress Update Template', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/update-template',
			'args'           => array(
				'label'               => __( 'Update a MailerPress email template', 'devxpert-pro' ),
				'description'         => __( 'Update MailerPress template metadata (name + categories, optional usage_type). MailerPress requires `name` + at least one entry in `categories` on every update — this endpoint doesn\'t accept partial updates. Content body updates go through mailerpress/save-template-content.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'name', 'categories' ),
					'properties' => array(
						'id'         => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Template id.',
						),
						'name'       => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => 'Template display name.',
						),
						'categories' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'minItems'    => 1,
							'description' => 'One or more category names. Unknown names are auto-created.',
						),
						'usage_type' => array(
							'type'        => 'string',
							'enum'        => array( 'newsletter', 'automation' ),
							'description' => 'Optional usage-type change.',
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
			$id         = (int) ( $input['id'] ?? 0 );
			$name       = trim( (string) ( $input['name'] ?? '' ) );
			$categories = array_values( array_filter( array_map( 'strval', (array) ( $input['categories'] ?? array() ) ) ) );
			if ( $id <= 0 || '' === $name || empty( $categories ) ) {
				return array(
					'success'    => false,
					'message'    => __( 'positive template id, name (non-empty), and categories (non-empty array) are all required.', 'devxpert-pro' ),
					'error_code' => 'invalid_template_input',
				);
			}

			// Translate to MailerPress's actual param names.
			$params = array(
				'templateName'     => $name,
				'templateCategory' => $categories,
			);
			if ( ! empty( $input['usage_type'] ) ) {
				$params['usage_type'] = (string) $input['usage_type'];
			}

			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'PUT', 'template/' . $id, $params )
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
