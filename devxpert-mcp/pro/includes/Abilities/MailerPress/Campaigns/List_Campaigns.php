<?php
/**
 * Ability: mailerpress/list-campaigns
 *
 * Delegates to MailerPress's `\MailerPress\Api\Campaigns::response()`.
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

final class List_Campaigns extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'list-campaigns',
			'slug_label'     => __( 'MailerPress List Campaigns', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/list-campaigns',
			'args' => array(
				'label'               => __( 'List MailerPress campaigns', 'devxpert-mcp' ),
				'description'         => __( 'Paginated list of MailerPress campaigns filterable by status (draft / scheduled / in_progress / sent). Read-only.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search'   => array(
							'type'        => 'string',
							'description' => 'Free-text search over campaign name/subject.',
						),
						'status'   => array(
							'type'        => 'string',
							'enum'        => array( 'draft', 'scheduled', 'in_progress', 'sent', 'all' ),
							'default'     => 'all',
							'description' => 'Filter by campaign status.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 10,
						),
						'page'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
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
				'search'   => (string) ( $input['search'] ?? '' ),
				'perPages' => (int) ( $input['per_page'] ?? 10 ),
				'paged'    => (int) ( $input['page'] ?? 1 ),
			);

			// `all` is our sentinel, not MailerPress's. The endpoint has no such
			// status: a value here is spliced straight into `c.status IN (...)`,
			// so passing `all` matches no row and the ability returns an empty
			// list for every campaign on the site. Omitting the param is what
			// selects all — MailerPress then falls back to its own full status
			// whitelist.
			$status = (string) ( $input['status'] ?? 'all' );
			if ( '' !== $status && 'all' !== $status ) {
				$params['status'] = $status;
			}

			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'GET', 'campaigns', $params )
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
