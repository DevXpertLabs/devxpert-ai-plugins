<?php
/**
 * MailerPress Pro integration bootstrap.
 *
 * Owns the three lifecycle steps for the devxpert-mailerpress-pro ability
 * suite (abilities register as `mailerpress-pro/<slug>`):
 *   - `is_available()`: `class_exists( '\MailerPressPro\Core\Kernel' )` probe.
 *   - `register_category()`: delegates to the frozen `Category_Registrar`.
 *   - `register_abilities()`: instantiates the 24 always-on ability classes
 *     PLUS the 4 WooCommerce-Emails abilities nested behind
 *     `class_exists( 'WooCommerce' )` — mirror of the Elementor Free →
 *     Elementor Pro pattern in devxpert-abilities-manager.
 *
 * Registered from `Devxpert_Pro_Abilities_Bootstrap::integrations()`.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes\Abilities\MailerPressPro
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro;

use Devxpert_Pro\Includes\Abilities\Contracts\Integration_Bootstrap;

defined( 'ABSPATH' ) || exit;

final class MailerPress_Pro_Bootstrap implements Integration_Bootstrap {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function is_available(): bool {
		return MailerPress_Pro_Guard::is_available();
	}

	public function register_category(): void {
		Category_Registrar::instance()->register();
	}

	public function register_abilities(): void {
		// A. Segments (7).
		new Segments\List_Segments();
		new Segments\Get_Segments_For_Contact();
		new Segments\List_Segment_Condition_Metadata();
		new Segments\List_Segment_Products();
		new Segments\Create_Segment();
		new Segments\Update_Segment();
		new Segments\Delete_Segment();

		// B. Custom Fields (4).
		new CustomFields\List_Custom_Fields();
		new CustomFields\Create_Custom_Field();
		new CustomFields\Update_Custom_Field();
		new CustomFields\Delete_Custom_Field();

		// C. WordPress transactional emails (4).
		new WordPressEmails\List_WordPress_Email_Templates();
		new WordPressEmails\Save_WordPress_Email_Template();
		new WordPressEmails\Send_Test_WordPress_Email();
		new WordPressEmails\Delete_WordPress_Email_Template();

		// E. Webhooks curated (5).
		new Webhooks\List_Webhooks();
		new Webhooks\List_Webhook_Events();
		new Webhooks\Get_Outgoing_Webhook_Settings();
		new Webhooks\Save_Webhook();
		new Webhooks\Delete_Webhook();

		// F. Embed keys (4).
		new EmbedKeys\List_Embed_Keys();
		new EmbedKeys\Create_Embed_Key();
		new EmbedKeys\Update_Embed_Key();
		new EmbedKeys\Delete_Embed_Key();

		// D. WooCommerce transactional emails (4) — nested gate. Each
		// ability ALSO re-checks `has_woocommerce()` in `execute()` as
		// defense-in-depth for runtime deactivation between init and
		// invocation, but we skip instantiation here entirely when WC is
		// absent so operators don't see 4 mystery "unavailable" rows in
		// the Abilities tab.
		if ( MailerPress_Pro_Guard::has_woocommerce() ) {
			new WooCommerceEmails\List_WooCommerce_Email_Templates();
			new WooCommerceEmails\Save_WooCommerce_Email_Template();
			new WooCommerceEmails\Send_Test_WooCommerce_Email();
			new WooCommerceEmails\Delete_WooCommerce_Email_Template();
		}
	}
}
