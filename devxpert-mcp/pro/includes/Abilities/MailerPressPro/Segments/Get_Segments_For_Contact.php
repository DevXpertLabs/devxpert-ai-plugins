<?php
/**
 * Ability: mailerpress-pro/get-segments-for-contact
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/getContactSegment`.
 *
 * List contacts that currently satisfy a named segment's conditions. MailerPress route: GET /getContactSegment.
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

final class Get_Segments_For_Contact extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'get-segments-for-contact',
			'slug_label'     => __( 'Get MailerPress Pro contacts in a segment', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/get-segments-for-contact',
			'args'           => array(
				'label'               => __( 'Get MailerPress Pro contacts in a segment', 'devxpert-mcp' ),
				'description'         => __( 'List contacts that currently satisfy a named segment\'s conditions. MailerPress route: GET /getContactSegment.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'segment_name' ),
					'properties' => array(
						'segment_name' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Exact segment name to resolve.' ),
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
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'GET', 'getContactSegment', array( 'segmentName' => trim( (string) ( $input['segment_name'] ?? '' ) ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
