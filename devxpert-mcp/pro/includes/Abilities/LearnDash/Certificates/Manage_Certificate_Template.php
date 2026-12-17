<?php
/**
 * Ability: learndash/manage-certificate-template
 *
 * Omnibus create/update for Certificate Builder templates (D17).
 *
 * A builder template is block markup whose FIRST block is
 * `learndash/ld-certificate-builder`; its attributes carry the page setup and
 * the background image, and its inner blocks are the certificate's content.
 * There is no public write API, so this assembles that markup.
 *
 * Two things are load-bearing:
 *
 *   1. **The root block must be at index 0.** Every runtime path in the add-on
 *      checks `parse_blocks()[0]['blockName']`, so leading whitespace that
 *      parses to an empty block breaks detection entirely.
 *   2. **A background image is effectively mandatory.** `Pdf_Content::extract_info()`
 *      calls `wp_die()` when the attachment, its file and `backgroundImage` are
 *      all empty, so a template without one is not "plain" — it hard-fails for
 *      anybody who tries to view their certificate. Creating without one is
 *      refused rather than allowed to produce that.
 *
 * Inner-block content is passed through as-is. Only a documented subset of
 * blocks has PDF renderers; anything else falls through the add-on's shortcode
 * fallback and typically produces broken output, so the allowed list is named
 * in the description rather than silently accepted.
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

final class Manage_Certificate_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-certificate-template',
			'slug_label'     => __( 'LearnDash Manage Certificate Template', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/manage-certificate-template',
			'args'           => array(
				'label'               => __( 'Create or update a LearnDash certificate template', 'devxpert-pro' ),
				'description'         => __( 'Create a new Certificate Builder template or update an existing one. Set action=create with a title and background_attachment_id, or action=update with a certificate_id. A background image is required — Certificate Builder hard-fails at render time without one, so a template that lacks it is broken rather than plain. Page setup is controlled by page_size (Letter or A4), orientation (L or P), font (see list-certificate-fonts) and container_width. The body accepts these blocks: core/paragraph, core/heading, core/columns, core/spacer, core/image, core/quote, core/list, core/separator, core/shortcode, and LearnDash\'s ld-courseinfo, ld-usermeta, ld-groupinfo and ld-quizinfo. Anything else renders through a shortcode fallback and usually comes out broken. Assign the finished template to a course or quiz with manage-course.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'                   => array(
							'type'        => 'string',
							'enum'        => array( 'create', 'update' ),
							'description' => 'create requires title and background_attachment_id. update requires certificate_id.',
						),
						'certificate_id'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Required for action=update.',
						),
						'title'                    => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => 'Template name. Required for action=create.',
						),
						'background_attachment_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Media library attachment id for the certificate background. Required for action=create.',
						),
						'body'                     => array(
							'type'        => 'string',
							'description' => 'Inner block markup for the certificate body. Replaces the existing body on update.',
						),
						'page_size'                => array(
							'type'        => 'string',
							'enum'        => array( 'Letter', 'A4' ),
							'default'     => 'Letter',
							'description' => 'Paper size. Anything else is silently coerced to Letter by the add-on.',
						),
						'orientation'              => array(
							'type'        => 'string',
							'enum'        => array( 'L', 'P' ),
							'default'     => 'L',
							'description' => 'L for landscape, P for portrait.',
						),
						'font'                     => array(
							'type'        => 'string',
							'description' => 'Font key. See list-certificate-fonts; an unknown key falls back silently.',
						),
						'container_width'          => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 70,
							'description' => 'Content width as a percentage of the page.',
						),
						'rtl'                      => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Render right-to-left.',
						),
						'status'                   => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private' ),
							'description' => 'Post status. Defaults to publish on create.',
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
			$action = trim( (string) ( $input['action'] ?? '' ) );
			if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
				return LearnDash_Guard::failure(
					__( 'action must be either "create" or "update".', 'devxpert-pro' ),
					'learndash_invalid_action'
				);
			}

			$slug = LearnDash_Guard::post_type( 'certificate' );
			if ( '' === $slug ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_get_post_type_slug()' );
			}

			$existing = null;
			$attrs    = array();
			$body     = '';

			if ( 'update' === $action ) {
				$id       = (int) ( $input['certificate_id'] ?? 0 );
				$existing = LearnDash_Guard::resolve_post( $id, 'certificate' );

				if ( null === $existing ) {
					return LearnDash_Guard::not_found_envelope( 'certificate', $id );
				}

				$attrs = LearnDash_Guard::certificate_attributes( $existing );
				$body  = $this->inner_markup( $existing );
			} elseif ( '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
				return LearnDash_Guard::failure(
					__( 'A non-empty title is required to create a certificate template.', 'devxpert-pro' ),
					'learndash_missing_title'
				);
			}

			$attachment_id = (int) ( $input['background_attachment_id'] ?? 0 );

			if ( $attachment_id > 0 ) {
				if ( 'attachment' !== get_post_type( $attachment_id ) ) {
					return LearnDash_Guard::failure(
						sprintf(
							/* translators: %d: submitted attachment id */
							__( '%d is not a media library attachment. Nothing was changed.', 'devxpert-pro' ),
							$attachment_id
						),
						'learndash_invalid_attachment'
					);
				}

				$attrs['id']              = $attachment_id;
				$attrs['backgroundImage'] = (string) wp_get_attachment_url( $attachment_id );
			}

			// Refuse rather than write a template that will wp_die() the moment
			// a learner opens their certificate.
			if ( empty( $attrs['id'] ) && empty( $attrs['backgroundImage'] ) ) {
				return LearnDash_Guard::failure(
					__( 'A background image is required. Certificate Builder calls wp_die() when rendering a template without one, so this would create a certificate nobody can view. Pass background_attachment_id.', 'devxpert-pro' ),
					'learndash_missing_background'
				);
			}

			$page_size         = (string) ( $input['page_size'] ?? ( $attrs['pageSize'] ?? 'Letter' ) );
			$attrs['pageSize'] = in_array( $page_size, array( 'Letter', 'A4' ), true ) ? $page_size : 'Letter';

			$orientation              = (string) ( $input['orientation'] ?? ( $attrs['pageOrientation'] ?? 'L' ) );
			$attrs['pageOrientation'] = in_array( $orientation, array( 'L', 'P' ), true ) ? $orientation : 'L';

			if ( isset( $input['font'] ) ) {
				$attrs['font']    = (string) $input['font'];
				$attrs['useFont'] = '' !== (string) $input['font'];
			}

			if ( isset( $input['container_width'] ) ) {
				$attrs['containerWidth'] = (int) $input['container_width'];
			} elseif ( ! isset( $attrs['containerWidth'] ) ) {
				$attrs['containerWidth'] = 70;
			}

			if ( isset( $input['rtl'] ) ) {
				$attrs['rtl'] = (bool) $input['rtl'];
			}

			if ( array_key_exists( 'body', $input ) ) {
				$body = (string) $input['body'];
			}

			// No leading whitespace before the comment delimiter — the add-on
			// reads block index 0 and an empty leading block breaks detection.
			$content = '<!-- wp:learndash/ld-certificate-builder ' . wp_json_encode( $attrs ) . ' -->' . "\n"
				. '<div class="wp-block-learndash-ld-certificate-builder alignfull">' . $body . '</div>' . "\n"
				. '<!-- /wp:learndash/ld-certificate-builder -->';

			if ( 'create' === $action ) {
				$id = wp_insert_post(
					array(
						'post_type'    => $slug,
						'post_title'   => (string) $input['title'],
						'post_status'  => (string) ( $input['status'] ?? 'publish' ),
						'post_content' => $content,
					),
					true
				);
			} else {
				$payload = array(
					'ID'           => (int) $existing->ID,
					'post_content' => $content,
				);

				if ( isset( $input['title'] ) ) {
					$payload['post_title'] = (string) $input['title'];
				}
				if ( isset( $input['status'] ) ) {
					$payload['post_status'] = (string) $input['status'];
				}

				$id = wp_update_post( $payload, true );
			}

			if ( is_wp_error( $id ) ) {
				return LearnDash_Guard::to_envelope( $id );
			}

			$id   = (int) $id;
			$post = LearnDash_Guard::resolve_post( $id, 'certificate' );

			if ( null === $post ) {
				return LearnDash_Guard::failure(
					__( 'The template was written but could not be read back. Check the WordPress debug log.', 'devxpert-pro' ),
					'learndash_write_readback_failed'
				);
			}

			// Keeps the admin "Type" column honest; detection itself reads the
			// content, so this is cosmetic rather than load-bearing.
			update_post_meta( $id, 'ld_certificate_builder_on', 1 );

			return LearnDash_Guard::success(
				array(
					'action'      => $action,
					'certificate' => LearnDash_Guard::summarize_post( $post ),
					'builder'     => LearnDash_Guard::is_builder_certificate( $post ),
					'attributes'  => LearnDash_Guard::certificate_attributes( $post ),
					'used_by'     => LearnDash_Guard::certificate_used_by( $id ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}

	/**
	 * The existing inner markup of a builder template, so an attribute-only
	 * update does not wipe the certificate's body.
	 *
	 * @param \WP_Post $post Certificate post.
	 * @return string
	 */
	private function inner_markup( \WP_Post $post ): string {
		$blocks = parse_blocks( (string) $post->post_content );

		if ( ! isset( $blocks[0]['innerHTML'] ) ) {
			return '';
		}

		$html = (string) $blocks[0]['innerHTML'];

		// Strip the wrapper div the add-on's own template uses, since the
		// content is rewrapped on save.
		$html = preg_replace( '#^\s*<div class="wp-block-learndash-ld-certificate-builder[^"]*">#', '', $html );
		$html = preg_replace( '#</div>\s*$#', '', (string) $html );

		return (string) $html;
	}
}
