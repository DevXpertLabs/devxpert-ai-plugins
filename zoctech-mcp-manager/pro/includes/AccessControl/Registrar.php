<?php
/**
 * Provider registrar for the 10 access-control providers absorbed from
 * the retired user-access-pro plugin into zoctech-pro.
 *
 * Consumed by the filter registered in `Main::load_hooks()`, which
 * hooks the GLOBAL `wpb_access_control_register_providers` filter (see
 * wpb-access-control v3.0.0+). Providers appear in every consumer's
 * "Who can access" dropdown automatically. The Freemius premium gate
 * and mcp-manager `AbstractProvider` guard live at the call site, not
 * here — keep this class a pure value producer.
 *
 * @package Zoctech_Pro\Includes\AccessControl
 * @since   0.9.0
 */

namespace Zoctech_Pro\Includes\AccessControl;

defined( 'ABSPATH' ) || exit;

use Zoctech_Pro\Includes\AccessControl\Providers\BuddyBossProfileType;
use Zoctech_Pro\Includes\AccessControl\Providers\LearnDashGroup;
use Zoctech_Pro\Includes\AccessControl\Providers\LifterLmsMembership;
use Zoctech_Pro\Includes\AccessControl\Providers\MemberPress;
use Zoctech_Pro\Includes\AccessControl\Providers\Memberium;
use Zoctech_Pro\Includes\AccessControl\Providers\PaidMembershipsPro;
use Zoctech_Pro\Includes\AccessControl\Providers\RestrictContentPro;
use Zoctech_Pro\Includes\AccessControl\Providers\S2Member;
use Zoctech_Pro\Includes\AccessControl\Providers\WishlistMember;
use Zoctech_Pro\Includes\AccessControl\Providers\WooCommerceMembership;

final class Registrar {

	/**
	 * Append this plugin's 10 providers to whatever the base library +
	 * any earlier-priority add-ons have already registered.
	 *
	 * @param array<int, mixed> $providers Providers registered so far.
	 * @return array<int, mixed>
	 */
	public static function register( $providers ): array {
		if ( ! is_array( $providers ) ) {
			$providers = array();
		}

		$providers[] = new BuddyBossProfileType();
		$providers[] = new MemberPress();
		$providers[] = new LearnDashGroup();
		$providers[] = new LifterLmsMembership();
		$providers[] = new PaidMembershipsPro();
		$providers[] = new RestrictContentPro();
		$providers[] = new WooCommerceMembership();
		$providers[] = new S2Member();
		$providers[] = new WishlistMember();
		$providers[] = new Memberium();

		return $providers;
	}
}
