<?php
/**
 * Ability: learndash/get-integrity-settings
 *
 * Reads the Integrity add-on's content-protection settings.
 *
 * Integrity has no API of its own — it is a settings-driven plugin that
 * hooks the front end — so the option is read directly. The keys are
 * returned as stored rather than normalised, because the add-on's own
 * defaults apply to anything absent and inventing values here would
 * misreport what is actually configured.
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

final class Get_Integrity_Settings extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-integrity-settings',
			'slug_label'     => __( 'LearnDash Get Integrity Settings', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-integrity-settings',
			'args'           => array(
				'label'               => __( 'Get the LearnDash Integrity content-protection settings', 'devxpert-mcp' ),
				'description'         => __( 'Read the LearnDash Integrity settings — the content-theft protections such as disabling right-click, text selection, copy and print on course content. Keys absent from the response are simply unset and fall back to the add-on\'s own defaults; they are not reported as disabled, because those are different things.', 'devxpert-mcp' ),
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
			$settings = get_option( LearnDash_Guard::INTEGRITY_OPTION, array() );

			return LearnDash_Guard::success(
				array(
					'option'   => LearnDash_Guard::INTEGRITY_OPTION,
					'settings' => is_array( $settings ) ? $settings : array(),
					'note'     => __( 'Keys not present are unset and use the add-on\'s defaults, which is not the same as being switched off.', 'devxpert-mcp' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
