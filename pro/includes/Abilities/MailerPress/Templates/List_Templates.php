<?php
/**
 * Ability: mailerpress/list-templates
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/templates/all`.
 *
 * List MailerPress email templates. Templates are reusable content that campaigns can be based on. MailerPress paginates this endpoint and defaults to 20 per page, so check `count` / `pages` in the response and raise `per_page` or walk `page` to see them all. Optional filters: `search`, `category`, `usage_type` (newsletter|automation), `internal`.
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

final class List_Templates extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-templates',
			'slug_label'     => __( 'List MailerPress email templates', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-templates',
			'args'           => array(
				'label'               => __( 'List MailerPress email templates', 'devxpert-pro' ),
				'description'         => __( 'List MailerPress email templates. Templates are reusable content that campaigns can be based on. MailerPress paginates this endpoint and defaults to 20 per page, so check `count` / `pages` in the response and raise `per_page` or walk `page` to see them all. Optional filters: `search`, `category`, `usage_type` (newsletter|automation), `internal`.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(),
					'properties' => array(
						'search'     => array(
							'type'        => 'string',
							'description' => 'Free-text search over template name.',
						),
						'category'   => array(
							'type'        => 'string',
							'description' => 'Restrict to one template category.',
						),
						'usage_type' => array(
							'type'        => 'string',
							'enum'        => array( 'newsletter', 'automation' ),
							'description' => 'Restrict to templates intended for newsletters or for automations.',
						),
						'internal'   => array(
							'type'        => 'string',
							'enum'        => array( '0', '1' ),
							'description' => '`0` for user-created templates only, `1` for MailerPress built-ins only. Omit for both.',
						),
						'per_page'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 200,
							'default'     => 20,
							'description' => 'Max rows per page. MailerPress defaults to 20.',
						),
						'page'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => 'Page number (1-indexed).',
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
			// `templates/all` paginates (perPages, default 20) and accepts
			// filters. Forwarding nothing silently returned only the first page
			// while the description promised the full list.
			$params = array(
				'perPages' => (int) ( $input['per_page'] ?? 20 ),
				'paged'    => (int) ( $input['page'] ?? 1 ),
			);

			foreach ( array( 'search', 'category', 'usage_type', 'internal' ) as $key ) {
				if ( isset( $input[ $key ] ) && '' !== $input[ $key ] ) {
					$params[ $key ] = (string) $input[ $key ];
				}
			}

			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'templates/all', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
