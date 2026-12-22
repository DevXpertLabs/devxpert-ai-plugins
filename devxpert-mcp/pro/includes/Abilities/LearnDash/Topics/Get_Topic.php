<?php
/**
 * Ability: learndash/get-topic
 *
 * Returns one topic's post fields plus its full LearnDash settings blob.
 *
 * Settings are read through `learndash_get_setting()` rather than the raw
 * `_sfwd-*` post meta, because that helper strips the per-type key prefix and
 * is the same accessor manage-topic writes through. Reading and writing via
 * different paths is how settings drift.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Topics
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Topics;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Topic extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-topic',
			'slug_label'     => __( 'LearnDash Get Topic', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-topic',
			'args'           => array(
				'label'               => __( 'Get one LearnDash topic', 'devxpert-mcp' ),
				'description'         => __( 'Fetch a single topic by id: its post fields and its full LearnDash settings (assignment upload rules, video progression, forced timer). Use get-course-structure to see which lesson it sits under.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'topic_id' ),
					'properties' => array(
						'topic_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The topic post id. See list-topics.',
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
						'sub_group' => 'topics',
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

		try {
			$post_id = (int) ( $input['topic_id'] ?? 0 );
			$post    = LearnDash_Guard::resolve_post( $post_id, 'topic' );

			if ( null === $post ) {
				return LearnDash_Guard::not_found_envelope( 'topic', $post_id );
			}

			return LearnDash_Guard::success(
				array(
					'topic'    => LearnDash_Guard::summarize_post( $post ),
					'content'  => (string) $post->post_content,
					'settings' => LearnDash_Guard::settings_of( $post ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
