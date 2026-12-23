<?php
/**
 * Ability: mailerpress/retry-import-batch
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/contacts/import/retry//{batch_id}`.
 *
 * For a batch with some failed chunks (usually from validation errors on individual contact rows), re-queue just the failed chunks for another attempt. Successful chunks are untouched.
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

final class Retry_Import_Batch extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'retry-import-batch',
			'slug_label'     => __( 'Retry the failed chunks of a MailerPress import batch', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/retry-import-batch',
			'args'           => array(
				'label'               => __( 'Retry the failed chunks of a MailerPress import batch', 'devxpert-mcp' ),
				'description'         => __( 'For a batch with some failed chunks (usually from validation errors on individual contact rows), re-queue just the failed chunks for another attempt. Successful chunks are untouched.', 'devxpert-mcp' ),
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
			$batch_id = (int) ( $input['batch_id'] ?? 0 );
			if ( $batch_id <= 0 ) { return array( 'success' => false, 'message' => __( 'A positive batch id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_batch_id' ); }
			$params = array();
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'contacts/import/retry/' . $batch_id, $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
