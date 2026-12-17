<?php
/**
 * Ability: mailerpress/get-campaign
 *
 * Delegates to `\MailerPress\Api\Campaigns::getCampaignById()`.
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

final class Get_Campaign extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-campaign',
			'slug_label'     => __( 'MailerPress Get Campaign', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-campaign',
			'args' => array(
				'label'               => __( 'Get a MailerPress campaign by id', 'devxpert-pro' ),
				'description'         => __( 'Fetch a single MailerPress campaign by numeric id. Includes name, subject, status, HTML content, sender info, and scheduling metadata. Read-only.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The MailerPress campaign id.',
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
		$id = (int) ( $input['id'] ?? 0 );
		if ( $id <= 0 ) {
			return array(
				'success'    => false,
				'message'    => __( 'A positive campaign id is required.', 'devxpert-pro' ),
				'error_code' => 'invalid_campaign_id',
			);
		}
		return MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest(
				'GET',
				'campaign/' . $id,
				array( 'id' => $id )
			)
		);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
