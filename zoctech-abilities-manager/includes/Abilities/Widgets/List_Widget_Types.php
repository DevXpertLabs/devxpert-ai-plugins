<?php
/**
 * Feature 111 — List Widget Types.
 *
 * @license    GPL-2.0-or-later
 * @package    Zoctech_Abilities_Manager
 * @subpackage Includes\Abilities\Widgets
 * @since      0.0.34
 */

namespace Zoctech_Abilities_Manager\Includes\Abilities\Widgets;

use Zoctech_Abilities_Manager\Includes\Abilities\Utilities\Widget_Repository;
use Zoctech_Abilities_Manager\Includes\Modules\Library\Ability_Definition;

defined( 'ABSPATH' ) || exit;

/**
 * widgets/list-widget-types — List Widget Types.
 */
class List_Widget_Types extends Ability_Definition {

	/**
	 * Full ability spec for wp_register_ability().
	 *
	 * @return array
	 */
	protected function ability(): array {
		return array(
			'name' => 'widgets/list-widget-types',
			'args' => array(
				'label'               => __( 'List Widget Types', 'zoctech-abilities-manager' ),
				'description'         => __( 'Every widget type registered on this site, with how many instances of each already exist. Use this to find the id_base needed to add a widget.', 'zoctech-abilities-manager' ),
				'category'            => 'zoctech-widgets',
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'edit_theme_options' );
				},
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
					),
					'required'             => array(  ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'success' => array( 'type' => 'boolean' ),
						'types' => array( 'type' => 'array' ),
						'count' => array( 'type' => 'integer' ),
						'error_code' => array( 'type' => 'string' ),
						'message' => array( 'type' => 'string' ),
					),
					'required'             => array( 'success' ),
					'additionalProperties' => false,
				),
				'meta'                => array(
					'zoctech'     => array(
						'tab_group'       => 'appearance',
						'sub_group'       => 'widgets',
						'sub_group_label' => __( 'Widgets', 'zoctech-abilities-manager' ),
					),
					'show_in_rest' => true,
					'mcp'          => array(
						'public' => false,
						'type'   => 'tool',
					),
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			),
		);
	}

	/**
	 * Where a caller usually goes next.
	 *
	 * @return array<int, array<string, string>>
	 */
	protected function suggested_abilities(): array {
		return array(
			array(
				'slug'   => 'widgets/add-widget',
				'reason' => __( 'Create an instance of one of these types.', 'zoctech-abilities-manager' ),
			),
		);
	}

	/**
	 * Run.
	 *
	 * @param  array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public function execute( array $input = array() ): array {
		$types = Widget_Repository::types();

		return array(
			'success' => true,
			'types'   => $types,
			'count'   => count( $types ),
			'message' => sprintf(
				/* translators: %d: number of widget types */
				_n( '%d widget type registered.', '%d widget types registered.', count( $types ), 'zoctech-abilities-manager' ),
				count( $types )
			),
		);
	}
}
