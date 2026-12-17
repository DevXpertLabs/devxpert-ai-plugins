<?php
/**
 * Ability: mailerpress/list-campaign-opened-contacts
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/batch-opened-contacts`.
 *
 * Paginated list of contacts who opened at least one email in the given batch. Anonymous opens (contact_id=0) are counted in `anonymous_count` but excluded from the row list. Optional wildcard search on email / name.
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

final class List_Campaign_Opened_Contacts extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-campaign-opened-contacts',
			'slug_label'     => __( 'List contacts who opened a MailerPress campaign batch', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-campaign-opened-contacts',
			'args'           => array(
				'label'               => __( 'List contacts who opened a MailerPress campaign batch', 'devxpert-pro' ),
				'description'         => __( 'Paginated list of contacts who opened at least one email in the given batch. Anonymous opens (contact_id=0) are counted in `anonymous_count` but excluded from the row list. Optional wildcard search on email / name.', 'devxpert-pro' ),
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
						'paged' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number (1-indexed).' ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Rows per page. Default 10. Renamed from MailerPress\'s `perPage`.' ),
						'search' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Wildcard search on email / first_name / last_name.' ),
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
				'batch_id' => (int) ( $input['batch_id'] ?? 0 ),
				'paged'    => (int) ( $input['paged'] ?? 1 ),
				'perPage'  => (int) ( $input['per_page'] ?? 10 ),
			);
			if ( isset( $input['search'] ) ) { $params['search'] = (string) $input['search']; }
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'batch-opened-contacts', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
