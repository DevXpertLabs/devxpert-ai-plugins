<?php
/**
 * Ability: mailerpress/get-batch-chunks
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/batch//{batch_id}//chunks`.
 *
 * Debug-oriented drill-down into a send batch's chunks (unit of Action Scheduler dispatch). Useful when a batch stalls — inspect which chunks are pending / processing / completed and their scheduled_at times.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Batch_Chunks extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-batch-chunks',
			'slug_label'     => __( 'Get MailerPress batch chunks', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-batch-chunks',
			'args'           => array(
				'label'               => __( 'Get MailerPress batch chunks', 'devxpert-mcp' ),
				'description'         => __( 'Debug-oriented drill-down into a send batch\'s chunks (unit of Action Scheduler dispatch). Useful when a batch stalls — inspect which chunks are pending / processing / completed and their scheduled_at times.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'batch_id' ),
					'properties' => array(
						'batch_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Batch id.' ),
						'page' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number (1-indexed).' ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Rows per page. Default 50.' ),
						'status' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 50, 'description' => 'Optional filter: pending | processing | completed | failed.' ),
						'orderby' => array( 'type' => 'string', 'enum' => array( 'chunk_index', 'scheduled_at', 'status', 'created_at' ), 'description' => 'Sort column.' ),
						'order' => array( 'type' => 'string', 'enum' => array( 'ASC', 'DESC' ), 'description' => 'Sort direction.' ),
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
						'sub_group' => 'campaigns',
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
			$params = array(
				'page'     => (int) ( $input['page'] ?? 1 ),
				'per_page' => (int) ( $input['per_page'] ?? 50 ),
			);
			if ( isset( $input['status'] ) ) { $params['status'] = (string) $input['status']; }
			if ( isset( $input['orderby'] ) ) { $params['orderby'] = (string) $input['orderby']; }
			if ( isset( $input['order'] ) ) { $params['order'] = (string) $input['order']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'batch/' . $batch_id . '/chunks', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
