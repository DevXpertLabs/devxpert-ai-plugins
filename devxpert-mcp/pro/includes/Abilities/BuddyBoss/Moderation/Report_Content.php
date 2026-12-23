<?php
/**
 * Ability: buddyboss/report-content
 *
 * File a report against a piece of content.
 *
 * Reporting creates a record for human moderators to look at. It does not hide
 * the content, notify anybody automatically, or take any action on its own —
 * unless the site has configured auto-hide thresholds, in which case enough
 * reports can hide something without further review. That conditional is why the
 * ability says what reporting does rather than leaving "report this" to be read
 * as "remove this".
 *
 * The reports themselves cannot be read back. BuddyBoss registers READABLE on
 * `/moderation/report`, but as with the block list it is scoped to the current
 * user's own reports — there is no queue of what the community has reported.
 * Stated here so an agent does not go looking for one.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Moderation
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Moderation;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Report_Content extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'report-content',
			'slug_label'     => __( 'BuddyBoss Report Content', 'devxpert-mcp' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/report-content',
			'args'           => array(
				'label'               => __( 'Report a piece of content for moderation', 'devxpert-mcp' ),
				'description'         => __( 'Files a report against an activity post, comment, forum topic, reply, document or media item. Reporting records the complaint for human moderators — it does NOT hide the content or take action by itself, unless this site has auto-hide thresholds configured, in which case enough reports can hide something with no further review. To actually remove something now, use act-on-activity with spam=true or the relevant delete ability. Reports cannot be listed back: BuddyBoss scopes that route to the reporter\'s own reports and offers no community-wide queue.', 'devxpert-mcp' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'item_id', 'item_type' ),
					'properties' => array(
						'item_id'   => array(
							'type'        => 'integer',
							'description' => 'The content to report.',
						),
						'item_type' => array(
							'type'        => 'string',
							'enum'        => array( 'activity', 'activity_comment', 'groups', 'forum', 'forum_topic', 'forum_reply', 'document', 'media' ),
							'description' => 'What kind of content item_id is.',
						),
						'category'  => array(
							'type'        => 'integer',
							'description' => 'Report category id, where the site defines them.',
						),
						'note'      => array(
							'type'        => 'string',
							'description' => 'Why it is being reported.',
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
						'sub_group' => 'moderation',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'moderation' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$item_id   = (int) ( $input['item_id'] ?? 0 );
			$item_type = (string) ( $input['item_type'] ?? '' );

			if ( $item_id <= 0 || '' === $item_type ) {
				return BuddyBoss_Guard::failure(
					__( 'item_id and item_type are both required.', 'devxpert-mcp' ),
					'devxpert_missing_parameters'
				);
			}

			$params = array(
				'item_id'   => $item_id,
				'item_type' => $item_type,
			);

			$note = (string) ( $input['note'] ?? '' );
			if ( '' !== $note ) {
				$params['note'] = $note;
			}

			if ( ! empty( $input['category'] ) ) {
				$params['category_id'] = (int) $input['category'];
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'POST', 'moderation/report', $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$raw = (array) $envelope['data'];
			$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

			return BuddyBoss_Guard::success(
				array(
					'reported'      => true,
					'item_id'       => $item_id,
					'item_type'     => $item_type,
					'moderation_id' => isset( $raw['id'] ) ? (int) $raw['id'] : null,
					'hidden'        => ! empty( $raw['hide_sitewide'] ),
					// Stated because the two outcomes are indistinguishable from
					// the call site and mean very different things.
					'note'          => ! empty( $raw['hide_sitewide'] )
						? __( 'This report crossed the site\'s auto-hide threshold and the content is now hidden site-wide.', 'devxpert-mcp' )
						: __( 'The report was filed. The content is still visible — reporting records a complaint, it does not remove anything.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
