<?php
/**
 * Register the MailerPress Pro ability category with WordPress core's
 * Abilities API. Gated on `\MailerPressPro\Core\Kernel` being loaded so
 * the category never advertises on sites without MailerPress Pro.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPressPro
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPressPro;

defined( 'ABSPATH' ) || exit;

final class Category_Registrar {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register(): void {
		if ( ! MailerPress_Pro_Guard::is_available() ) {
			return;
		}
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			MailerPress_Pro_Guard::CATEGORY,
			array(
				'label'       => MailerPress_Pro_Guard::CATEGORY_LABEL,
				'description' => __( 'Abilities for managing MailerPress Pro: segments, custom fields, transactional-email overrides, webhooks, and embed API keys. Gated on the MailerPress Pro plugin being active.', 'devxpert-mcp' ),
			)
		);
	}
}
