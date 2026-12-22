<?php
/**
 * Ability: mailerpress/track-import-progress
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/contacts/import/progress//{batch_id}`.
 *
 * Poll the status of an ongoing import batch. Returns processed / total counts + per-chunk status. Use for progress bars after import-contacts kicked off a batch.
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

final class Track_Import_Progress extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'track-import-progress',
			'slug_label'     => __( 'Track a MailerPress import batch\'s progress', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/track-import-progress',
			'args'           => array(
				'label'               => __( 'Track a MailerPress import batch\'s progress', 'devxpert-mcp' ),
				'description'         => __( 'Poll the status of an ongoing import batch. Returns processed / total counts + per-chunk status. Use for progress bars after import-contacts kicked off a batch.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'batch_id' ),
					'properties' => array(
						'batch_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Batch id returned by import-contacts.' ),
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
						'readonly'    => true,
						'destructive' => false,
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
			$batch_id = (int) ( $input['batch_id'] ?? 0 );
			if ( $batch_id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive batch id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_batch_id' ); }
			$params = array();
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'contacts/import/progress/' . $batch_id, $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
