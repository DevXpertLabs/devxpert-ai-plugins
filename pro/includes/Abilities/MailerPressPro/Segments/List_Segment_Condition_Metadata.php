<?php
/**
 * Ability: mailerpress-pro/list-segment-condition-metadata
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/conditions-metadata`.
 *
 * Discover the available condition types, operators, and value shapes usable in a segment's `conditions` payload. Read this before authoring a create/update call.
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

final class List_Segment_Condition_Metadata extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'list-segment-condition-metadata',
			'slug_label'     => __( 'List MailerPress Pro segment condition metadata', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/list-segment-condition-metadata',
			'args'           => array(
				'label'               => __( 'List MailerPress Pro segment condition metadata', 'devxpert-pro' ),
				'description'         => __( 'Discover the available condition types, operators, and value shapes usable in a segment\'s `conditions` payload. Read this before authoring a create/update call.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(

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
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'GET', 'conditions-metadata', array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
