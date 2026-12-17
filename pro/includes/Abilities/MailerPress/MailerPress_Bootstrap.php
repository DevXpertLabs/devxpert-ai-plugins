<?php
/**
 * MailerPress integration bootstrap.
 *
 * Owns the three lifecycle steps for the devxpert-mailerpress ability
 * suite (abilities register as `mailerpress/<slug>`):
 *   - `is_available()`: `class_exists( '\MailerPress\Core\Kernel' )` probe.
 *   - `register_category()`: delegates to the frozen `Category_Registrar`.
 *   - `register_abilities()`: instantiates the 15 ability classes.
 *
 * Registered from `Devxpert_Pro_Abilities_Bootstrap::integrations()`.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Abilities\MailerPress
 * @since      0.10.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress;

use Devxpert_Pro\Includes\Abilities\Contracts\Integration_Bootstrap;

defined( 'ABSPATH' ) || exit;

final class MailerPress_Bootstrap implements Integration_Bootstrap {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function is_available(): bool {
		return MailerPress_Guard::is_available();
	}

	public function register_category(): void {
		Category_Registrar::instance()->register();
	}

	public function register_abilities(): void {
		// Tier 1 — read-only.
		new Contacts\List_Contacts();
		new Contacts\Get_Contact_By_Email();
		new Campaigns\List_Campaigns();
		new Campaigns\Get_Campaign();
		new Campaigns\Get_Campaign_Stats();
		new Lists\List_Lists();
		new Tags\List_Tags(); // Feature 016 PR-A — was missing schema discovery.

		// Tier 2 — single-entity writes.
		new Contacts\Create_Contact();
		new Contacts\Update_Contact();
		new Contacts\Add_Contact_Note();
		new Lists\Create_List();
		new Tags\Create_Tag();
		new Campaigns\Create_Campaign(); // Feature 016 PR-A — user-flagged gap.
		new Lists\Rename_List();         // Feature 016 PR-A — Lists CRUD symmetry.
		new Lists\Set_Default_List();    // Feature 016 PR-A — Lists CRUD symmetry.
		new Tags\Rename_Tag();           // Feature 016 PR-A — Tags CRUD symmetry.

		// Tier 3 — bulk / destructive (with `confirm_*` guardrails).
		new Contacts\Bulk_Update_Contacts();
		new Contacts\Delete_Contact();
		new Campaigns\Delete_Campaign();
		new Campaigns\Rename_Campaign();
		new Lists\Delete_List(); // Feature 016 PR-A — confirm_name guardrail.
		new Tags\Delete_Tag();   // Feature 016 PR-A — confirm_name guardrail.

		// Feature 016 PR-B — full campaign lifecycle (20 abilities).
		// Grouped by role rather than tier to keep the domain cohesive:
		// writes (7), reads (10), batch controls (3).
		//
		// Writes.
		new Campaigns\Update_Campaign();
		new Campaigns\Update_Campaign_Settings();
		new Campaigns\Save_Campaign_Content();
		new Campaigns\Update_Campaign_Status();
		new Campaigns\Format_Campaign_Html();

		// Compiled send-HTML surface. MailerPress stores the artifact that is
		// actually mailed in a wp_options row, separate from the editable block
		// tree, and exposes it nowhere — which is how stale content ships
		// unnoticed. There is no PHP renderer, so a server-side recompile is
		// impossible. These READ and AUDIT it; fixing it is a human step in the
		// editor, and check-campaign-send-readiness returns those instructions
		// rather than writing the artifact behind the editor's back.
		new Campaigns\Get_Campaign_Send_Html();
		new Campaigns\Check_Campaign_Send_Readiness();
		new Campaigns\Prune_Email_Logs();
		new Campaigns\Preview_Campaign_For_Contact();
		new Campaigns\Send_Test_Email(); // External side-effect: actually sends test emails.
		// Reads.
		new Campaigns\Get_Campaign_Logs();
		new Campaigns\Get_Campaign_Email_Logs();
		new Campaigns\Count_Campaign_Audience();
		new Campaigns\Get_Campaign_Batches();
		new Campaigns\Get_Batch_Chunks();
		new Campaigns\Get_Campaign_Status_Summary();
		new Campaigns\List_Campaign_Opened_Contacts();
		new Campaigns\List_Campaign_Clicked_Contacts();
		new Campaigns\List_Campaign_Unsubscribed_Contacts();
		new Campaigns\List_Sent_Campaigns();
		// Batch controls.
		new Campaigns\Create_Campaign_Batch();
		new Campaigns\Pause_Campaign_Batch();
		new Campaigns\Resume_Campaign_Batch();

		// Feature 016 PR-C — Contacts, Templates, Media (19 abilities).
		// Contacts (12).
		new Contacts\Import_Contacts();
		new Contacts\Track_Import_Progress();
		new Contacts\Retry_Import_Batch();
		new Contacts\Export_Contacts();
		new Contacts\Get_Contact_Activity();
		new Contacts\Get_Contact_Campaign_History();
		new Contacts\Get_Contact_Stats();
		new Contacts\List_Free_Custom_Fields();
		new Contacts\Create_Free_Custom_Field();
		new Contacts\Check_Email_Validity();
		new Contacts\Send_Confirmation_Email();
		new Contacts\Bulk_Delete_Contacts();
		// Templates (6).
		new Templates\List_Templates();
		new Templates\Get_Template();
		new Templates\Create_Template();
		new Templates\Update_Template();
		new Templates\Save_Template_Content();
		new Templates\Delete_Template();
		// Media (1).
		new Media\Upload_Campaign_Image();

		// Feature 016 PR-D — Dashboard (5) + consolidated Settings (3) = 8 abilities.
		// Dashboard reads.
		new Dashboard\Get_Dashboard_Campaigns();
		new Dashboard\Get_Dashboard_Contacts();
		new Dashboard\Get_Dashboard_Email_Performance();
		new Dashboard\Get_Dashboard_Recent_Campaigns();
		new Dashboard\Get_Dashboard_Contact_Growth();
		// Consolidated settings (3 omnibus abilities, 12 endpoints).
		new Settings\Manage_Settings();
		new Settings\Manage_Api_Keys();
		new Settings\Send_Raw_Email(); // External side-effect: actually sends emails.

		// Feature 017 PR-A — Workflow reads (9).
		// Composition metadata (agents call these before building workflows).
		new Workflows\List_Workflow_Triggers();
		new Workflows\List_Workflow_Actions();
		new Workflows\List_Workflow_Conditions();
		// Workflow CRUD reads.
		new Workflows\List_Workflows();
		new Workflows\Get_Workflow();
		// Per-workflow analytics.
		new Workflows\Get_Workflow_Stats();
		new Workflows\Get_Workflow_Logs();
		new Workflows\Get_Workflow_Ab_Test_Results();
		// Cross-workflow operational read.
		new Workflows\List_Failed_Workflow_Jobs();

		// Feature 017 PR-C — Workflow writes (6).
		// Single-entity writes.
		new Workflows\Create_Workflow();
		new Workflows\Update_Workflow();
		new Workflows\Update_Workflow_Step(); // Scoped single-node edit; preserves in-flight jobs.
		new Workflows\Find_Workflows_Using(); // Tag/list -> automation dependency lookup.
		new Workflows\Update_Workflow_Status(); // Bulk status flip (activate/deactivate).
		// Operational side-effect.
		new Workflows\Retry_Failed_Workflow_Jobs();
		// Destructive (with `confirm_*` guardrails).
		new Workflows\Delete_Workflow();       // confirm_name guardrail.
		new Workflows\Delete_All_Workflows();  // confirm_count + confirm_phrase double guardrail.
	}
}
