<?php
/**
 * Ability: mailerpress-pro/list-segments
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/segments`.
 *
 * Paginated list of MailerPress Pro segments with optional search on name. Read-only.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro/Segments
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro\Segments;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPressPro\MailerPress_Pro_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Segments extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'list-segments',
			'slug_label'     => __( 'List MailerPress Pro segments', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/list-segments',
			'args'           => array(
				'label'               => __( 'List MailerPress Pro segments', 'devxpert-pro' ),
				'description'         => __( 'Paginated list of MailerPress Pro segments with optional search on name. Read-only.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(
						'search' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Free-text search on segment name.' ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Rows per page. Default 20.' ),
						'page' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number (1-indexed).' ),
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
						'sub_group' => 'segments',
						'tab_group' => MailerPress_Pro_Guard::TAB_GROUP,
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
		if ( ! MailerPress_Pro_Guard::is_available() ) {
			return MailerPress_Pro_Guard::unavailable_envelope();
		}
		try {
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'GET', 'segments', array( 'search' => (string) ( $input['search'] ?? '' ), 'perPages' => (int) ( $input['per_page'] ?? 20 ), 'paged' => (int) ( $input['page'] ?? 1 ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
