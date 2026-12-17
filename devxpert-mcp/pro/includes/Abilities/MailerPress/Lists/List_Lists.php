<?php
/**
 * Ability: mailerpress/list-lists
 *
 * Delegates to `\MailerPress\Api\Lists::all()`.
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

final class List_Lists extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-lists',
			'slug_label'     => __( 'MailerPress List Lists', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-lists',
			'args' => array(
				'label'               => __( 'List MailerPress subscriber lists', 'devxpert-pro' ),
				'description'         => __( 'List MailerPress subscriber lists with per-list contact counts + default-list flag. MailerPress paginates this endpoint and defaults to 20 per page, so check `count` / `pages` in the response and raise `per_page` or walk `page` to see them all. Read-only.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'  => array(
							'type'        => 'string',
							'description' => 'Free-text search over list name.',
						),
						'orderby' => array(
							'type'        => 'string',
							'default'     => 'id',
							'description' => 'MailerPress column to sort by.',
						),
						'order'   => array(
							'type'        => 'string',
							'enum'        => array( 'ASC', 'DESC' ),
							'default'     => 'DESC',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 200,
							'default'     => 20,
							'description' => 'Max rows per page. MailerPress defaults to 20.',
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
						'sub_group' => 'lists',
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
				'list',
				array(
					'search'   => (string) ( $input['search'] ?? '' ),
					'orderby'  => (string) ( $input['orderby'] ?? 'id' ),
					'order'    => strtoupper( (string) ( $input['order'] ?? 'DESC' ) ),
					// The endpoint defaults perPages to 20; without these a site
					// with more than 20 lists silently lost the rest.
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
