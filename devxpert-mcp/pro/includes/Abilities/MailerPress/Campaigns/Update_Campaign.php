<?php
/**
 * Ability: mailerpress/update-campaign
 *
 * Dispatches to `PUT /wp-json/mailerpress/v1/campaign//{id}`.
 *
 * Update an existing MailerPress campaign's title and/or nested meta payload (emailConfig subject/email_type, status, json content). Locks are refreshed by MailerPress side.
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

final class Update_Campaign extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'update-campaign',
			'slug_label'     => __( 'Update a MailerPress campaign', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/update-campaign',
			'args'           => array(
				'label'               => __( 'Update a MailerPress campaign', 'devxpert-mcp' ),
				'description'         => __( 'Update an existing MailerPress campaign\'s title and/or nested meta payload (emailConfig subject/email_type, status, json content). Locks are refreshed by MailerPress side.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Campaign id.' ),
						'title' => array( 'type' => 'string', 'minLength' => 0, 'maxLength' => 200, 'description' => 'Optional new title.' ),
						'meta' => array( 'type' => 'object', 'description' => 'Optional nested payload. `meta.emailConfig.campaignSubject` (string), `meta.emailConfig.email_type` (html|text), `meta.status` (string), `meta.json` (block-tree object).' ),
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
				return array( 'success' => false, 'message' => __( 'A positive campaign id is required.', 'devxpert-mcp' ), 'error_code' => 'invalid_campaign_id' );
			}

			// -----------------------------------------------------------------
			// Read-modify-write shim around two MailerPress-upstream bugs in
			// `Campaigns::edit()` (src/Api/Campaigns.php ~line 2150–2180):
			//
			//   BUG-UPSTREAM-CAMPAIGN-DOUBLE-ENCODE
			//   `'content_html' => !empty($meta['json'])
			//        ? wp_json_encode($meta['json'])
			//        : wp_json_encode($campaign->content_html)` — the fallback
			//   re-encodes an already-encoded JSON string. Every PUT that
			//   omits `meta.json` nests the encoding one level deeper; after
			//   N such PUTs the stored content_html is JSON-encoded N+1 times
			//   and the block editor can no longer parse it.
			//
			//   BUG-UPSTREAM-CAMPAIGN-CONFIG-WHOLESALE-REPLACE
			//   `'config' => !empty($meta['emailConfig'])
			//        ? wp_json_encode($meta['emailConfig']) : $campaign->config`
			//   — a partial `meta.emailConfig` payload wholesale-replaces the
			//   stored config, wiping campaignName / editorType / sendChoice /
			//   sendAt / lists / campaignList (any key not in the partial).
			//
			// The shim: GET current campaign → decode content_html + config →
			// merge caller's partials into current → send full payload back
			// so MailerPress's non-empty branches trigger correctly (single-
			// encode + full-config replacement — which is semantically an
			// intact merge since the caller's fields overlay the current).
			// -----------------------------------------------------------------

			$current = MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'GET', 'campaign/' . $id, array() ) );
			if ( empty( $current['success'] ) || empty( $current['data'] ) || ! is_array( $current['data'] ) ) {
				return array(
					'success'    => false,
					'message'    => __( 'Could not fetch current campaign state — refusing to proceed. Confirm the campaign id exists.', 'devxpert-mcp' ),
					'error_code' => 'update_precondition_lookup_failed',
				);
			}
			$row = $current['data'];

			// MailerPress's getCampaignById already json_decodes both fields
			// server-side and returns them under the response-shape names
			// `json` (for content_html) and `config` (unchanged). The DB-side
			// keys `content_html`/`name` don't appear in the GET response —
			// reading `$row['content_html']` returns null and the shim
			// silently degrades to empty-merge-base, reintroducing the
			// double-encode bug. Read the response-shape keys.
			$decoded_content = self::decode_json_field( $row['json'] ?? null );
			$decoded_config  = self::decode_json_field( $row['config'] ?? null );

			$params = array();

			// Title: top-level, straight replace. Preserve current on omit.
			// GET response uses `title`, not the DB-side `name`.
			$params['title'] = isset( $input['title'] ) ? (string) $input['title'] : ( isset( $row['title'] ) ? (string) $row['title'] : '' );

			// meta.json: caller's replaces current wholesale; if omitted, we
			// send the DECODED current so MailerPress hits its non-empty
			// branch and encodes exactly once. Never send null / empty here.
			$caller_meta = ( isset( $input['meta'] ) && ( is_array( $input['meta'] ) || is_object( $input['meta'] ) ) ) ? (array) $input['meta'] : array();
			$merged_meta = array();

			// Distinguish "genuinely empty" from "present but undecodable".
			// `decode_json_field()` flattens both to array(), but only the
			// second is dangerous: there is real content that a re-encode
			// would corrupt. A campaign whose content_html is genuinely empty
			// has nothing to lose, and refusing there would block ordinary
			// operations like renaming — which is most campaigns on a site
			// where content is authored in the editor and stored separately.
			$raw_content   = $row['json'] ?? null;
			$raw_is_empty  = ( null === $raw_content )
				|| ( is_string( $raw_content ) && '' === trim( $raw_content ) )
				|| ( is_array( $raw_content ) && array() === $raw_content );

			if ( array_key_exists( 'json', $caller_meta ) ) {
				$merged_meta['json'] = $caller_meta['json'];
			} elseif ( ! empty( $decoded_content ) ) {
				$merged_meta['json'] = $decoded_content;
			} elseif ( $raw_is_empty ) {
				// Nothing to preserve. MailerPress will fall through to its
				// re-encode branch, but re-encoding an empty value is harmless
				// — the campaign had no block tree either way.
				$merged_meta['json'] = $decoded_content;
			} else {
				// `decode_json_field()` returns array() both for "genuinely
				// empty" and for "could not be decoded". Either way, sending an
				// empty value here is NOT safe: MailerPress's non-empty branch
				// would not fire and it would fall through to
				// `wp_json_encode( $campaign->content_html )`
				// (Api/Campaigns.php:2174) — re-encoding a value that is
				// already a JSON string and adding the very escaping layer this
				// shim exists to prevent. On an already-corrupted campaign that
				// compounds with each save.
				//
				// Refusing is the honest outcome: it keeps the campaign as-is
				// and tells the caller how to proceed deliberately.
				return array(
					'success'    => false,
					'message'    => __( 'This campaign\'s stored content could not be read as JSON, so updating it would corrupt the content by double-encoding it. Pass meta.json explicitly to set the content deliberately, or repair the campaign in the editor first.', 'devxpert-mcp' ),
					'error_code' => 'campaign_content_unreadable',
				);
			}

			// meta.emailConfig: deep-merge caller's partial into current (caller
			// wins on collisions). Always non-empty so MailerPress replaces
			// the config with the intact merged shape rather than dropping
			// keys.
			$caller_ec                  = ( isset( $caller_meta['emailConfig'] ) && ( is_array( $caller_meta['emailConfig'] ) || is_object( $caller_meta['emailConfig'] ) ) ) ? (array) $caller_meta['emailConfig'] : array();
			$merged_meta['emailConfig'] = self::merge_config( is_array( $decoded_config ) ? $decoded_config : array(), $caller_ec );

			// meta.status: straight replace on caller-provided; omit otherwise
			// (MailerPress preserves current when key is empty).
			if ( isset( $caller_meta['status'] ) ) {
				$merged_meta['status'] = (string) $caller_meta['status'];
			}

			$params['meta'] = $merged_meta;

			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'PUT', 'campaign/' . $id, $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}

	/**
	 * Best-effort JSON-decode of a scalar field that may already be an array,
	 * an object, or a JSON string. Returns an empty array on failure — the
	 * caller uses that as a merge base, so an empty base + caller partial
	 * gracefully degrades to caller-only semantics.
	 *
	 * @param mixed $value Field value from a MailerPress row (typically a
	 *                     JSON string, but can be stdClass or array when the
	 *                     row is read via a helper that already decodes).
	 * @return array
	 */
	private static function decode_json_field( $value ): array {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( is_object( $value ) ) {
			return (array) $value;
		}
		if ( is_string( $value ) && '' !== $value ) {
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return array();
	}

	/**
	 * Merge the caller's partial emailConfig over the stored one.
	 *
	 * Deliberately NOT `array_replace_recursive`, which merges list-valued keys
	 * INDEX-WISE. `emailConfig` holds `lists` and `campaignList` as lists of
	 * objects, so sending `lists: [ {id:5} ]` over a stored
	 * `[ {id:1}, {id:2} ]` would yield `[ {id:5}, {id:2} ]` — silently leaving
	 * a stale audience attached to the campaign. For a mailing tool that is a
	 * send-to-the-wrong-people bug, not a cosmetic one.
	 *
	 * Rule: associative arrays merge key-by-key (so a partial config keeps
	 * untouched keys), but any LIST the caller supplies replaces the stored
	 * list wholesale — which is what "set the lists to X" has to mean.
	 *
	 * @param array<string, mixed> $current Stored config.
	 * @param array<string, mixed> $patch   Caller's partial.
	 * @return array<string, mixed>
	 */
	private static function merge_config( array $current, array $patch ): array {
		foreach ( $patch as $key => $value ) {
			if (
				is_array( $value )
				&& ! self::is_list( $value )
				&& isset( $current[ $key ] )
				&& is_array( $current[ $key ] )
				&& ! self::is_list( $current[ $key ] )
			) {
				$current[ $key ] = self::merge_config( $current[ $key ], $value );
				continue;
			}
			$current[ $key ] = $value;
		}
		return $current;
	}

	/**
	 * Is this a sequential list rather than an associative map?
	 *
	 * `array_is_list()` is PHP 8.1+, which matches the plugin's floor, but this
	 * keeps the intent explicit at the call sites above.
	 *
	 * @param array<mixed> $value Array to test.
	 * @return bool
	 */
	private static function is_list( array $value ): bool {
		return array() === $value || array_is_list( $value );
	}
}
