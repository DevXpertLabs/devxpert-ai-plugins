<?php
/**
 * Ability: mailerpress/list-tags
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/tags` (MailerPress
 * `Tags::all`). Paginated list of every tag on the site with optional
 * search on tag name. **Critical read** — without this, agents can't
 * discover valid tag ids before referencing them in create/update
 * contact or bulk-update-contacts flows.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Tags
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Tags;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Tags extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-tags',
			'slug_label'     => __( 'MailerPress List Tags', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-tags',
			'args'           => array(
				'label'               => __( 'List MailerPress tags', 'devxpert-pro' ),
				'description'         => __( 'Paginated list of MailerPress tags with optional free-text search on tag name. Every tag id + name returned here is safe to reference in create-contact / update-contact / bulk-update-contacts (add_tags / remove_tags params).', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'   => array(
							'type'        => 'string',
							'description' => 'Free-text search on tag name.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 200,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'     => array(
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
						'sub_group' => 'tags',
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
			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest(
					'GET',
					'tags',
					array(
						'search'   => (string) ( $input['search'] ?? '' ),
						'perPages' => (int) ( $input['per_page'] ?? 20 ),
						'paged'    => (int) ( $input['page'] ?? 1 ),
					)
				)
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
