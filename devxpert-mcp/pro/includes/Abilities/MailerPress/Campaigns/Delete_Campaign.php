<?php
/**
 * Ability: mailerpress/delete-campaign
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/campaign/{id}` (MailerPress
 * `Campaigns::delete`). **Destructive & irreversible** — deletes the
 * campaign record, its send batches, and its stored HTML content.
 *
 * Guardrail: caller MUST supply the exact campaign name as `confirm_name`;
 * the ability first looks up the campaign and refuses if the names don't
 * match. Prevents id-only deletion.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Campaign extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-campaign',
			'slug_label'     => __( 'MailerPress Delete Campaign', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/delete-campaign',
			'args' => array(
				'label'               => __( 'Delete a MailerPress campaign (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Delete a single MailerPress campaign record, its send batches, and its stored HTML content. IRREVERSIBLE. Requires confirm_name to exactly match the campaign\'s stored name as a guardrail against id-only deletion.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id'           => array( 'type' => 'integer', 'minimum' => 1 ),
						'confirm_name' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => 'The campaign\'s CURRENT name as stored in MailerPress. Must match exactly. Guardrail — get-campaign first to confirm identity before deleting.',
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
						'sub_group' => 'campaigns-destructive',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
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
		if ( ! MailerPress_Guard::is_available() ) {
			return MailerPress_Guard::unavailable_envelope();
		}
		try {
		$id           = (int) ( $input['id'] ?? 0 );
		$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );
		if ( $id <= 0 || '' === $confirm_name ) {
			return array(
				'success'    => false,
				'message'    => __( 'id (positive int) and confirm_name (non-empty) are both required.', 'devxpert-mcp' ),
				'error_code' => 'invalid_delete_input',
			);
		}

		// Guardrail — fetch and verify.
		$lookup = MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest( 'GET', 'campaign/' . $id, array( 'id' => $id ) )
		);
		if ( empty( $lookup['success'] ) ) {
			return array(
				'success'    => false,
				'message'    => sprintf( /* translators: %d: campaign id */ __( 'Guardrail lookup failed — campaign id %d not found. Delete aborted.', 'devxpert-mcp' ), $id ),
				'error_code' => 'delete_guardrail_lookup_failed',
			);
		}
		$row  = $lookup['data'];
		$name = is_array( $row ) ? (string) ( $row['name'] ?? $row['title'] ?? '' ) : (string) ( is_object( $row ) ? ( $row->name ?? $row->title ?? '' ) : '' );
		if ( 0 !== strcasecmp( trim( $name ), $confirm_name ) ) {
			return array(
				'success'    => false,
				'message'    => sprintf(
					/* translators: 1: supplied confirm_name 2: actual campaign name 3: id */
					__( 'Guardrail mismatch: confirm_name "%1$s" does not match stored campaign name "%2$s" for id %3$d. Delete aborted.', 'devxpert-mcp' ),
					$confirm_name,
					$name,
					$id
				),
				'error_code' => 'delete_guardrail_mismatch',
			);
		}

		// MailerPress registers `campaign/{id}` for GET (Api/Campaigns.php:1410)
		// and PUT (:2139) ONLY — there is no DELETE on that path, so
		// `DELETE campaign/{id}` returns rest_no_route and nothing is deleted.
		// The real route is the bulk one, `DELETE campaign`, which reads an
		// `ids` ARRAY from the body (:1553, :1562). We keep the single-entity
		// surface and its confirm_name guardrail, wrapping our one id.
		//
		// Note the guardrail's own lookup at the top of this method uses
		// `GET campaign/{id}`, which DOES resolve — which is why this failure
		// only ever surfaced after the confirmation had already passed.
		return MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest( 'DELETE', 'campaign', array( 'ids' => array( $id ) ) )
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
