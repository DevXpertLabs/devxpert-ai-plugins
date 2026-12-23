<?php
/**
 * Ability: mailerpress/send-test-email
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaign/send_test`.
 *
 * Dispatch a test rendering of a campaign to a list of email addresses. External side-effect — an email is actually sent. `contacts` is the list of destinations; `htmlContent` is the rendered HTML; `subject` is the subject line.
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

final class Send_Test_Email extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'send-test-email',
			'slug_label'     => __( 'Send a test MailerPress campaign email', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/send-test-email',
			'args'           => array(
				'label'               => __( 'Send a test MailerPress campaign email', 'devxpert-mcp' ),
				'description'         => __( 'Dispatch a test rendering of a campaign to a list of email addresses. External side-effect — an email is actually sent. `contacts` is the list of destinations; `htmlContent` is the rendered HTML; `subject` is the subject line.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'contacts', 'htmlContent', 'subject' ),
					'properties' => array(
						'contacts' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Email addresses to send the test to. Each must be a valid email.' ),
						'htmlContent' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 1048576, 'description' => 'Rendered email HTML.' ),
						'subject' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Subject line.' ),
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
			$params = array(
				'contacts'    => (array) ( $input['contacts'] ?? array() ),
				'htmlContent' => (string) ( $input['htmlContent'] ?? '' ),
				'subject'     => (string) ( $input['subject'] ?? '' ),
			);
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'campaign/send_test', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
