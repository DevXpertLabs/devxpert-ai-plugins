<?php
/**
 * Ability: learndash/list-certificate-fonts
 *
 * Lists the fonts a certificate template can use.
 *
 * Combines the mPDF built-ins with any the site has uploaded, so the values
 * returned here are exactly what `manage-certificate-template` will accept
 * for its `font` attribute.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/LearnDash/Certificates
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\LearnDash\Certificates;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\LearnDash\LearnDash_Guard;

defined( 'ABSPATH' ) || exit;

final class List_Certificate_Fonts extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-certificate-fonts',
			'slug_label'     => __( 'LearnDash List Certificate Fonts', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-certificate-fonts',
			'args'           => array(
				'label'               => __( 'List the fonts available to LearnDash certificates', 'devxpert-pro' ),
				'description'         => __( 'List the font keys a certificate template can use — mPDF\'s built-ins plus any custom fonts uploaded to this site. Use one of these as the font when creating or updating a template; an unrecognised font key silently falls back to the default and the certificate renders in the wrong typeface.', 'devxpert-pro' ),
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
						'sub_group' => 'certificates',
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

		if ( ! LearnDash_Guard::has_certificate_builder() ) {
			return LearnDash_Guard::addon_required_envelope( 'Certificate Builder' );
		}

		try {
			$fonts = array();

			if ( class_exists( '\\LearnDash_Certificate_Builder\\Component\\PDF' ) && method_exists( '\\LearnDash_Certificate_Builder\\Component\\PDF', 'get_fonts' ) ) {
				$fonts = (array) \LearnDash_Certificate_Builder\Component\PDF::get_fonts();
			}

			$custom = get_option( 'learndash_certificate_builder_fonts', array() );
			$custom = is_array( $custom ) ? $custom : array();

			$rows = array();
			foreach ( $fonts as $key => $label ) {
				$rows[] = array(
					'font'   => (string) $key,
					'label'  => is_scalar( $label ) ? (string) $label : (string) $key,
					'custom' => isset( $custom[ $key ] ),
				);
			}

			return LearnDash_Guard::success(
				array(
					'fonts' => $rows,
					'total' => count( $rows ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
