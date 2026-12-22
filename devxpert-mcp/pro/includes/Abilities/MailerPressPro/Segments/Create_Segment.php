<?php
/**
 * Ability: mailerpress-pro/create-segment
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/segments`.
 *
 * Create a new segment. The `conditions` payload must match the shape reported by list-segment-condition-metadata; MailerPress rejects unknown types with HTTP 400.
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

final class Create_Segment extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'create-segment',
			'slug_label'     => __( 'Create a MailerPress Pro segment', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/create-segment',
			'args'           => array(
				'label'               => __( 'Create a MailerPress Pro segment', 'devxpert-mcp' ),
				'description'         => __( 'Create a new segment. `conditions` must be an OBJECT of shape `{operator: "AND"|"OR", conditions: [ {type, operator, value}, ... ]}` — MailerPress\'s runtime evaluator (`contactBySegment`) rejects any other shape with `invalid_conditions`. Consult list-segment-condition-metadata first for the valid `type` / `operator` values per condition.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'name', 'conditions' ),
					'properties' => array(
						'name' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Segment display name. Case-insensitive uniqueness enforced by MailerPress.' ),
						'conditions' => array( 'type' => 'object', 'description' => 'Object of shape `{operator: "AND"|"OR", conditions: [{type, operator, value}, ...]}`. Sent verbatim to MailerPress and read back by its runtime evaluator — the wrapper object is required, not a bare array.' ),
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
						'idempotent'  => false,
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
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'POST', 'segments', array( 'name' => trim( (string) ( $input['name'] ?? '' ) ), 'conditions' => (array) ( $input['conditions'] ?? array() ) ) ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
