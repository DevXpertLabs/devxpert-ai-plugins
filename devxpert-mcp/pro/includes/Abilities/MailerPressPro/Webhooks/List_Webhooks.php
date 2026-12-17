<?php
/**
 * Ability: mailerpress-pro/list-webhooks
 *
 * Dispatches to `GET /wp-json/mailerpress/v1/webhooks`.
 *
 * Return every registered incoming webhook configuration. Secrets are masked (`***`) in the response — MailerPress never returns raw secret values. Read-only.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro/Webhooks
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro\Webhooks;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPressPro\MailerPress_Pro_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Webhooks extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Pro_Guard::CATEGORY,
			'category_label' => MailerPress_Pro_Guard::CATEGORY_LABEL,
			'slug'           => 'list-webhooks',
			'slug_label'     => __( 'List MailerPress Pro webhooks', 'devxpert-pro' ),
			'name'           => MailerPress_Pro_Guard::NAME_PREFIX . '/list-webhooks',
			'args'           => array(
				'label'               => __( 'List MailerPress Pro webhooks', 'devxpert-pro' ),
				'description'         => __( 'Return every registered incoming webhook configuration. Secrets are masked (`***`) in the response — MailerPress never returns raw secret values. Read-only.', 'devxpert-pro' ),
				'category'            => MailerPress_Pro_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(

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
						'sub_group' => 'webhooks',
						'tab_group' => MailerPress_Pro_Guard::TAB_GROUP,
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
		if ( ! MailerPress_Pro_Guard::is_available() ) {
			return MailerPress_Pro_Guard::unavailable_envelope();
		}
		try {
			$envelope = MailerPress_Pro_Guard::to_envelope( MailerPress_Pro_Guard::dispatch_rest( 'GET', 'webhooks', array() ) );

			// MailerPress-side shape drift: empty state returns `[]` (bare
			// array), populated state returns `{webhook_id: {...}, ...}` (map
			// keyed by webhook_id). Callers iterating the payload would write
			// buggy code that works with 0-or-2+ webhooks but crashes with
			// exactly 1 (or vice versa depending on which case they test
			// first). Normalize to `{webhooks: [{...}, ...]}` regardless of
			// cardinality. See BUG-ENDPOINT-DRIFT-PATTERNS (B15).
			if ( ! empty( $envelope['success'] ) && isset( $envelope['data'] ) && is_array( $envelope['data'] ) ) {
				$raw = $envelope['data'];
				if ( empty( $raw ) ) {
					$envelope['data'] = array( 'webhooks' => array() );
				} elseif ( array_keys( $raw ) === range( 0, count( $raw ) - 1 ) ) {
					// Sequential 0..N-1 keys → already an array of webhook objects.
					$envelope['data'] = array( 'webhooks' => array_values( $raw ) );
				} else {
					// Associative map keyed by webhook_id → extract values.
					$envelope['data'] = array( 'webhooks' => array_values( $raw ) );
				}
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			return MailerPress_Pro_Guard::exception_envelope( $e );
		}
	}
}
