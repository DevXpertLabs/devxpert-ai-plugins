<?php
/**
 * Ability: learndash/get-elementor-widget-schema
 *
 * Returns one LearnDash Elementor widget's settings keys and the element shape
 * to write into `_elementor_data`.
 *
 * The settings a widget accepts are its Elementor control names, and each maps
 * to a parameter on the shortcode it renders through. That map is assigned in
 * the widget's constructor rather than declared, so it can only be read from a
 * live instance — which is why this instantiates the widget and reflects on it
 * rather than parsing source or hardcoding a copy that would drift.
 *
 * When the instance cannot be built (Elementor's `Widget_Base` throws outside
 * an editor request on some versions) the ability still returns the widget type
 * and shortcode, which is enough to write a working element, and says plainly
 * that the settings list is unavailable rather than returning an empty one that
 * reads as "this widget takes no settings".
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

final class Get_Elementor_Widget_Schema extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-elementor-widget-schema',
			'slug_label'     => __( 'LearnDash Get Elementor Widget Schema', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-elementor-widget-schema',
			'args'           => array(
				'label'               => __( 'Get a LearnDash Elementor widget\'s settings and element shape', 'devxpert-pro' ),
				'description'         => __( 'Return one LearnDash Elementor widget\'s settings keys, the shortcode parameter each maps to, and a ready-to-adapt _elementor_data element for it. Use list-elementor-widgets first to get a valid widget_type. The element shape is what you write into the page\'s _elementor_data JSON — an Elementor layout is an array of sections containing columns containing widgets, and this returns the widget-level object to drop into that structure. Settings are read from a live widget instance, so if the list comes back unavailable the widget type and shortcode are still correct and usable.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'widget_type' ),
					'properties' => array(
						'widget_type' => array(
							'type'        => 'string',
							'description' => 'The Elementor widget type, e.g. `ld-course-list`. See list-elementor-widgets.',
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
			$widget = trim( (string) ( $input['widget_type'] ?? '' ) );

			if ( ! isset( LearnDash_Guard::ELEMENTOR_WIDGETS[ $widget ] ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: 1: submitted widget type, 2: comma-separated list of valid widget types */
						__( '%1$s is not a LearnDash Elementor widget. Valid types: %2$s.', 'devxpert-pro' ),
						'' === $widget ? '(empty)' : '"' . $widget . '"',
						implode( ', ', array_keys( LearnDash_Guard::ELEMENTOR_WIDGETS ) )
					),
					'learndash_unknown_widget'
				);
			}

			$spec   = LearnDash_Guard::ELEMENTOR_WIDGETS[ $widget ];
			$params = LearnDash_Guard::elementor_widget_params( $widget );

			$settings = array();
			if ( is_array( $params ) ) {
				foreach ( $params as $control => $shortcode_param ) {
					$settings[] = array(
						'setting'         => (string) $control,
						'shortcode_param' => (string) $shortcode_param,
					);
				}
			}

			$data = array(
				'widget_type'    => $widget,
				'label'          => $spec['label'],
				'shortcode'      => $spec['shortcode'],
				'context_gated'  => $spec['gated'],
				'settings'       => $settings,
				// The widget-level object an agent drops into the page's
				// _elementor_data, handed over as a JSON STRING rather than a
				// nested array.
				//
				// Elementor requires `settings` to be a JSON object. Returned as
				// a PHP array it round-trips through the envelope's normalize()
				// — which flattens objects to arrays — and an empty one encodes
				// as `[]`, not `{}`. Pasting that into _elementor_data produces
				// a layout Elementor rejects. A pre-encoded string cannot be
				// mangled on the way out.
				'element_shape'  => '{"id":"REPLACE7","elType":"widget","widgetType":"' . $widget . '","settings":{},"elements":[]}',
				'element_notes'  => array(
					__( 'element_shape is JSON, ready to embed. `id` must be replaced with a unique 7-character hex string per element.', 'devxpert-pro' ),
					__( '`settings` must stay a JSON object. An empty array is not equivalent and Elementor will reject the layout.', 'devxpert-pro' ),
					__( 'A widget cannot sit at the top level: _elementor_data is an array of sections, each containing columns, each containing widgets.', 'devxpert-pro' ),
				),
				'layout_storage' => array(
					'meta_key' => '_elementor_data',
					'note'     => __( 'Write the finished layout to the _elementor_data post meta as JSON using the content toolset. Editing post_content on an Elementor page changes nothing a visitor sees.', 'devxpert-pro' ),
				),
			);

			if ( null === $params ) {
				// Distinguish "could not read" from "takes no settings" — they
				// would otherwise both be an empty array, and one of them would
				// send an agent to write a widget with no configuration.
				$data['settings_available'] = false;
				$data['warnings']           = array(
					__( 'The settings list could not be read — Elementor would not construct the widget outside an editor request. The widget type, shortcode and element shape above are still correct; consult the shortcode\'s own documentation for its parameters.', 'devxpert-pro' ),
				);
			} else {
				$data['settings_available'] = true;
				$data['settings_count']     = count( $settings );
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
