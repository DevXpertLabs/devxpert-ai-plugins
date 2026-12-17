<?php
/**
 * Ability: mailerpress-pro/update-segment
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/segments/{id`.
 *
 * Rename a segment and/or replace its conditions. Both `name` and `conditions` are required by MailerPress even for partial updates.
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

final class Update_Segment extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'update-segment',
			'slug_label'     => __( 'Update a MailerPress Pro segment', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/update-segment',
			'args'           => array(
				'label'               => __( 'Update a MailerPress Pro segment', 'devxpert-pro' ),
				'description'         => __( 'Rename a segment and/or replace its conditions. Both `name` and `conditions` are required by MailerPress even for partial updates. `conditions` must be an OBJECT of shape `{operator: "AND"|"OR", conditions: [ {type, operator, value}, ... ]}` — see list-segment-condition-metadata for the valid type/operator vocabulary.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'name', 'conditions' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Segment id.' ),
						'name' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Segment display name.' ),
						'conditions' => array( 'type' => 'object', 'description' => 'Object of shape `{operator: "AND"|"OR", conditions: [{type, operator, value}, ...]}`. Replaces the existing conditions verbatim.' ),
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
						'readonly'    => false,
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
			$id = (int) ( $input['id'] ?? 0 ); if ( $id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive segment id is required.', 'devxpert-pro' ), 'error_code' => 'invalid_segment_id' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'PUT', 'segments/' . $id, array( 'name' => trim( (string) ( $input['name'] ?? '' ) ), 'conditions' => (array) ( $input['conditions'] ?? array() ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
