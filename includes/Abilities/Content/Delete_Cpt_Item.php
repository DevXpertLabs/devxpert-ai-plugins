<?php
/**
 * Absorbed ability class scaffolded from devxpert-core-abilities (Feature 046).
 *
 * @license    GPL-2.0-or-later
 * @package    Devxpert_Abilities_Manager
 * @subpackage Includes\Abilities\Content
 * @since      0.1.0
 */

namespace Devxpert_Abilities_Manager\Includes\Abilities\Content;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Abilities_Manager\Includes\Abilities\Utilities\Protected_Post_Types;

defined( 'ABSPATH' ) || exit;

/**
 * Delete_Cpt_Item ability class (absorbed).
 */
class Delete_Cpt_Item extends Ability_Definition {

	/**
	 * Full ability spec for wp_register_ability().
	 *
	 * @return array
	 */
	protected function ability(): array {
		return array(
			'name' => 'content/delete-cpt-item',
			'args' => array(
				'label'               => __( 'Delete CPT Item', 'devxpert-abilities-manager' ),
				'description'         => __( 'Delete a custom post type record. Defaults to trash; pass force=true to delete permanently.', 'devxpert-abilities-manager' ),
				'category'            => 'devxpert-content',
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_type' => array( 'type' => 'string' ),
						'allow_protected_post_type' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'Write anyway when the post type belongs to a plugin that keeps derived data elsewhere. The response states what was bypassed.', 'devxpert-abilities-manager' ),
						),
						'id'        => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'force'     => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
					'required'             => array( 'post_type', 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'blocked_reason' => array( 'type' => 'string' ),
						'post_type'      => array( 'type' => 'string' ),
						'use_instead'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'writes'         => array( 'type' => 'string' ),
						'warnings'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'success' => array( 'type' => 'boolean' ),
						'id'      => array( 'type' => 'integer' ),
						'force'   => array( 'type' => 'boolean' ),
						'message' => array( 'type' => 'string' ),
					),
					'required'             => array( 'success' ),
					'additionalProperties' => false,
				),
				'meta'                => array(
					'devxpert'     => array(
						'tab_group'       => 'content',
						'sub_group'       => 'cpt',
						'sub_group_label' => __( 'Custom Post Types', 'devxpert-abilities-manager' ),
					),
					'show_in_rest' => true,
					'mcp'          => array(
						'public' => false,
						'type'   => 'tool',
					),
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			),
		);
	}

	/**
	 * Execute the ability.
	 *
	 * @param array $input Ability input payload.
	 * @return array
	 */
	public function execute( array $input = array() ): array {
		$post_type = sanitize_key( (string) ( $input['post_type'] ?? '' ) );

		/*
		 * Feature 120 — refuse before the post lookup, deliberately. For an HPOS order `get_post()`
		 * misses and the caller is told "Item not found for the given post_type", which is both
		 * wrong and unhelpful: the order exists, just not here.
		 */
		$assessment = Protected_Post_Types::assess( $post_type, false );

		if ( $assessment['blocked'] && empty( $input['allow_protected_post_type'] ) ) {
			return Protected_Post_Types::refusal( $assessment['verdict'] );
		}

		$warnings = Protected_Post_Types::warnings_for( $assessment['verdict'] );
		$id        = (int) ( $input['id'] ?? 0 );
		$force     = ! empty( $input['force'] );

		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || $post->post_type !== $post_type ) {
			return array(
				'success' => false,
				'message' => __( 'Item not found for the given post_type.', 'devxpert-abilities-manager' ),
			);
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return array(
				'success' => false,
				'message' => __( 'You do not have permission to delete this item.', 'devxpert-abilities-manager' ),
			);
		}

		$result = $force ? wp_delete_post( $id, true ) : wp_trash_post( $id );
		if ( ! $result ) {
			return array(
				'success' => false,
				'message' => __( 'Could not delete the item.', 'devxpert-abilities-manager' ),
			);
		}

		return array(
			'success' => true,
			'warnings' => $warnings,
			'id'      => $id,
			'force'   => $force,
			/* translators: 1: post type, 2: ID */
			'message' => sprintf( __( 'Deleted %1$s #%2$d.', 'devxpert-abilities-manager' ), $post_type, $id ),
		);
	}
}
