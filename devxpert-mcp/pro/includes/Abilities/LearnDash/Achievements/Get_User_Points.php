<?php
/**
 * Ability: learndash/get-user-achievement-points
 *
 * A learner's achievement points total.
 *
 * Uses the add-on's own getter, which is not a simple sum: it adds manually
 * granted bonus points and subtracts points already spent buying courses.
 * Summing the award rows would report a number that disagrees with what the
 * learner sees on their profile.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Achievements
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Achievements;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_User_Points extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-user-achievement-points',
			'slug_label'     => __( 'LearnDash Get User Points', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-user-achievement-points',
			'args'           => array(
				'label'               => __( 'Get a learner\'s LearnDash achievement points', 'devxpert-pro' ),
				'description'         => __( 'Return a learner\'s achievement points total. This is not just the sum of their badges: the add-on adds any manually granted bonus points and subtracts points already spent buying courses, and this reports the same figure the learner sees. Pass the learner as a user id, login or email.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'user' ),
					'properties' => array(
						'user' => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'The learner — a user id, login or email address.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'data'    => array( 'type' => 'object' ),
					),
				),
				'meta'                => array(
					'devxpert' => array(
						'sub_group' => 'achievements',
						'tab_group' => LearnDash_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = LearnDash_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		if ( ! LearnDash_Guard::has_achievements() ) {
			return LearnDash_Guard::addon_required_envelope( 'Achievements' );
		}

		try {
			list( $user, $error ) = LearnDash_Guard::require_user( $input );
			if ( null !== $error ) {
				return $error;
			}

			$user_id = (int) $user->ID;

			if ( ! class_exists( '\\LearnDash\\Achievements\\Database' ) ) {
				return LearnDash_Guard::missing_api_envelope( 'LearnDash\\Achievements\\Database' );
			}

			return LearnDash_Guard::success(
				array(
					'user'         => LearnDash_Guard::summarize_user( $user ),
					'points'       => (int) \LearnDash\Achievements\Database::get_user_points( $user_id ),
					'bonus_points' => (int) get_user_meta( $user_id, 'learndash_achievements_extra_points', true ),
					'points_spent' => (int) get_user_meta( $user_id, 'achievements_points_used', true ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
