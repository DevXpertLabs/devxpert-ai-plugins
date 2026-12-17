<?php
/**
 * BuddyBoss integration bootstrap.
 *
 * Owns the three lifecycle steps for the devxpert-buddyboss ability suite
 * (abilities register as `buddyboss/<slug>`):
 *   - `is_available()`: BuddyBoss-loaded probe.
 *   - `register_category()`: delegates to the frozen `Category_Registrar`.
 *   - `register_abilities()`: instantiates the ability classes.
 *
 * Unlike the LearnDash suite, abilities are NOT gated per component at
 * registration. BuddyBoss components are toggled routinely from the admin
 * screens, and a tool list that changed shape every time an operator flipped a
 * switch would be worse than one that is stable and declines clearly. Each
 * ability calls `BuddyBoss_Guard::preflight( $component )` instead, which
 * names the component and says how to switch it on.
 *
 * Registered from `Devxpert_Pro_Abilities_Bootstrap::integrations()`.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Abilities\BuddyBoss
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss;

use Devxpert_Pro\Includes\Abilities\Contracts\Integration_Bootstrap;

defined( 'ABSPATH' ) || exit;

final class BuddyBoss_Bootstrap implements Integration_Bootstrap {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function is_available(): bool {
		return BuddyBoss_Guard::is_available();
	}

	public function register_category(): void {
		Category_Registrar::instance()->register();
	}

	public function register_abilities(): void {
		// L0 — orientation. Always first: it reports which components are on,
		// which gates every other ability on this list.
		new Orientation\Get_Community_Overview();
		new Reporting\Get_Community_Report();
		new Reporting\Search_Community();
		new Reporting\Get_Account_Settings();

		// L1 — id resolvers. Every write in this suite takes ids these produce,
		// so they land before anything that consumes them.
		new Members\List_Members();
		new Members\List_Community_Taxonomies();
		new Profiles\List_Profile_Fields();
		new Groups\List_Groups();
		new Groups\List_Group_Members();
		new Forums\List_Forums();
		new Activity\List_Activity();
		new Forums\List_Topics();
		new Media\List_Media();
		new Moderation\List_Blocked_Members();
		new Messages\List_Threads();
		new Notifications\List_Notifications();

		// L2 — single-entity reads. Also what the destructive guardrails call
		// for their server-side confirm lookup, so these gate the delete tier.
		new Members\Get_Member();
		new Groups\Get_Group();
		new Activity\Get_Activity();
		new Forums\Get_Topic();
		new Messages\Get_Thread();
		new Media\Get_Media();

		// L3 — non-destructive writes.
		new Groups\Manage_Group();
		new Groups\Manage_Group_Settings();
		new Groups\Manage_Group_Membership();
		new Groups\Manage_Group_Invites();
		new Groups\Manage_Membership_Requests();
		new Moderation\Manage_Block();
		new Moderation\Report_Content();
		new Invites\Manage_Invites();
		new Invites\Manage_Subscriptions();
		new Media\Manage_Media();
		new Media\Manage_Album();
		new Documents\Manage_Document();
		new Documents\Manage_Folder();
		new Attachments\Manage_Avatar();
		new Members\Manage_Member();
		new Connections\Manage_Connection();
		new Messages\Send_Message();
		new Messages\Manage_Thread();
		new Messages\Search_Recipients();
		new Notifications\Manage_Notification();
		new Profiles\Manage_Profile_Field();
		new Profiles\Manage_Profile_Data();
		new Activity\Manage_Activity();
		new Activity\Manage_Activity_Comment();
		new Activity\Act_On_Activity();
		new Activity\Manage_Reactions();
		new Forums\Manage_Forum();
		new Forums\Manage_Topic();
		new Forums\Act_On_Topic();
		new Forums\Manage_Reply();

		// L4 — destructive. Each gates on a confirmation matched server-side
		// against the live record.
		new Media\Delete_Media();
		new Messages\Delete_Thread();
		new Members\Delete_Member();
		new Profiles\Delete_Profile_Field();
		new Profiles\Delete_Profile_Field_Group();
		new Activity\Delete_Activity();
		new Groups\Delete_Group();
		new Forums\Restructure_Topic();
	}
}
