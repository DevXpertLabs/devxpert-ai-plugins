<?php
/**
 * Ability: mailerpress/send-raw-email
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/send-email` (MailerPress
 * `Options::sendEmail`). Transactional-email escape hatch — bypasses
 * campaigns entirely and just sends `html` to `to` via the currently-
 * active provider. Kept as its own ability (not folded into
 * manage-settings) because it's an active send with external
 * side-effect, not a settings mutation.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Settings
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Settings;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Send_Raw_Email extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'send-raw-email',
			'slug_label'     => __( 'MailerPress Send Raw Email', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/send-raw-email',
			'args'           => array(
				'label'               => __( 'Send a raw email via MailerPress', 'devxpert-mcp' ),
				'description'         => __( 'Send a one-off transactional email via MailerPress\'s currently-active provider. Bypasses campaigns entirely — just delivers `html` to `to` with the given subject. External side-effect: an email is actually dispatched. Optional `key` selects a specific provider by service key (defaults to active provider).', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'to', 'subject', 'html' ),
					'properties' => array(
						'to'      => array(
							'type'        => 'string',
							'minLength'   => 3,
							'maxLength'   => 254,
							'description' => 'Destination email address.',
						),
						'subject' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => 'Subject line.',
						),
						'html'    => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 1048576,
							'description' => 'Rendered email HTML body.',
						),
						'key'     => array(
							'type'        => 'string',
							'maxLength'   => 100,
							'description' => 'Optional provider service key (e.g., `php`, `sendgrid`). Defaults to the site\'s currently-active provider.',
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
						'sub_group' => 'settings',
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
			$to      = trim( (string) ( $input['to'] ?? '' ) );
			$subject = trim( (string) ( $input['subject'] ?? '' ) );
			$html    = (string) ( $input['html'] ?? '' );
			if ( '' === $to || ! is_email( $to ) || '' === $subject || '' === $html ) {
				return array(
					'success'    => false,
					'message'    => __( 'to (valid email), subject (non-empty), and html (non-empty) are all required.', 'devxpert-mcp' ),
					'error_code' => 'invalid_send_input',
				);
			}
			// B20: MailerPress's sendEmail endpoint (Options.php:132) calls
			// EmailServiceManager::getActiveServiceByKey($key) with a strict
			// `string` type hint. When `key` is null (i.e. omitted from the
			// request), PHP throws a TypeError. Ability side default: send
			// empty string when caller didn't provide one — MailerPress
			// interprets empty as "use the currently active provider".
			$params = array(
				'to'      => $to,
				'subject' => $subject,
				'html'    => $html,
				'key'     => (string) ( $input['key'] ?? '' ),
			);
			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'POST', 'send-email', $params )
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
