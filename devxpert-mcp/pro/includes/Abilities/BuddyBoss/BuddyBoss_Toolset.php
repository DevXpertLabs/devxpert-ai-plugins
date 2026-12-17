<?php
/**
 * BuddyBoss's toolset declaration.
 *
 * Sibling of `LearnDash_Toolset` — same shape, different guard. See
 * `MailerPress_Toolset` for why an undeclared group is a tab with no MCP tool
 * behind it, which is the defect this fixes.
 *
 * The "we supply everything" shape: BuddyBoss registers no abilities of its
 * own — verified, zero `wp_register_ability()` calls anywhere in the plugin —
 * so `ability_prefixes()` is empty.
 *
 * One group, not one per component. BuddyBoss's sixteen components are one
 * product with one admin screen, and `BuddyBoss_Guard::component_active()`
 * already lets each ability decline when its component is switched off.
 * Splitting them into sixteen toolsets would multiply MCP tools — which
 * `DEC-ABILITY-GROUP-TAXONOMY` caps deliberately — to describe one plugin.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss;

use Devxpert_Abilities_Manager\Includes\Abilities\Integrations\Devxpert_Toolset_Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Groups devxpert-pro's BuddyBoss abilities into their own toolset.
 */
final class BuddyBoss_Toolset implements Devxpert_Toolset_Integration {

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function group(): string {
		return BuddyBoss_Guard::TAB_GROUP;
	}

	/**
	 * Display name.
	 *
	 * Declared rather than derived: the label rule would render `buddyboss` as
	 * "Buddyboss", losing the internal capital in a product name.
	 *
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_label(): string {
		return __( 'BuddyBoss', 'devxpert-pro' );
	}

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_description(): string {
		return __(
			'BuddyBoss community platform: read and manage members and their profile fields; post, edit and moderate activity and reactions; create and run social groups including membership, roles, invites and join requests; send and manage private messages; manage member connections; upload and organise photos, videos and documents; run forum discussions, topics and replies; handle notifications, email invites and subscriptions; and report on community engagement. Start with get-community-overview: BuddyBoss is built from sixteen independently switchable components, and an ability whose component is off will say so rather than failing obscurely. Two limits worth knowing before you plan work: BuddyBoss exposes no admin moderation queue over its API, so members can be blocked and content reported but NOT suspended or hidden site-wide; and forums can be created and edited but not deleted. Deleting a member, group, profile field, activity item or media item is permanent and must be confirmed. Narrow action=discover with sub_group: orientation, members, profiles, activity, groups, connections, messages, notifications, media, documents, attachments, forums, moderation, invites and reporting. action=execute runs one ability.',
			'devxpert-pro'
		);
	}

	/**
	 * Claims no prefixes — every ability in this group is declared by devxpert-pro.
	 *
	 * @since  0.9.14
	 * @return string[]
	 */
	public function ability_prefixes(): array {
		return array();
	}

	/**
	 * @since  0.9.14
	 * @return bool
	 */
	public function is_active(): bool {
		return BuddyBoss_Guard::is_available();
	}
}
