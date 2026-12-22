<?php
/**
 * Ability: mailerpress/upload-campaign-image
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/upload-image`.
 *
 * Sideload an image into WP's media library so it can be referenced in campaign HTML. `url` accepts either a fully-qualified remote URL OR a `data:image/*;base64,...` data URI. Returns the WP attachment id + available image size URLs (thumbnail / medium / large / full).
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Media
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Media;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Upload_Campaign_Image extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'upload-campaign-image',
			'slug_label'     => __( 'Upload an image for use in a MailerPress campaign', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/upload-campaign-image',
			'args'           => array(
				'label'               => __( 'Upload an image for use in a MailerPress campaign', 'devxpert-mcp' ),
				'description'         => __( 'Sideload an image into WP\'s media library so it can be referenced in campaign HTML. `url` accepts either a fully-qualified remote URL OR a `data:image/*;base64,...` data URI. Returns the WP attachment id + available image size URLs (thumbnail / medium / large / full).', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'url' ),
					'properties' => array(
						'url' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 2097152, 'description' => 'Remote URL or base64 data URI (`data:image/png;base64,iVBOR...`).' ),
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
						'sub_group' => 'media',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		if ( ! MailerPress_Guard::is_available() ) {
			return MailerPress_Guard::unavailable_envelope();
		}
		try {
			$params = array( 'url' => (string) ( $input['url'] ?? '' ) );
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'upload-image', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
