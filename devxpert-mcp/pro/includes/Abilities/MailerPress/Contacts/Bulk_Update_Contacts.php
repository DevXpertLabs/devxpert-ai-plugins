<?php
/**
 * Ability: mailerpress/bulk-update-contacts
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/contacts` (MailerPress
 * `Contacts::edit`). **Destructive/mass-effect** — updates status /
 * tag-membership / list-membership across many contacts in one call.
 *
 * Safety guardrails:
 *   - Requires explicit `confirm_count` matching `count($ids)` — prevents
 *     the AI agent from firing a bulk mutation without acknowledging the
 *     recipient count. If the counts differ, the ability aborts.
 *   - Caps at 500 contacts per invocation. Larger operations must be
 *     paginated by the caller.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Contacts
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Contacts;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Bulk_Update_Contacts extends Ability_Definition {

	/**
	 * Hard cap on ids per invocation. Documented in the ability description
	 * so operators / AI callers know they must paginate beyond this. Enforced
	 * both by the `maxItems` schema constraint AND by the runtime
	 * `count($ids) > self::MAX_IDS` check in `execute()` (defense in depth —
	 * schema validation may be skipped by some MCP callers).
	 */
	private const MAX_IDS = 500;

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'bulk-update-contacts',
			'slug_label'     => __( 'MailerPress Bulk Update Contacts', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/bulk-update-contacts',
			'args'           => array(
				'label'               => __( 'Bulk update MailerPress contacts (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Apply the same status / tag / list mutation to multiple MailerPress contacts in one call. DESTRUCTIVE — always requires an explicit confirm_count matching the ids array length. Capped at 500 contacts per invocation; paginate larger operations from the caller side.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'ids', 'confirm_count' ),
					'properties' => array(
						'ids'           => array(
							'type'     => 'array',
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'minItems' => 1,
							'maxItems' => self::MAX_IDS,
						),
						'confirm_count' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'MUST equal count(ids). Guardrail against accidental mass mutation — the caller acknowledges the exact recipient count. If it does not match, the ability aborts.',
						),
						'status'        => array(
							'type' => 'string',
							'enum' => array( 'subscribed', 'unsubscribed', 'pending', 'bounced' ),
						),
						'add_tags'      => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'remove_tags'   => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'add_lists'     => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
						),
						'remove_lists'  => array(
							'type'  => 'array',
							'items' => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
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
					'devxpert'    => array(
						'sub_group' => 'contacts-bulk-destructive',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => false,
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
			$ids           = array_values( array_filter( array_map( 'intval', (array) ( $input['ids'] ?? array() ) ), static fn( $i ) => $i > 0 ) );
			$confirm_count = (int) ( $input['confirm_count'] ?? 0 );
			if ( empty( $ids ) ) {
				return array(
					'success'    => false,
					'message'    => __( 'At least one positive contact id is required.', 'devxpert-mcp' ),
					'error_code' => 'invalid_ids',
				);
			}
			if ( count( $ids ) > self::MAX_IDS ) {
				return array(
					'success'    => false,
					'message'    => sprintf( /* translators: %d: max ids per invocation */ __( 'Too many ids in one call. Cap is %d — paginate.', 'devxpert-mcp' ), self::MAX_IDS ),
					'error_code' => 'too_many_ids',
				);
			}
			if ( $confirm_count !== count( $ids ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: confirm_count, 2: actual ids count */
						__( 'confirm_count (%1$d) must equal count(ids) (%2$d). Bulk mutation aborted to prevent accidental scope drift.', 'devxpert-mcp' ),
						$confirm_count,
						count( $ids )
					),
					'error_code' => 'confirm_count_mismatch',
				);
			}
			// Same `{id: N}` requirement as update-contact — `Contacts::edit`
			// reads `$tag['id']` directly, so bare ints throw.
			$params = array(
				'ids'         => $ids,
				'tags'        => MailerPress_Guard::relation_ids( $input['add_tags'] ?? array() ),
				'removeTags'  => MailerPress_Guard::relation_ids( $input['remove_tags'] ?? array() ),
				'lists'       => MailerPress_Guard::relation_ids( $input['add_lists'] ?? array() ),
				'removeLists' => MailerPress_Guard::relation_ids( $input['remove_lists'] ?? array() ),
			);

			// Only send a status when one was asked for, so a tag-only bulk edit
			// cannot reset the subscription status of every contact in `ids`.
			if ( ! empty( $input['status'] ) ) {
				$params['newStatus'] = (string) $input['status'];
			}

			return MailerPress_Guard::to_envelope(
				MailerPress_Guard::dispatch_rest( 'PUT', 'contacts', $params )
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
