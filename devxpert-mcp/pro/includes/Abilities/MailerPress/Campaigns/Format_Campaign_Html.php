<?php
/**
 * Ability: mailerpress/format-campaign-html
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaign/html`.
 *
 * Runs MailerPress's HtmlParser::replaceVariables() on the given HTML. Merge-tag validation + tracking-pixel injection preview. Useful for pre-send lint.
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

final class Format_Campaign_Html extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'format-campaign-html',
			'slug_label'     => __( 'Format / validate MailerPress campaign HTML', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/format-campaign-html',
			'args'           => array(
				'label'               => __( 'Format / validate MailerPress campaign HTML', 'devxpert-pro' ),
				'description'         => __( 'Runs MailerPress\'s HtmlParser::replaceVariables() on the given HTML. Merge-tag validation + tracking-pixel injection preview. Useful for pre-send lint.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'html' ),
					'properties' => array(
						'html' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 1048576, 'description' => 'Raw email HTML.' ),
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
			$params = array( 'html' => (string) ( $input['html'] ?? '' ) );
			// MailerPress's formatHTML endpoint returns the raw parsed HTML
			// STRING (`HtmlParser::replaceVariables()` output wrapped in
			// WP_REST_Response), NOT an object. Wrap the scalar into
			// `{html: <string>}` before returning so we satisfy the
			// `data: object` output schema and hand callers a
			// semantically-named key. Mirror of B15 pattern.
			$envelope = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'campaign/html', $params ) );
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && ! is_array( $envelope['data'] ) && ! is_object( $envelope['data'] ) ) {
				$envelope['data'] = array( 'html' => (string) $envelope['data'] );
			}
			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
