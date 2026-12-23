<?php
/**
 * Ability: geodirectory/delete-listing
 *
 * Dispatches to `DELETE /wp-json/geodir/v2/{rest_base}/{id}`.
 *
 * **Destructive.** Follows the D18 single-entity tier: requires `confirm_name`
 * matching the listing's current title, looked up and compared at runtime, so
 * an id-only call cannot delete the wrong record.
 *
 * Trash vs permanent: GeoDirectory honors the standard `force` flag. Trashing
 * is the default and is recoverable; `force: true` bypasses the trash and is
 * not. The two are surfaced separately in the response so the caller knows
 * which happened. Note that when the site has `EMPTY_TRASH_DAYS <= 0` there is
 * no trash to move to, and GeoDirectory rejects a non-forced delete outright
 * with `rest_trash_not_supported` rather than quietly deleting — that error is
 * passed through as-is.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/GeoDirectory/Listings
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\GeoDirectory\Listings;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\GeoDirectory\GeoDirectory_Guard;

defined( 'ABSPATH' ) || exit;

final class Delete_Listing extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => GeoDirectory_Guard::CATEGORY,
			'category_label' => GeoDirectory_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-listing',
			'slug_label'     => __( 'GeoDirectory Delete Listing (destructive)', 'devxpert-mcp' ),
			'name'           => GeoDirectory_Guard::NAME_PREFIX . '/delete-listing',
			'args'           => array(
				'label'               => __( 'Delete a GeoDirectory listing (destructive)', 'devxpert-mcp' ),
				'description'         => __( 'Trash or permanently delete a directory listing. Requires `confirm_name` matching the listing\'s current title on this site as the guardrail against id-only deletion. Defaults to trashing (recoverable); pass force: true to bypass the trash and delete permanently, which also removes the listing\'s custom-field row and images.', 'devxpert-mcp' ),
				'category'            => GeoDirectory_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'confirm_name' ),
					'properties' => array(
						'id'           => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Listing (post) id.',
						),
						'confirm_name' => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 300,
							'description' => "MUST equal the listing's current title on this site. Aborts otherwise.",
						),
						'post_type'    => array(
							'type'        => 'string',
							'description' => 'Listing type. Derived from the listing itself when omitted.',
						),
						'force'        => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'False (default) moves the listing to the trash and is recoverable. True permanently deletes it and cannot be undone.',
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
						'sub_group' => 'listings-destructive',
						'tab_group' => GeoDirectory_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = GeoDirectory_Guard::preflight();
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$id           = (int) ( $input['id'] ?? 0 );
			$confirm_name = trim( (string) ( $input['confirm_name'] ?? '' ) );

			if ( $id <= 0 || '' === $confirm_name ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive listing id and a non-empty confirm_name are both required.', 'devxpert-mcp' ),
					'error_code' => 'geodirectory_invalid_delete_input',
				);
			}

			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: listing id */
						__( 'Guardrail lookup failed — no post with id %d exists. Delete aborted.', 'devxpert-mcp' ),
						$id
					),
					'error_code' => 'geodirectory_delete_guardrail_lookup_failed',
				);
			}

			// Verify it is actually a listing before deleting: without this the
			// ability would happily trash any post on the site by id.
			if ( ! GeoDirectory_Guard::is_post_type( (string) $post->post_type ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: listing id, 2: the post's actual post type */
						__( 'Post %1$d is of type %2$s, which is not a GeoDirectory listing type. Delete aborted.', 'devxpert-mcp' ),
						$id,
						(string) $post->post_type
					),
					'error_code' => 'geodirectory_not_a_listing',
				);
			}

			$actual_title = (string) $post->post_title;
			if ( 0 !== strcasecmp( $actual_title, $confirm_name ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: submitted confirm_name, 2: listing id, 3: actual listing title */
						__( 'Guardrail mismatch: confirm_name %1$s does not match listing %2$d\'s current title %3$s. Delete aborted.', 'devxpert-mcp' ),
						$confirm_name,
						$id,
						$actual_title
					),
					'error_code' => 'geodirectory_delete_guardrail_mismatch',
				);
			}

			$input['post_type'] = (string) $post->post_type;

			list( $post_type, $error ) = GeoDirectory_Guard::resolve_post_type( $input );
			if ( null !== $error ) {
				return $error;
			}

			$force = ! empty( $input['force'] );

			$envelope = GeoDirectory_Guard::to_envelope(
				GeoDirectory_Guard::dispatch_rest(
					'DELETE',
					GeoDirectory_Guard::post_type_rest_base( $post_type ) . '/' . $id,
					array( 'force' => $force )
				)
			);

			if ( ! empty( $envelope['success'] ) ) {
				$envelope['data'] = array(
					'post_type'   => $post_type,
					'id'          => $id,
					'title'       => $actual_title,
					'permanent'   => $force,
					'recoverable' => ! $force,
					'result'      => $envelope['data'],
				);
			}

			return $envelope;
		} catch ( \Throwable $e ) {
			unset( $e );
			return GeoDirectory_Guard::exception_envelope();
		}
	}
}
