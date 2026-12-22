<?php
/**
 * Ability: learndash/get-achievement
 *
 * Returns one achievement definition in full, including its scope keys.
 *
 * The scope keys are worth seeing before any edit: they are how the add-on
 * decides whether a trigger applies, and a stale one is the usual reason an
 * achievement never fires.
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

final class Get_Achievement extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-achievement',
			'slug_label'     => __( 'LearnDash Get Achievement', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-achievement',
			'args'           => array(
				'label'               => __( 'Get one LearnDash achievement', 'devxpert-mcp' ),
				'description'         => __( 'Fetch a single achievement definition: its trigger, points, occurrence limit, badge image, popup message, the five scope keys that decide when it applies, and how many times it has been awarded. A scope key of "all" is a wildcard and an empty one means not applicable to this trigger.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'achievement_id' ),
					'properties' => array(
						'achievement_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The achievement post id. See list-achievements.',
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
			$id   = (int) ( $input['achievement_id'] ?? 0 );
			$post = get_post( $id );

			if ( ! $post instanceof \WP_Post || LearnDash_Guard::ACHIEVEMENT_POST_TYPE !== $post->post_type ) {
				return LearnDash_Guard::not_found_envelope( 'achievement', $id );
			}

			return LearnDash_Guard::success(
				array(
					'achievement' => LearnDash_Guard::summarize_achievement( $post ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
