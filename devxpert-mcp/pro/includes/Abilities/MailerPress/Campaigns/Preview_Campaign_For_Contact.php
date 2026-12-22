<?php
/**
 * Ability: mailerpress/preview-campaign-for-contact
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaign/contact/preview/`.
 *
 * Merge-tag preview: give a contact_id + campaign HTML, get back the fully-rendered HTML with contact-specific personalization tokens substituted (name, custom fields, etc.). Useful for QA before send. MailerPress may return a bare `error` string on failure — wrap-detection guards it.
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

final class Preview_Campaign_For_Contact extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'preview-campaign-for-contact',
			'slug_label'     => __( 'Render a MailerPress campaign preview for a specific contact', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/preview-campaign-for-contact',
			'args'           => array(
				'label'               => __( 'Render a MailerPress campaign preview for a specific contact', 'devxpert-mcp' ),
				'description'         => __( 'Merge-tag preview: give a contact_id + campaign HTML, get back the fully-rendered HTML with contact-specific personalization tokens substituted (name, custom fields, etc.). Useful for QA before send. MailerPress may return a bare `error` string on failure — wrap-detection guards it.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'contact', 'html' ),
					'properties' => array(
						'contact' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Contact id to personalize for.' ),
						'html' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 1048576, 'description' => 'Raw email HTML with merge tags.' ),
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
				'contact' => (int) ( $input['contact'] ?? 0 ),
				'html'    => (string) ( $input['html'] ?? '' ),
			);
			// MailerPress registers this endpoint with a TRAILING SLASH
			// (`campaign/contact/preview/` at Campaigns.php:2369). WP's REST
			// route matcher normalizes trailing slashes off during dispatch,
			// so sending WITH slash yields `rest_no_route`. Send WITHOUT.
			// Also wrap any bare-string response (MailerPress may return bare
			// 'error' text on failure at line 2443) into an object envelope
			// so `data: object` schema validation holds.
			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'campaign/contact/preview', $params ) );
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && ! is_array( $envelope['data'] ) && ! is_object( $envelope['data'] ) ) {
				$envelope['data'] = array( 'html' => (string) $envelope['data'] );
			}
			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
