<?php
/**
 * Ability: learndash/update-integrity-settings
 *
 * Updates the Integrity add-on's settings.
 *
 * Merges into the stored option rather than replacing it. The option is a
 * single array covering every protection, so writing only the supplied keys
 * would otherwise switch off every setting the caller did not mention —
 * the same whole-list hazard as the group setters, in option form.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Integrity
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Integrity;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class Update_Integrity_Settings extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'update-integrity-settings',
			'slug_label'     => __( 'LearnDash Update Integrity Settings', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/update-integrity-settings',
			'args'           => array(
				'label'               => __( 'Update the LearnDash Integrity content-protection settings', 'devxpert-mcp' ),
				'description'         => __( 'Change LearnDash Integrity settings. Only the keys you supply are written; everything else in the option is preserved, so this cannot accidentally disable protections you did not mention. Read the current values with get-integrity-settings first — the add-on does not document a fixed key list, and this ability deliberately does not invent one.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'settings' ),
					'properties' => array(
						'settings' => array(
							'type'                 => 'object',
							'additionalProperties' => true,
							'minProperties'        => 1,
							'description'          => 'Setting key => value pairs to merge into the stored option.',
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
						'sub_group' => 'integrity',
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

		if ( ! LearnDash_Guard::has_integrity() ) {
			return LearnDash_Guard::addon_required_envelope( 'Integrity' );
		}

		try {
			$settings = $input['settings'] ?? array();

			if ( ! is_array( $settings ) || empty( $settings ) ) {
				return LearnDash_Guard::failure(
					__( 'settings must be a non-empty object of key => value pairs.', 'devxpert-mcp' ),
					'learndash_empty_update'
				);
			}

			$current = get_option( LearnDash_Guard::INTEGRITY_OPTION, array() );
			$current = is_array( $current ) ? $current : array();

			// Merge, never replace. The option holds every protection in one
			// array, so a wholesale write would silently switch off anything
			// the caller did not name.
			$merged = array_merge( $current, $settings );

			update_option( LearnDash_Guard::INTEGRITY_OPTION, $merged );

			return LearnDash_Guard::success(
				array(
					'option'   => LearnDash_Guard::INTEGRITY_OPTION,
					'previous' => $current,
					'written'  => array_keys( $settings ),
					'settings' => $merged,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
