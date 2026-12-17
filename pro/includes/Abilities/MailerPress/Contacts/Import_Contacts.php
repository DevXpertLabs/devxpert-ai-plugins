<?php
/**
 * Ability: mailerpress/import-contacts
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/contacts/import`.
 *
 * Batch-import contacts. `data` is forwarded verbatim, so the caller owns its
 * shape — which makes documenting it accurately the whole job here.
 *
 * MailerPress's `Contacts::batchImport` does `count( $data['mapping'] )`
 * unguarded, so a payload without `mapping` is a fatal, not a validation
 * error. `mapping` is the row collection; there is no separate `rows` key,
 * despite what this description used to claim.
 *
 * `tags` and `lists` are `wp_json_encode`d straight into the batch row and
 * read back by the import worker, so send them in the same `{id: N}` object
 * shape the contact editors require — see `MailerPress_Guard::relation_ids()`.
 *
 * Dispatched via Action Scheduler — poll progress with track-import-progress.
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

final class Import_Contacts extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'import-contacts',
			'slug_label'     => __( 'Import MailerPress contacts (batch)', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/import-contacts',
			'args'           => array(
				'label'               => __( 'Import MailerPress contacts (batch)', 'devxpert-pro' ),
				'description'         => __( 'Batch-import contacts. `data` is forwarded verbatim: `{tags: [{id}], lists: [{id}], status: <string>, mapping: <rows>}`. `mapping` holds the contact rows and is REQUIRED — MailerPress counts it unguarded, so omitting it is a fatal rather than a validation error. Send tags and lists as `{id: N}` objects, not bare ids. Dispatched via Action Scheduler — poll progress with track-import-progress.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'data' ),
					'properties' => array(
						'data' => array( 'type' => 'object', 'description' => 'Full import payload, forwarded verbatim. `mapping` (the contact rows) is required — MailerPress calls count() on it without checking. `tags` / `lists` take `{id: N}` objects. Consult MailerPress admin > Contacts > Import for a live shape reference.' ),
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
						'sub_group' => 'contacts',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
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
		if ( ! MailerPress_Guard::is_available() ) {
			return MailerPress_Guard::unavailable_envelope();
		}
		try {
			$params = array( 'data' => (array) ( $input['data'] ?? array() ) );
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'contacts/import', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
