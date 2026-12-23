<?php
/**
 * Ability: mailerpress/bulk-delete-contacts
 *
 * Dispatches to `DELETE /wp-json/mailerpress/v1/contact`.
 *
 * Delete multiple MailerPress contacts in one call. Fires the delete webhook per contact. Requires `confirm_count` matching `count(ids)` as the guardrail against accidental mass deletion — mirrors Bulk_Update_Contacts (F014).
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Contacts
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Contacts;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Bulk_Delete_Contacts extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'bulk-delete-contacts',
			'slug_label'     => __( 'Bulk delete MailerPress contacts (destructive)', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/bulk-delete-contacts',
			'args'           => array(
				'label'               => __( 'Bulk delete MailerPress contacts (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Delete multiple MailerPress contacts in one call. Fires the delete webhook per contact. Requires `confirm_count` matching `count(ids)` as the guardrail against accidental mass deletion — mirrors Bulk_Update_Contacts (F014).', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'ids', 'confirm_count' ),
					'properties' => array(
						'ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'description' => 'Contact ids to delete.' ),
						'confirm_count' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'MUST equal count(ids).' ),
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
						'sub_group' => 'contacts-bulk-destructive',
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
			$ids           = array_values( array_filter( array_map( 'intval', (array) ( $input['ids'] ?? array() ) ), static fn( $i ) => $i > 0 ) );
			$confirm_count = (int) ( $input['confirm_count'] ?? 0 );
			if ( empty( $ids ) ) { return array( 'success' => false, 'message' => __( 'At least one positive contact id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_ids' ); }
			if ( $confirm_count !== count( $ids ) ) { return array( 'success' => false, 'message' => sprintf( /* translators: 1: confirm_count, 2: actual */ __( 'confirm_count (%1$d) must equal count(ids) (%2$d). Bulk delete aborted.', 'devxpert-mcp' ), $confirm_count, count( $ids ) ), 'error_code' => 'confirm_count_mismatch' ); }
			$params = array( 'ids' => $ids );
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'DELETE', 'contact', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
