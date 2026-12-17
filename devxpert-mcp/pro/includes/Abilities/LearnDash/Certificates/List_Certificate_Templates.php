<?php
/**
 * Ability: learndash/list-certificate-templates
 *
 * Lists certificate templates.
 *
 * Certificate Builder registers no post type of its own — it extends
 * LearnDash core's certificate CPT and switches on the block editor for it.
 * Builder-vs-legacy is therefore decided by the post CONTENT, not by the
 * `ld_certificate_builder_on` meta flag, which only drives an admin column.
 * Reporting the flag would misclassify any template converted outside the UI.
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

final class List_Certificate_Templates extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => LearnDash_Guard::CATEGORY,
			'category_label' => LearnDash_Guard::CATEGORY_LABEL,
			'slug'           => 'list-certificate-templates',
			'slug_label'     => __( 'LearnDash List Certificate Templates', 'devxpert-pro' ),
			'name'           => LearnDash_Guard::NAME_PREFIX . '/list-certificate-templates',
			'args'           => array(
				'label'               => __( 'List LearnDash certificate templates', 'devxpert-pro' ),
				'description'         => __( 'List the certificate templates on this site. Each reports whether it is a Certificate Builder template or a legacy one — determined by reading the template\'s actual block content rather than its meta flag, which can disagree — plus which courses, quizzes or groups currently use it. A template in use by nothing issues no certificates.', 'devxpert-pro' ),
				'category'            => LearnDash_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'builder_only' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Only return Certificate Builder templates, skipping legacy ones.',
						),
						'per_page'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 20,
							'description' => 'Max rows per page.',
						),
						'page'         => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'default'     => 1,
							'description' => 'Page number (1-indexed).',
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
			$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
			$page     = max( 1, (int) ( $input['page'] ?? 1 ) );

			$slug = LearnDash_Guard::post_type( 'certificate' );
			if ( '' === $slug ) {
				return LearnDash_Guard::missing_api_envelope( 'learndash_get_post_type_slug()' );
			}

			$query = new \WP_Query(
				array(
					'post_type'      => $slug,
					'posts_per_page' => $per_page,
					'paged'          => $page,
					'post_status'    => 'any',
				)
			);

			$builder_only = ! empty( $input['builder_only'] );

			$rows = array();
			foreach ( $query->posts as $post ) {
				if ( ! $post instanceof \WP_Post ) {
					continue;
				}

				$is_builder = LearnDash_Guard::is_builder_certificate( $post );

				if ( $builder_only && ! $is_builder ) {
					continue;
				}

				$row            = LearnDash_Guard::summarize_post( $post );
				$row['builder'] = $is_builder;
				$row['used_by'] = LearnDash_Guard::certificate_used_by( (int) $post->ID );

				$rows[] = $row;
			}

			return LearnDash_Guard::success(
				array(
					'templates'   => $rows,
					'returned'    => count( $rows ),
					'total'       => (int) $query->found_posts,
					'total_pages' => (int) $query->max_num_pages,
					'page'        => $page,
					'per_page'    => $per_page,
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return LearnDash_Guard::exception_envelope();
		}
	}
}
