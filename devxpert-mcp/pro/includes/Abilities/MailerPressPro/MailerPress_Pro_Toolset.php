<?php
/**
 * MailerPress Pro's toolset declaration.
 *
 * Sibling of `MailerPress_Toolset` — same shape, different guard. Kept a separate toolset rather than
 * folded into MailerPress because the two are separate products with separate activation states: a
 * site can run MailerPress without Pro, and merging them would advertise 28 abilities that would then
 * decline every call.
 *
 * The group keys stay distinct for a mechanical reason too. Prefix matching takes the segment before
 * the first `/`, so `mailerpress-pro/list-segments` is NOT matched by the `mailerpress` prefix — the
 * two namespaces never collide, and the split costs nothing.
 *
 * The "we supply everything" shape: MailerPress Pro registers no abilities of its own — verified, zero
 * `wp_register_ability()` calls in the plugin — so `ability_prefixes()` is empty. See
 * `MailerPress_Toolset` for why claiming an unused prefix is the wrong default.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro;

use Devxpert_Abilities_Manager\Includes\Abilities\Integrations\Devxpert_Toolset_Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Groups devxpert-pro's MailerPress Pro abilities into their own toolset.
 */
final class MailerPress_Pro_Toolset implements Devxpert_Toolset_Integration {

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function group(): string {
		return MailerPress_Pro_Guard::TAB_GROUP;
	}

	/**
	 * Display name.
	 *
	 * Declared rather than derived: the label rule would render `mailerpress-pro` as
	 * "Mailerpress Pro", losing the internal capital in a product name.
	 *
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_label(): string {
		return __( 'MailerPress Pro', 'devxpert-mcp' );
	}

	/**
	 * @since  0.9.14
	 * @return string
	 */
	public function toolset_description(): string {
		return __(
			'MailerPress Pro add-on features, separate from the MailerPress toolset and available only where the Pro plugin is active: dynamic contact segments and the condition metadata behind them, custom contact fields, embeddable signup-form keys, outgoing webhooks and their event catalogue, and override templates for WordPress system emails and WooCommerce order emails, each of which can be sent as a test. Sending a test email and deleting a segment, field, key, webhook or template are real side effects, so every ability requires administrator rights and the destructive ones must be confirmed. Narrow action=discover with sub_group: segments, custom-fields, embed-keys, webhooks, wp-emails and wc-emails. action=execute runs one ability.',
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
		return MailerPress_Pro_Guard::is_available();
	}
}
