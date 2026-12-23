<?php
/**
 * Ability: learndash/get-certificate-template
 *
 * Returns one certificate template with its builder attributes.
 *
 * The root block's attributes are the template's real configuration — page
 * size, orientation, font and, critically, the background image. A template
 * with no resolvable background `wp_die()`s at render time rather than
 * degrading, so its absence is reported explicitly.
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

final class Get_Certificate_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'get-certificate-template',
			'slug_label'     => __( 'LearnDash Get Certificate Template', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/get-certificate-template',
			'args'           => array(
				'label'               => __( 'Get one LearnDash certificate template', 'devxpert-mcp' ),
				'description'         => __( 'Fetch a certificate template: its post fields, whether it is a Certificate Builder or legacy template, its builder settings (page size, orientation, font, container width) and which courses, quizzes or groups use it. Flags when the template has no background image — Certificate Builder hard-fails at render time without one, so such a template is broken rather than merely plain.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'certificate_id' ),
					'properties' => array(
						'certificate_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The certificate post id. See list-certificate-templates.',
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
			$id   = (int) ( $input['certificate_id'] ?? 0 );
			$post = LearnDash_Guard::resolve_post( $id, 'certificate' );

			if ( null === $post ) {
				return LearnDash_Guard::not_found_envelope( 'certificate', $id );
			}

			$is_builder = LearnDash_Guard::is_builder_certificate( $post );
			$attrs      = LearnDash_Guard::certificate_attributes( $post );

			$data = array(
				'certificate' => LearnDash_Guard::summarize_post( $post ),
				'builder'     => $is_builder,
				'attributes'  => $attrs,
				'used_by'     => LearnDash_Guard::certificate_used_by( $id ),
			);

			if ( $is_builder && empty( $attrs['id'] ) && empty( $attrs['backgroundImage'] ) ) {
				$data['warnings'] = array(
					__( 'This template has no background image. Certificate Builder requires one and will hard-fail when anyone tries to view the certificate.', 'devxpert-mcp' ),
				);
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
