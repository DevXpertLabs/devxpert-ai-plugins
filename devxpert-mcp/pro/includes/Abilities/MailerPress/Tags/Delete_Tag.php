<?php
/**
 * Ability: mailerpress/delete-tag
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/tag` (MailerPress
 * `Tags::deleteTag`). **Destructive** — permanently deletes a tag and
 * every contact-tag row that references it. Requires `confirm_name`
 * matching the tag's current name on this site (looked up + compared
 * at runtime), matching the Delete_List / Delete_Segment shape.
 *
 * MailerPress's DELETE /tag endpoint takes an `ids` array (it's a
 * bulk-delete route); we expose a single-entity surface here (`id` +
 * `confirm_name`) and dispatch as `{ids: [id]}` so operators see a
 * clean per-record ability with a name-guardrail.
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

final class Delete_Tag extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-tag',
			'slug_label'     => __( 'MailerPress Delete Tag (destructive)', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/delete-tag',
			'args'           => array(
				'label'               => __( 'Delete a MailerPress tag (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Permanently delete a MailerPress tag and every contact-tag row that references it. Requires `confirm_name` matching the tag\'s current name on this site as the guardrail against id-only mass deletion.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Tag id.',
						),
						'confirm_name' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => "MUST equal the tag's current `name` on this site. Aborts otherwise.",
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
						'sub_group' => 'tags-destructive',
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
					'message'    => __( 'positive tag id and confirm_name (non-empty) are both required.', 'devxpert-mcp' ),
					'error_code' => 'invalid_delete_input',
				);
			}

			// MailerPress does not expose a `GET /tag/{id}` route; scan the
			// tag list endpoint (perPages=200 upper bound) and normalize
			// stdClass rows per B12.
			$lookup      = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'tags', array( 'perPages' => 200, 'paged' => 1 ) ) );
			$rows        = ( ! empty( $lookup['success'] ) && ( is_array( $lookup['data'] ?? null ) || is_object( $lookup['data'] ?? null ) ) ) ? (array) $lookup['data'] : array();
			$raw_items   = $rows['posts'] ?? ( is_array( $rows ) ? $rows : array() );
			$actual_name = '';
			foreach ( (array) $raw_items as $row ) {
				$row    = is_object( $row ) ? (array) $row : ( is_array( $row ) ? $row : array() );
				$row_id = (int) ( $row['tag_id'] ?? $row['id'] ?? 0 );
				if ( $row_id === $id ) {
					$actual_name = (string) ( $row['name'] ?? '' );
					break;
				}
			}
			if ( '' === $actual_name ) {
				return array(
					'success'    => false,
					'message'    => sprintf( /* translators: %d: tag id */ __( 'Guardrail lookup failed — tag id %d not found in the first 200 tags. Delete aborted.', 'devxpert-mcp' ), $id ),
					'error_code' => 'delete_guardrail_lookup_failed',
				);
			}
			if ( 0 !== strcasecmp( $actual_name, $confirm_name ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted confirm_name, 2: tag id, 3: actual tag name */
						__( 'Guardrail mismatch: confirm_name %1$s does not match tag %2$d\'s current name %3$s. Delete aborted.', 'devxpert-mcp' ),
						$confirm_name,
						$id,
						$actual_name
					),
					'error_code' => 'delete_guardrail_mismatch',
				);
			}

			// MailerPress's DELETE /tag endpoint is a bulk route (takes `ids` array).
			// Wrap our single id so the destructive-tier guardrail stays per-record.
			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'DELETE', 'tag', array( 'ids' => array( $id ) ) )
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
