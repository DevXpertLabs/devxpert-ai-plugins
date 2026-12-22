<?php
/**
 * Ability: mailerpress/get-campaign-send-html
 *
 * Returns the exact HTML a campaign would send right now — the compiled
 * artifact, not the editable block tree.
 *
 * These are two entirely separate things in MailerPress and it is the source
 * of a whole class of silent failure. The editable content lives in the
 * `content_html` column as a JSON block tree; the thing that actually gets
 * mailed lives in a `wp_options` row keyed `mailerpress_batch_{id}_html`,
 * written only by the browser editor. Nothing in the admin UI shows you the
 * second one, and no REST route exposes it, so a campaign can look correct in
 * the editor while shipping something else entirely.
 *
 * `mailerpress/get-campaign` returns the block tree. This returns the artifact.
 *
 * Read-only by design: MailerPress's own storage class has no getter, so this
 * reads the option directly through the plugin's key helper.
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

final class Get_Campaign_Send_Html extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'get-campaign-send-html',
			'slug_label'     => __( 'Get a MailerPress campaign\'s compiled send HTML', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/get-campaign-send-html',
			'args'           => array(
				'label'               => __( 'Get a MailerPress campaign\'s compiled send HTML', 'devxpert-mcp' ),
				'description'         => __( 'Returns the exact HTML this campaign would send right now — the compiled artifact, not the block-tree JSON that get-campaign returns. The two are stored separately and can disagree: the block tree is what the editor shows, the compiled HTML is what recipients receive. Use this to verify a campaign is actually current before trusting it, especially after any programmatic edit.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Campaign id.',
						),
						'include_html' => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Set false to get only the metadata (length, presence, sanity checks) without the HTML body, which can be large.',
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
					'message'    => __( 'A positive campaign id is required.', 'devxpert-mcp' ),
					'error_code' => 'invalid_campaign_id',
				);
			}

			$key  = self::option_key( $id );
			$html = get_option( $key, '' );
			$html = is_string( $html ) ? $html : '';

			$trimmed = trim( $html );
			$present = '' !== $trimmed;

			// MailerPress's own send path applies exactly this check and
			// discards the value if it matches: a payload starting with `{` is
			// a JSON block tree that was stored in the compiled slot by
			// mistake, and mailing it would send raw JSON to recipients.
			$looks_like_block_tree = $present && str_starts_with( $trimmed, '{' );

			$data = array(
				'campaign_id'           => $id,
				'option_key'            => $key,
				'has_compiled_html'     => $present && ! $looks_like_block_tree,
				'length'                => strlen( $html ),
				'looks_like_block_tree' => $looks_like_block_tree,
			);

			if ( ! $present ) {
				$data['verdict'] = __( 'No compiled HTML exists for this campaign. It has never been saved in the visual editor, so sending it now would fail.', 'devxpert-mcp' );
			} elseif ( $looks_like_block_tree ) {
				$data['verdict'] = __( 'The compiled slot contains a JSON block tree rather than HTML. MailerPress discards this at send time and the campaign will fail to send.', 'devxpert-mcp' );
			} else {
				$data['verdict'] = __( 'Compiled HTML is present.', 'devxpert-mcp' );
			}

			if ( false !== ( $input['include_html'] ?? true ) ) {
				$data['html'] = $html;
			}

			return array(
				'success' => true,
				'data'    => $data,
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}

	/**
	 * Build the compiled-HTML option key.
	 *
	 * MailerPress ships `CampaignHtmlOptionStorage::getOptionKey()` but uses it
	 * in only one place — every other reader hardcodes the concatenation. The
	 * helper is preferred here when present so a future rename follows through,
	 * with the literal retained as the fallback since that is what the send
	 * path itself relies on.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string
	 */
	public static function option_key( int $campaign_id ): string {
		$storage = '\\MailerPress\\Services\\CampaignHtmlOptionStorage';
		if ( class_exists( $storage ) && method_exists( $storage, 'getOptionKey' ) ) {
			return (string) $storage::getOptionKey( $campaign_id );
		}
		return 'mailerpress_batch_' . $campaign_id . '_html';
	}
}
