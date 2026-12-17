<?php
/**
 * MailerPress's toolset declaration.
 *
 * Without one of these the 89 MailerPress abilities still reach the admin table — the abilities
 * manager derives its group map from whatever `meta.devxpert.tab_group` values it finds — but they
 * reach no MCP client: `Devxpert_Core_Abilities_Bootstrap::register_integration_toolsets()` builds one
 * dispatcher per *declared* integration, not per derived group, so an undeclared group is a tab with
 * no `toolset/*` tool behind it. That is the whole defect this class fixes.
 *
 * The "we supply everything" shape: MailerPress registers no abilities of its own — verified, zero
 * `wp_register_ability()` calls in the plugin — so every ability in this group is one of ours and
 * already carries `meta.devxpert.tab_group` from `MailerPress_Guard::TAB_GROUP`. Nothing needs
 * tagging, which is why `ability_prefixes()` is empty: claiming the `mailerpress` prefix would capture
 * any ability MailerPress might add later and file it under our label without anyone deciding to.
 *
 * Every value is read from `MailerPress_Guard` rather than restated, so the group key cannot drift
 * from the one the 89 abilities actually declare.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress;

use Devxpert_Abilities_Manager\Includes\Abilities\Integrations\Devxpert_Toolset_Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Groups devxpert-pro's MailerPress abilities into their own toolset.
 */
final class MailerPress_Toolset implements Devxpert_Toolset_Integration {

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function group(): string {
		return MailerPress_Guard::TAB_GROUP;
	}

	/**
	 * Display name.
	 *
	 * Declared rather than derived: the label rule title-cases the group key, which would render
	 * `mailerpress` as "Mailerpress" and lose the internal capital in a product name.
	 *
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_label(): string {
		return __( 'MailerPress', 'devxpert-pro' );
	}

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_description(): string {
		return __(
			'MailerPress email marketing: manage contacts and the lists, tags and custom fields that organise them; build, schedule, send and monitor campaigns, including batch sending, test and confirmation emails, and per-contact previews; author reusable email templates; build automation workflows and inspect their triggers, conditions, steps, A/B results and failed jobs; read dashboard and campaign analytics such as opens, clicks and unsubscribes; and import or export contacts. Several abilities send real email or delete records permanently, so they require administrator rights and the destructive ones must be confirmed. Narrow action=discover with sub_group: contacts, lists, tags, campaigns, templates, workflows, media, dashboard and settings. action=execute runs one ability.',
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
		return MailerPress_Guard::is_available();
	}
}
