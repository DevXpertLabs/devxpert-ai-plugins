<?php
/**
 * Ability: mailerpress-pro/delete-segment
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/segments/{id`.
 *
 * Permanently delete a segment. Requires `confirm_name` matching the segment's current name at delete-time as the guardrail against id-only mass deletion.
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

final class Delete_Segment extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-segment',
			'slug_label'     => __( 'Delete a MailerPress Pro segment (destructive)', 'devxpert-mcp' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/delete-segment',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress Pro segment (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete a segment. Requires `confirm_name` matching the segment\'s current name at delete-time as the guardrail against id-only mass deletion.', 'devxpert-mcp' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Segment id.' ),
						'confirm_name' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'MUST equal the segment\'s current name on this site. Aborts otherwise.' ),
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
						'sub_group' => 'segments-destructive',
						'tab_group' => MailerPress_Pro_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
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
			$id = (int) ( $input['id'] ?? 0 );
			$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );
			if ( $id <= 0 || '' === $confirm_name ) { return array( 'success' => false, 'message' => __( 'positive segment id and confirm_name (non-empty) are both required.', 'devxpert-mcp' ), 'error_code' => 'invalid_delete_input' ); }
			// MailerPress Pro does NOT expose a `GET /segments/{id}` endpoint,
			// so we look the segment up by scanning the paginated list
			// endpoint (`GET /segments`) and matching on `id`. Uses per_page=200
			// as an upper bound — well above any realistic segment count and
			// still under MailerPress's implicit cap. If the segment shifts to
			// a later page in extremely large installs, this falls through to
			// the `not found` guardrail rather than silently deleting.
			$lookup      = MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'GET', 'segments', array( 'perPages' => 200, 'paged' => 1 ) ) );
			// MailerPress returns rows as stdClass objects (from `$wpdb->get_results`
			// without the ARRAY_A flag). Normalize each row to an assoc array
			// so downstream key access is uniform across shape drift.
			$rows        = ( ! empty( $lookup['success'] ) && ( is_array( $lookup['data'] ?? null ) || is_object( $lookup['data'] ?? null ) ) ) ? (array) $lookup['data'] : array();
			$raw_items   = $rows['posts'] ?? ( is_array( $rows ) ? $rows : array() );
			$items       = array();
			foreach ( (array) $raw_items as $row ) {
				$items[] = is_object( $row ) ? (array) $row : ( is_array( $row ) ? $row : array() );
			}
			$actual_name = '';
			foreach ( $items as $row ) {
				if ( (int) ( $row['id'] ?? 0 ) === $id ) {
					$actual_name = (string) ( $row['name'] ?? '' );
					break;
				}
			}
			if ( '' === $actual_name ) { return array( 'success' => false, 'message' => sprintf( /* translators: %d: segment id */ __( 'Guardrail lookup failed — segment id %d not found in the first 200 segments. Delete aborted.', 'devxpert-mcp' ), $id ), 'error_code' => 'delete_guardrail_lookup_failed' ); }
			if ( 0 !== strcasecmp( $actual_name, $confirm_name ) ) { return array( 'success' => false, 'message' => sprintf( /* translators: 1: confirm_name value, 2: segment id, 3: segment's current name */ __( 'Guardrail mismatch: confirm_name %1$s does not match the segment %2$d\'s current name %3$s. Delete aborted.', 'devxpert-mcp' ), $confirm_name, $id, $actual_name ), 'error_code' => 'delete_guardrail_mismatch' ); }
			return MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'DELETE', 'segments/' . $id, array() ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
