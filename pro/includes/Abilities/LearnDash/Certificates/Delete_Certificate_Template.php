<?php
/**
 * Ability: learndash/delete-certificate-template
 *
 * Destructive tier.
 *
 * Deleting a template that is still assigned leaves dangling `_ld_certificate`
 * meta on those courses, quizzes and groups. LearnDash does not clean it up
 * and does not warn: the certificate link simply stops appearing for every
 * learner on them. That is a silent failure, so the references are checked
 * first and the delete refused unless it is acknowledged.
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

final class Delete_Certificate_Template extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'delete-certificate-template',
			'slug_label'     => __( 'LearnDash Delete Certificate Template', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/delete-certificate-template',
			'args'           => array(
				'label'               => __( 'Delete a LearnDash certificate template (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Delete a certificate template. DESTRUCTIVE. Requires confirm_title to exactly match the template\'s current title. If any course, quiz or group still uses it, they are left with a dangling reference and their learners silently stop getting certificates — LearnDash neither cleans this up nor warns — so that case additionally requires confirm_orphan_references=true, and the response lists exactly what was affected. Prefer force=false, which trashes the template and is reversible.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'certificate_id', 'confirm_title' ),
					'properties' => array(
						'certificate_id'            => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The certificate post id to delete.',
						),
						'confirm_title'             => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 255,
							'description' => "MUST equal the template's current title on this site. Aborts otherwise.",
						),
						'confirm_orphan_references' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Required when the template is still assigned. Acknowledges that those courses, quizzes or groups will be left pointing at nothing.',
						),
						'force'                     => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'false trashes the template (reversible). true deletes it permanently.',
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

			$used  = LearnDash_Guard::certificate_used_by( $id );
			$count = count( $used['courses'] ) + count( $used['quizzes'] ) + count( $used['groups'] );

			if ( $count > 0 && empty( $input['confirm_orphan_references'] ) ) {
				return LearnDash_Guard::failure(
					sprintf(
						/* translators: %d: number of courses, quizzes and groups referencing the template */
						__( 'This template is still assigned to %d course(s), quiz(zes) or group(s). Deleting it leaves them pointing at nothing and their learners silently stop receiving certificates. Pass confirm_orphan_references=true to proceed. Nothing was deleted.', 'devxpert-pro' ),
						$count
					),
					'learndash_orphan_references_unconfirmed'
				);
			}

			$force = ! empty( $input['force'] );
			$title = (string) $post->post_title;

			$deleted = $force ? wp_delete_post( $id, true ) : wp_trash_post( $id );

			if ( ! $deleted ) {
				return LearnDash_Guard::failure(
					__( 'WordPress refused to delete the certificate template. It may already be gone, or a plugin blocked the deletion.', 'devxpert-pro' ),
					'learndash_delete_failed'
				);
			}

			return LearnDash_Guard::success(
				array(
					'certificate_id'      => $id,
					'title'               => $title,
					'permanent'           => $force,
					'orphaned_references' => $used,
					'orphaned_count'      => $count,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
