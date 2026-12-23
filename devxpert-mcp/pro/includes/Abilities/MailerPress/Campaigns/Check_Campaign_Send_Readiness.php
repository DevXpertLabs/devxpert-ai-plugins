<?php
/**
 * Ability: mailerpress/check-campaign-send-readiness
 *
 * Answers "would this campaign actually send, and would it send what I think
 * it would?" — for one campaign or every campaign at once.
 *
 * **Why this is the honest answer to "recompile the send HTML".** There is no
 * PHP renderer in MailerPress that turns a `content_html` block tree into
 * email HTML. No `parse_blocks`, no `do_blocks`, no `serialize_blocks` in any
 * render path. Compilation happens exclusively in the browser editor bundle,
 * which then POSTs the finished string. MailerPress states this itself, in
 * `Core/Workflows/Handlers/SendEmailStepHandler.php:235-241`:
 *
 *     // Guard: content_html from DB is always a JSON-encoded block tree —
 *     // never compiled HTML. Never use it directly as email body.
 *     'Campaign HTML not compiled yet. Please open the campaign in the
 *      editor and save it to generate the HTML.'
 *
 * So a server-side recompile cannot be built. What CAN be built — and what
 * actually prevents the failure — is detection: surfacing the mismatch that
 * the editor UI gives no indication of, before a send rather than after.
 *
 * **And detection is where it stops.** Writing the compiled artifact directly
 * would "fix" the symptom while leaving the block tree saying something else,
 * so the editor would show one thing and recipients receive another — the very
 * divergence that caused the problem. This ability therefore returns the exact
 * steps an operator should take, with a direct link to each affected campaign,
 * and deliberately does not perform them.
 *
 * **On staleness specifically.** The compiled option carries no timestamp and
 * no fingerprint of the tree it came from, so for HTML written by the editor
 * there is no way to prove it is current. This ability says so plainly rather
 * than implying a freshness guarantee it cannot make. What it can prove is the
 * failure modes that matter most in practice: no compiled HTML at all, a block
 * tree sitting in the compiled slot, and content authored with nothing
 * compiled to match.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Check_Campaign_Send_Readiness extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'check-campaign-send-readiness',
			'slug_label'     => __( 'Check MailerPress campaign send readiness', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/check-campaign-send-readiness',
			'args'           => array(
				'label'               => __( 'Check MailerPress campaign send readiness', 'devxpert-mcp' ),
				'description'         => __( 'Reports whether a campaign would actually send, and whether what it would send matches what the editor shows. Checks for the failure modes MailerPress gives no warning about: no compiled HTML at all, a JSON block tree stored where HTML should be, and content authored with nothing compiled. Omit `id` to audit every campaign at once. Note that MailerPress stores no timestamp for the compiled artifact, so true staleness cannot be proven — this reports what is verifiable and says so where it is not.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Campaign id. Omit to audit every campaign.',
						),
						'problems_only' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'When auditing all campaigns, return only those that would fail or send the wrong thing.',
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
			global $wpdb;

			$table = $wpdb->prefix . 'mailerpress_campaigns';
			$id    = (int) ( $input['id'] ?? 0 );

			if ( $id > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is prefix-derived; value is prepared.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT campaign_id, name, status, content_html, updated_at FROM {$table} WHERE campaign_id = %d", $id ), ARRAY_A );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is prefix-derived.
				$rows = $wpdb->get_results( "SELECT campaign_id, name, status, content_html, updated_at FROM {$table} ORDER BY campaign_id", ARRAY_A );
			}

			$rows = is_array( $rows ) ? $rows : array();

			if ( $id > 0 && empty( $rows ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: campaign id */
						__( 'No campaign with id %d exists.', 'devxpert-mcp' ),
						$id
					),
					'error_code' => 'campaign_not_found',
				);
			}

			$problems_only = ! empty( $input['problems_only'] );
			$reports       = array();
			$counts        = array( 'ready' => 0, 'not_compiled' => 0, 'block_tree_in_html_slot' => 0, 'no_content' => 0 );

			foreach ( $rows as $row ) {
				$report = $this->assess( (array) $row );

				$counts[ $report['state'] ] = ( $counts[ $report['state'] ] ?? 0 ) + 1;

				if ( $problems_only && 'ready' === $report['state'] ) {
					continue;
				}
				$reports[] = $report;
			}

			return array(
				'success' => true,
				'data'    => array(
					'campaigns'  => $reports,
					'counted'    => count( $rows ),
					'by_state'   => $counts,
					'states'     => array(
						'ready'                   => __( 'Compiled HTML is present and is not a block tree. This is the only sendable state.', 'devxpert-mcp' ),
						'not_compiled'            => __( 'No compiled HTML. Sending fails — open the campaign in the editor and save it.', 'devxpert-mcp' ),
						'block_tree_in_html_slot' => __( 'A JSON block tree is stored where HTML belongs. MailerPress discards it at send time.', 'devxpert-mcp' ),
						'no_content'              => __( 'Neither a block tree nor compiled HTML. The campaign is empty.', 'devxpert-mcp' ),
					),
					'limitation' => __( 'MailerPress stores no timestamp or fingerprint for the compiled artifact, so a campaign reported as ready cannot be proven to match its current block tree. Only the editor can regenerate it.', 'devxpert-mcp' ),
				),
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}

	/**
	 * Classify one campaign.
	 *
	 * @param array<string, mixed> $row Campaign row.
	 * @return array<string, mixed>
	 */
	private function assess( array $row ): array {
		$id      = (int) ( $row['campaign_id'] ?? 0 );
		$content = (string) ( $row['content_html'] ?? '' );
		$html    = get_option( Get_Campaign_Send_Html::option_key( $id ), '' );
		$html    = is_string( $html ) ? trim( $html ) : '';

		$decoded      = json_decode( $content, true );
		$has_content  = '' !== trim( $content ) && is_array( $decoded ) && array() !== $decoded;
		$has_html     = '' !== $html;
		$is_tree      = $has_html && str_starts_with( $html, '{' );

		if ( $is_tree ) {
			$state = 'block_tree_in_html_slot';
		} elseif ( $has_html ) {
			$state = 'ready';
		} elseif ( $has_content ) {
			$state = 'not_compiled';
		} else {
			$state = 'no_content';
		}

		$report = array(
			'campaign_id'         => $id,
			'name'                => (string) ( $row['name'] ?? '' ),
			'status'              => (string) ( $row['status'] ?? '' ),
			'state'               => $state,
			'would_send'          => 'ready' === $state,
			'has_block_tree'      => $has_content,
			'compiled_html_bytes' => strlen( $html ),
			'updated_at'          => (string) ( $row['updated_at'] ?? '' ),
		);

		if ( 'ready' !== $state ) {
			$report['fix'] = $this->remediation( $id, $state );
		}

		return $report;
	}

	/**
	 * The steps an operator should take, per failure state.
	 *
	 * Returned rather than performed: the compile only exists in the browser
	 * editor, and writing the artifact from here would leave the block tree
	 * disagreeing with what actually sends.
	 *
	 * @param int    $id    Campaign id.
	 * @param string $state Failure state.
	 * @return array<string, mixed>
	 */
	private function remediation( int $id, string $state ): array {
		$edit_url = admin_url( 'admin.php?page=mailerpress/new&edit=' . $id );

		$steps = array(
			'not_compiled'            => array(
				__( 'Open the campaign in the MailerPress email editor using the link below.', 'devxpert-mcp' ),
				__( 'Wait for the content to finish loading — the editor compiles the HTML client-side as it renders.', 'devxpert-mcp' ),
				__( 'Make any trivial change (for example click into a text block) so the editor registers the document as dirty.', 'devxpert-mcp' ),
				__( 'Save. This is the step that writes the compiled HTML; nothing else does.', 'devxpert-mcp' ),
				__( 'Re-run mailerpress/check-campaign-send-readiness for this id and confirm the state is now "ready".', 'devxpert-mcp' ),
			),
			'block_tree_in_html_slot' => array(
				__( 'Open the campaign in the MailerPress email editor using the link below.', 'devxpert-mcp' ),
				__( 'Save it. A correct save overwrites the block tree currently sitting in the compiled slot with real HTML.', 'devxpert-mcp' ),
				__( 'Re-run mailerpress/check-campaign-send-readiness and confirm the state is now "ready" rather than "block_tree_in_html_slot".', 'devxpert-mcp' ),
				__( 'If it does not change, the campaign was most likely written to by a script that stored JSON where HTML belongs — rebuild the campaign content in the editor.', 'devxpert-mcp' ),
			),
			'no_content'              => array(
				__( 'This campaign has no content at all — neither a block tree nor compiled HTML. There is nothing to recover.', 'devxpert-mcp' ),
				__( 'Open it in the editor using the link below and build (or paste) the email content.', 'devxpert-mcp' ),
				__( 'Save. That writes both the block tree and the compiled HTML together.', 'devxpert-mcp' ),
				__( 'If this campaign is obsolete, delete it instead with mailerpress/delete-campaign so it stops showing up in audits.', 'devxpert-mcp' ),
			),
		);

		return array(
			'why'      => 'no_content' === $state
				? __( 'The campaign is empty, so there is nothing for the editor to compile.', 'devxpert-mcp' )
				: __( 'The compiled HTML is produced only by the browser editor. MailerPress has no server-side renderer, so this cannot be fixed programmatically — a human has to open and save the campaign.', 'devxpert-mcp' ),
			'steps'    => $steps[ $state ] ?? array(),
			'edit_url' => $edit_url,
		);
	}
}
