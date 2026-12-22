<?php
/**
 * Ability: mailerpress/create-template
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/template`
 * (MailerPress `Templates::create`).
 *
 * Create a new email template. MailerPress requires ALL THREE of:
 * name + at least one category + content JSON. Optionally accepts a
 * `usage_type` of `newsletter` (default) or `automation`. Categories
 * that don't exist are auto-created (they're a lightweight taxonomy).
 *
 * B19: MailerPress uses non-standard param names on this endpoint —
 * `templateName`, `templateCategory` (array of category names, not ids),
 * `templateJSON` for content. This ability presents a cleaner
 * `name`/`categories`/`content` surface and translates at the dispatch
 * boundary.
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

final class Create_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'create-template',
			'slug_label'     => __( 'MailerPress Create Template', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/create-template',
			'args'           => array(
				'label'               => __( 'Create a MailerPress email template', 'devxpert-mcp' ),
				'description'         => __( 'Create a new MailerPress email template. Requires `name`, at least one entry in `categories`, and a `content` block-editor JSON body. `usage_type` defaults to `newsletter`. Unknown category names are auto-created as new template categories.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'name', 'categories', 'content' ),
					'properties' => array(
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
						'content'    => array(
							'type'        => 'object',
							'description' => 'Block-editor JSON tree. Required — MailerPress rejects empty-content templates.',
						),
						'usage_type' => array(
							'type'        => 'string',
							'enum'        => array( 'newsletter', 'automation' ),
							'description' => 'Optional. Defaults to `newsletter`.',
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
			$name       = trim( (string) ( $input['name'] ?? '' ) );
			$categories = array_values( array_filter( array_map( 'strval', (array) ( $input['categories'] ?? array() ) ) ) );
			$content    = (array) ( $input['content'] ?? array() );
			if ( '' === $name || empty( $categories ) || empty( $content ) ) {
				return array(
					'success'    => false,
					'message'    => __( 'name (non-empty), categories (non-empty array), and content (non-empty object) are all required.', 'devxpert-mcp' ),
					'error_code' => 'invalid_template_input',
				);
			}

			// Translate our clean input surface to MailerPress's actual param names
			// (templateName / templateCategory / templateJSON) at the dispatch boundary.
			//
			// `templateJSON` MUST be sent as a JSON *string*, not an array.
			// MailerPress's create route binds it straight into `$wpdb->insert()`
			// with a `%s` placeholder and no guard (Api/Templates.php:229), and
			// `wpdb::prepare()` silently coerces any non-scalar to '' — so passing
			// an array stores a 0-byte template while still returning HTTP 200 with
			// a template_id. The failure is completely invisible to the caller.
			//
			// MailerPress's own editor sends `JSON.stringify(...)` here, and its
			// sibling `template/{id}/content` route defends itself with
			// `is_string($content) ? $content : wp_json_encode($content)`
			// (Api/Templates.php:427) — the create route simply lacks that ternary.
			$params = array(
				'templateName'     => $name,
				'templateCategory' => $categories,
				'templateJSON'     => (string) wp_json_encode( $content ),
			);
			if ( ! empty( $input['usage_type'] ) ) {
				$params['usage_type'] = (string) $input['usage_type'];
			}

			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'POST', 'template', $params )
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
