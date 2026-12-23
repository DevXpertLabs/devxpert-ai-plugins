<?php
/**
 * Ability: learndash/list-elementor-widgets
 *
 * Lists the LearnDash widgets available to Elementor, with the `widgetType`
 * value each one needs in `_elementor_data`.
 *
 * Read from a frozen manifest rather than Elementor's widget manager. The
 * add-on registers its widgets inside the Elementor editor request, against a
 * specific template context, so at ability-execute time the manager is either
 * empty or holds a context-dependent subset — enumerating it would report
 * "there are no LearnDash widgets" on a site that has thirteen.
 *
 * What the manifest cannot know is whether they are currently *offered*, so
 * that is probed live and reported alongside. The condition worth surfacing:
 * `Widgets::register()` returns early unless LD30 is the active LearnDash
 * theme, so on any other theme the whole widget group is silently absent from
 * the Elementor panel.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Elementor
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Elementor;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Elementor_Widgets extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-elementor-widgets',
			'slug_label'     => __( 'LearnDash List Elementor Widgets', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-elementor-widgets',
			'args'           => array(
				'label'               => __( 'List the LearnDash widgets available to Elementor', 'devxpert-mcp' ),
				'description'         => __( 'List every LearnDash Elementor widget, with the widgetType value to write into a page\'s _elementor_data and the shortcode each renders through. START HERE when building or editing a LearnDash page in Elementor: take the widgetType from this list, then call get-elementor-widget-schema for that widget to get its settings keys before writing anything. Also reports whether the widgets are currently offered at all — they are only registered when LD30 is the active LearnDash theme, and several depend on which template type is being edited. Note that an Elementor layout lives in the _elementor_data post meta, NOT in post_content, so writing it means updating that meta through the content toolset; editing post_content on an Elementor page reports success and changes nothing a visitor sees.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'available_only' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Only widgets that register unconditionally, skipping the ones gated on the Elementor template context.',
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
						'sub_group' => 'elementor',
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

		if ( ! LearnDash_Guard::has_elementor() ) {
			return LearnDash_Guard::addon_required_envelope( 'Elementor' );
		}

		try {
			$available_only = ! empty( $input['available_only'] );

			$rows = array();
			foreach ( LearnDash_Guard::ELEMENTOR_WIDGETS as $widget => $spec ) {
				if ( $available_only && $spec['gated'] ) {
					continue;
				}

				$rows[] = array(
					'widget_type'   => $widget,
					'label'         => $spec['label'],
					'shortcode'     => $spec['shortcode'],
					'context_gated' => $spec['gated'],
					'note'          => $spec['gated']
						? __( 'Only offered while editing a matching template type — a course template, a quiz template, and so on.', 'devxpert-mcp' )
						: __( 'Offered on any Elementor template.', 'devxpert-mcp' ),
				);
			}

			return LearnDash_Guard::success(
				array(
					'widgets'        => $rows,
					'total'          => count( $rows ),
					'conditions'     => LearnDash_Guard::elementor_widget_notes(),
					'next_step'      => __( 'Call get-elementor-widget-schema with a widget_type from this list to get its settings keys and the element shape to write.', 'devxpert-mcp' ),
					'layout_storage' => array(
						'meta_key' => '_elementor_data',
						'note'     => __( 'Elementor layouts live in the _elementor_data post meta as JSON, not in post_content. Write them with the content toolset\'s post-meta abilities; editing post_content on an Elementor page changes nothing a visitor sees.', 'devxpert-mcp' ),
					),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
