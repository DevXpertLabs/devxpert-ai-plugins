<?php
/**
 * Ability: learndash/convert-certificate-to-builder
 *
 * Destructive tier. Converts a legacy certificate to a Certificate Builder one.
 *
 * The conversion overwrites the entire legacy body. The add-on's own switcher
 * backs the old content up to `ld_certificate_builder_old_content` first, and
 * so does this — that backup is the ONLY way back, since the legacy markup is
 * otherwise gone.
 *
 * The add-on's switcher is an admin-ajax handler with a nonce and, notably,
 * no capability check at all, so it cannot be called from here and is not a
 * model to copy.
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

final class Convert_To_Builder extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'convert-certificate-to-builder',
			'slug_label'     => __( 'LearnDash Convert To Builder', 'devxpert-mcp' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/convert-certificate-to-builder',
			'args'           => array(
				'label'               => __( 'Convert a legacy LearnDash certificate to the builder (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Convert a legacy certificate template to a Certificate Builder one. DESTRUCTIVE: the entire legacy body is replaced by an empty builder template. The old content is backed up to the ld_certificate_builder_old_content meta first, which is the only way to recover it, so requires confirm_title to match the template. A background image is needed for the result to be viewable — pass background_attachment_id, or set one afterwards with manage-certificate-template. Already-converted templates are refused rather than re-emptied.', 'devxpert-mcp' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'certificate_id', 'confirm_title' ),
					'properties' => array(
						'certificate_id'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The legacy certificate post id to convert.',
						),
						'confirm_title'            => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the template's current title on this site. Aborts otherwise.",
						),
						'background_attachment_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Media library attachment id to use as the background. Strongly recommended — without one the converted template cannot be viewed.',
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
						'sub_group' => 'certificates-destructive',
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

			$mismatch = LearnDash_Guard::confirm_title(
				(string) ( $input['confirm_title'] ?? '' ),
				(string) $post->post_title
			);
			if ( null !== $mismatch ) {
				return $mismatch;
			}

			if ( LearnDash_Guard::is_builder_certificate( $post ) ) {
				return LearnDash_Guard::failure(
					__( 'This template is already a Certificate Builder template. Converting again would replace its current body with an empty one. Nothing was changed.', 'devxpert-mcp' ),
					'learndash_already_builder'
				);
			}

			$attrs = array(
				'font'            => 'dejavusanscondensed',
				'useFont'         => true,
				'pageSize'        => 'Letter',
				'pageOrientation' => 'L',
				'containerWidth'  => 70,
			);

			$attachment_id = (int) ( $input['background_attachment_id'] ?? 0 );
			if ( $attachment_id > 0 ) {
				if ( 'attachment' !== get_post_type( $attachment_id ) ) {
					return LearnDash_Guard::failure(
						sprintf(
							/* translators: %d: submitted attachment id */
							__( '%d is not a media library attachment. Nothing was changed.', 'devxpert-mcp' ),
							$attachment_id
						),
						'learndash_invalid_attachment'
					);
				}
				$attrs['id']              = $attachment_id;
				$attrs['backgroundImage'] = (string) wp_get_attachment_url( $attachment_id );
			}

			// Back up BEFORE overwriting — this meta is the only route back.
			update_post_meta( $id, 'ld_certificate_builder_old_content', (string) $post->post_content );

			$content = '<!-- wp:learndash/ld-certificate-builder ' . wp_json_encode( $attrs ) . ' -->' . "\n"
				. '<div class="wp-block-learndash-ld-certificate-builder alignfull"></div>' . "\n"
				. '<!-- /wp:learndash/ld-certificate-builder -->';

			$updated = wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => $content,
				),
				true
			);

			if ( is_wp_error( $updated ) ) {
				return LearnDash_Guard::to_envelope( $updated );
			}

			update_post_meta( $id, 'ld_certificate_builder_on', 1 );

			$data = array(
				'certificate'     => LearnDash_Guard::summarize_post( $post ),
				'converted'       => true,
				'backup_meta_key' => 'ld_certificate_builder_old_content',
				'used_by'         => LearnDash_Guard::certificate_used_by( $id ),
			);

			if ( $attachment_id <= 0 ) {
				$data['warnings'] = array(
					__( 'No background image was set, so this template cannot be viewed until one is added with manage-certificate-template.', 'devxpert-mcp' ),
				);
			}

			return LearnDash_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
