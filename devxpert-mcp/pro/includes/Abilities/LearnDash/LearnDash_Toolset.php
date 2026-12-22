<?php
/**
 * LearnDash's toolset declaration.
 *
 * Sibling of `GeoDirectory_Toolset` — same shape, different guard. See
 * `MailerPress_Toolset` for why an undeclared group is a tab with no MCP tool
 * behind it, which is the defect this fixes.
 *
 * The "we supply everything" shape: LearnDash registers no abilities of its own
 * — verified, zero `wp_register_ability()` calls across LearnDash and both
 * add-ons — so `ability_prefixes()` is empty. LearnDash 5.x does ship an MCP
 * surface, but it is a browser-side bundle scoped to Elementor Angie
 * (`sfwd-lms/src/Core/Mcp/`) exposing two generic REST-proxy tools; it neither
 * registers abilities nor collides with these names.
 *
 * One group, not one per add-on. Achievements and Certificate Builder extend
 * the same LMS rather than standing alone, and `LearnDash_Guard` already probes
 * each one individually so an ability can decline when its add-on is absent.
 * Splitting them into three toolsets would multiply MCP tools — which
 * `DEC-ABILITY-GROUP-TAXONOMY` caps deliberately — to describe one product.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash;

use Devxpert_Abilities_Manager\Includes\Abilities\Integrations\Devxpert_Toolset_Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Groups devxpert-pro's LearnDash abilities into their own toolset.
 */
final class LearnDash_Toolset implements Devxpert_Toolset_Integration {

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function group(): string {
		return LearnDash_Guard::TAB_GROUP;
	}

	/**
	 * Display name.
	 *
	 * Declared rather than derived: the label rule would render `learndash` as
	 * "Learndash", losing the internal capital in a product name.
	 *
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_label(): string {
		return __( 'LearnDash', 'devxpert-mcp' );
	}

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_description(): string {
		return __(
			'LearnDash LMS: read, create, update and delete courses and the lessons, topics, quizzes and questions they are built from, and arrange those steps into a course outline; enrol and unenrol learners, inspect their access and mark their progress; manage groups, their members, their leaders and the courses assigned to them; and report on activity, quiz attempts and course-wide progress. Some abilities depend on LearnDash add-ons — Achievements for badges and points, Certificate Builder for certificate templates — and report plainly when the add-on is absent rather than failing obscurely. Deleting a course, lesson, topic, quiz, question, group, achievement or certificate template is permanent, as is resetting a learner\'s progress, so those require administrator rights and must be confirmed. Narrow action=discover with sub_group: courses, lessons, topics, quizzes, questions, structure, enrollment, progress, groups, reporting, achievements and certificates. action=execute runs one ability.',
			'devxpert-mcp'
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
		return LearnDash_Guard::is_available();
	}
}
