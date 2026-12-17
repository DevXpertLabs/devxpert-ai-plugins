<?php
/**
 * Ability: mailerpress/create-campaign
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaigns` (MailerPress
 * `Campaigns::post`). Creates a new campaign row. Title is required;
 * `campaign_type` + `meta.emailConfig.*` + `meta.json` (content) are
 * optional at this level. Fires MailerPress's `mailerpress_campaign_created`
 * hook on success.
 *
 * Design note: MailerPress's endpoint accepts a rich nested `meta` payload
 * with `emailConfig` (subject / email_type) + `json` (rich content). We
 * expose the same shape verbatim so agents authoring campaigns from
 * scratch can hand us the full block tree in one call. Sub-shape not
 * validated here — MailerPress's own validator + downstream editor cover
 * that.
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

final class Create_Campaign extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'create-campaign',
			'slug_label'     => __( 'MailerPress Create Campaign', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/create-campaign',
			'args'           => array(
				'label'               => __( 'Create a MailerPress campaign', 'devxpert-pro' ),
				'description'         => __( 'Create a new MailerPress campaign (starts in `draft` status). `title` is required. Optional `campaign_type` chooses the campaign kind (newsletter / automated / wp_email / wc_email / confirm_email). Rich content goes under `meta.json` (block tree) and `meta.emailConfig` (subject, email_type). To later render content into the campaign, follow up with mailerpress/save-campaign-content once shipped.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'title' ),
					'properties' => array(
						'title'         => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => 'Campaign display name.',
						),
						'campaign_type' => array(
							'type'        => 'string',
							'enum'        => array( 'newsletter', 'automated', 'automation', 'wp_email', 'wc_email', 'confirm_email' ),
							'description' => 'Optional campaign kind. Defaults to newsletter when omitted.',
						),
						'meta'          => array(
							'type'        => 'object',
							'description' => 'Nested rich payload. `meta.emailConfig.campaignSubject` (string), `meta.emailConfig.email_type` (html|text, default html), `meta.json` (block-tree object).',
						),
						'automation_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only for `campaign_type = automated | automation`. References an existing automation row.',
						),
						'step_id'       => array(
							'type'        => 'string',
							'description' => 'Only for automation-step campaigns. Step key within the automation.',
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
			$title = trim( (string) ( $input['title'] ?? '' ) );
			if ( '' === $title ) {
				return array(
					'success'    => false,
					'message'    => __( 'A non-empty campaign title is required.', 'devxpert-pro' ),
					'error_code' => 'invalid_campaign_title',
				);
			}

			$params = array( 'title' => $title );
			if ( ! empty( $input['campaign_type'] ) ) {
				$params['campaign_type'] = (string) $input['campaign_type'];
			}
			if ( isset( $input['meta'] ) && ( is_array( $input['meta'] ) || is_object( $input['meta'] ) ) ) {
				$params['meta'] = (array) $input['meta'];
			}
			if ( ! empty( $input['automation_id'] ) ) {
				$params['automation_id'] = (int) $input['automation_id'];
			}
			if ( ! empty( $input['step_id'] ) ) {
				$params['stepId'] = (string) $input['step_id'];
			}

			// MailerPress's endpoint returns a BARE integer campaign id
			// (`return new WP_REST_Response($campaign_id, 201);` at
			// `Campaigns.php:1549`) — NOT an object. Our declared
			// output_schema says `data: object`, and MCP validates the
			// schema client-side, so passing the bare int through would
			// trip `output[data] is not of type object`. Normalize by
			// wrapping the scalar into `{campaign_id: <int>}` before
			// returning to the caller. Keeps the agent-facing shape
			// consistent with every other create-*  ability's
			// `data.<primary_key>` convention.
			$envelope = MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'POST', 'campaigns', $params )
			);
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && ! is_array( $envelope['data'] ) && ! is_object( $envelope['data'] ) ) {
				$envelope['data'] = array( 'campaign_id' => (int) $envelope['data'] );
			}
			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
