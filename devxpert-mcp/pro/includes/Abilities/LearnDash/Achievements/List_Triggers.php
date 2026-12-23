<?php
/**
 * Ability: learndash/list-achievement-triggers
 *
 * Lists the trigger keys an achievement can be attached to.
 *
 * Read from `Achievement::get_triggers()` at runtime rather than hardcoded:
 * the list is filterable and the add-on's own v2 trigger classes register
 * into it, so a hardcoded copy would go stale silently.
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

final class List_Triggers extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-achievement-triggers',
			'slug_label'     => __( 'LearnDash List Triggers', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-achievement-triggers',
			'args'           => array(
				'label'               => __( 'List the achievement trigger keys available on this site', 'devxpert-mcp' ),
				'description'         => __( 'List every trigger an achievement can use — the thing a learner does to earn it, such as completing a course, passing a quiz or logging in on consecutive days. Read live from the add-on because the list is extensible, so a third-party plugin\'s custom trigger appears here too. Use one of these keys as the trigger when creating an achievement with manage-achievement.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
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
			$triggers = LearnDash_Guard::achievement_triggers();

			$rows = array();
			foreach ( $triggers as $key => $label ) {
				$rows[] = array(
					'trigger' => $key,
					'label'   => $label,
				);
			}

			return LearnDash_Guard::success(
				array(
					'triggers' => $rows,
					'total'    => count( $rows ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
