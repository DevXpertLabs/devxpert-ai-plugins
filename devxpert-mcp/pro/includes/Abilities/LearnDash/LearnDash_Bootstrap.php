<?php
/**
 * LearnDash integration bootstrap.
 *
 * Owns the three lifecycle steps for the devxpert-learndash ability suite
 * (abilities register as `learndash/<slug>`):
 *   - `is_available()`: LearnDash-loaded probe.
 *   - `register_category()`: delegates to the frozen `Category_Registrar`.
 *   - `register_abilities()`: instantiates the ability classes.
 *
 * Add-on-specific abilities are gated inside `register_abilities()` on their
 * own probes (Achievements, Certificate Builder) — the nested-gate pattern
 * established for WooCommerce-Emails inside MailerPress Pro and reused for
 * GeoDirectory's Location Manager and Pricing tranches (A11). One integration
 * bootstrap, several conditional tranches, so a site running LearnDash alone
 * never sees an ability it cannot run.
 *
 * Registered from `Devxpert_Pro_Abilities_Bootstrap::integrations()`.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Abilities\LearnDash
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash;

use Devxpert_Pro\Includes\Abilities\Contracts\Integration_Bootstrap;

defined( 'ABSPATH' ) || exit;

final class LearnDash_Bootstrap implements Integration_Bootstrap {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function is_available(): bool {
		return LearnDash_Guard::is_available();
	}

	public function register_category(): void {
		Category_Registrar::instance()->register();
	}

	public function register_abilities(): void {
		// Tier 1 — course reads and orientation.
		new Courses\List_Courses();
		new Courses\Get_Course();
		new Structure\Get_Course_Structure();

		// Tier 2 — course writes.
		new Courses\Manage_Course();
		new Courses\Delete_Course();

		// Tier 2 — outline writes. Separate from course writes because these
		// operate on the materialized `ld_course_steps` tree rather than on the
		// course post, and get their ids from get-course-structure.
		new Structure\Attach_Step();
		new Structure\Detach_Step();
		new Structure\Reorder_Steps();

		// Tier 3 — the content types a course is built from. Each is a plain
		// CPT plus a settings blob, so they share the guard's manage/delete
		// flows and differ only in schema and prose.
		new Lessons\List_Lessons();
		new Lessons\Get_Lesson();
		new Lessons\Manage_Lesson();
		new Lessons\Delete_Lesson();

		new Topics\List_Topics();
		new Topics\Get_Topic();
		new Topics\Manage_Topic();
		new Topics\Delete_Topic();

		new Quizzes\List_Quizzes();
		new Quizzes\Get_Quiz();
		new Quizzes\Manage_Quiz();
		new Quizzes\Delete_Quiz();

		// Tier 3 — questions. The odd one out: dual-stored as a post AND a
		// ProQuiz row, so the writes dispatch through LearnDash's own V2
		// controller rather than reimplementing that seven-step invariant.
		new Questions\List_Questions();
		new Questions\Get_Question();
		new Questions\Manage_Question();
		new Questions\Delete_Question();

		// Tier 4 — who can reach a course. Enrolment writes go through the
		// `Product` model so courses and groups behave identically and the
		// documented enrol/unenrol filters fire.
		new Enrollment\List_Course_Users();
		new Enrollment\List_User_Courses();
		new Enrollment\Get_Access_Info();
		new Enrollment\Enroll_User();
		new Enrollment\Unenroll_User();
		new Enrollment\Set_Enrollment_Date();

		// Tier 4 — how far they got. `force-complete-step` is a separate
		// ability rather than a flag on `mark-step-complete` so that bypassing
		// LearnDash's requirements is visible in the tool list.
		new Progress\Get_User_Progress();
		new Progress\Mark_Step_Complete();
		new Progress\Force_Complete_Step();
		new Progress\Reset_User_Progress();

		// Tier 5 — groups. Membership loops a per-user function; leaders and
		// group-courses have only whole-list setters upstream, so those two
		// read-merge-write through the guard's `merge_ids()`.
		new Groups\List_Groups();
		new Groups\Get_Group();
		new Groups\Manage_Group();
		new Groups\Delete_Group();
		new Groups\List_Group_Members();
		new Groups\Manage_Group_Membership();
		new Groups\List_Group_Leaders();
		new Groups\Manage_Group_Leaders();
		new Groups\Manage_Group_Courses();

		// Tier 6 — reporting, all read-only.
		new Reporting\Query_Activity();
		new Reporting\Course_Progress_Report();
		new Reporting\List_Quiz_Attempts();
		new Reporting\Get_Quiz_Statistics();

		// Tier 7 — add-on-gated tranches (A11 nested-gate pattern). A site
		// running LearnDash alone never sees an ability it cannot run.
		//
		// These gate on the *_plugin() probes, which test the add-on's constant
		// only. The class-level probes cannot be used here: Achievements boots
		// inside `learndash_init`, which LearnDash fires on `init @ 1`, while
		// this runs on `plugins_loaded @ 20` — so a class check is always false
		// at this point and the whole tranche silently fails to register. Each
		// ability still re-checks the class-level probe at execute time, which
		// is where the WP-CLI case and mid-request deactivation matter.
		if ( LearnDash_Guard::has_achievements_plugin() ) {
			new Achievements\List_Achievements();
			new Achievements\Get_Achievement();
			new Achievements\List_Triggers();
			new Achievements\List_User_Achievements();
			new Achievements\Get_User_Points();
			new Achievements\Manage_Achievement();
			new Achievements\Delete_Achievement();
			new Achievements\Award_Achievement();
			new Achievements\Revoke_Achievement();
		}

		if ( LearnDash_Guard::has_notifications_plugin() ) {
			new Notifications\List_Notifications();
			new Notifications\Get_Notification();
			new Notifications\List_Notification_Triggers();
			new Notifications\Manage_Notification();
			new Notifications\Delete_Notification();
		}

		// WooCommerce Integration also needs WooCommerce itself; the execute-time
		// probe checks for both, and the tranche is inert without either.
		if ( LearnDash_Guard::has_woocommerce_integration_plugin() ) {
			new WooCommerce\List_Course_Products();
			new WooCommerce\Manage_Product_Courses();
		}

		// Elementor also needs Elementor itself; the widget classes extend its
		// Widget_Base and cannot load without it.
		if ( LearnDash_Guard::has_elementor_plugin() ) {
			new Elementor\List_Elementor_Widgets();
			new Elementor\Get_Elementor_Widget_Schema();
		}

		if ( LearnDash_Guard::has_integrity_plugin() ) {
			new Integrity\Get_Integrity_Settings();
			new Integrity\Update_Integrity_Settings();
		}

		if ( LearnDash_Guard::has_certificate_builder_plugin() ) {
			new Certificates\List_Certificate_Templates();
			new Certificates\Get_Certificate_Template();
			new Certificates\List_Certificate_Fonts();
			new Certificates\Get_User_Certificate_Links();
			new Certificates\Manage_Certificate_Template();
			new Certificates\Convert_To_Builder();
			new Certificates\Delete_Certificate_Template();
		}
	}
}
