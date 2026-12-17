<?php
/**
 * Ability: mailerpress/get-campaign-batches
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/campaign/batches`.
 *
 * List all send batches for a given campaign with per-batch statistics (opens, clicks, unsubscribes). Used to see split-send history.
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

final class Get_Campaign_Batches extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-campaign-batches',
			'slug_label'     => __( 'Get MailerPress campaign batches', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-campaign-batches',
			'args'           => array(
				'label'               => __( 'Get MailerPress campaign batches', 'devxpert-pro' ),
				'description'         => __( 'List all send batches for a given campaign with per-batch statistics (opens, clicks, unsubscribes). Used to see split-send history.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Campaign id.' ),
						'paged' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number (1-indexed).' ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Rows per page. Default 10. Renamed from MailerPress\'s `perPage` for consistency with other paginated abilities.' ),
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
			$params = array(
				'id'      => (int) ( $input['id'] ?? 0 ),
				'paged'   => (int) ( $input['paged'] ?? 1 ),
				'perPage' => (int) ( $input['per_page'] ?? 10 ),
			);
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'campaign/batches', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
