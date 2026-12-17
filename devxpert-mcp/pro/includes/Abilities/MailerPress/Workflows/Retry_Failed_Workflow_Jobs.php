<?php
/**
 * Ability: mailerpress/retry-failed-workflow-jobs
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/workflows/{id}/retry-failed`
 * (MailerPress `Workflows::retryFailedJobs`).
 *
 * Operational side-effect. When `job_id` is set, retries that single job (must be FAILED
 * and belong to `id`). When omitted, retries every FAILED job for the given workflow.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Workflows
 * @since      0.9.7
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Workflows;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Retry_Failed_Workflow_Jobs extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'retry-failed-workflow-jobs',
			'slug_label'     => __( 'Retry failed MailerPress workflow jobs', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/retry-failed-workflow-jobs',
			'args'           => array(
				'label'               => __( 'Retry failed MailerPress workflow jobs', 'devxpert-pro' ),
				'description'         => __( 'Retry FAILED jobs for a workflow. Provide `job_id` to retry one; omit to retry every FAILED job for the workflow (each is retried individually, because the retry-all branch in MailerPress 2.1.3 dies on an undefined table constant). Only jobs in FAILED status can be retried — MailerPress returns invalid_status otherwise. The response reports `retried`, the `job_ids` retried, and any `not_retried` with their reason.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Workflow id.' ),
						'job_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Optional. Retry only this job — must be FAILED and belong to the workflow.' ),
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
						'sub_group' => 'workflows',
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
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) {
				return array( 'success' => false, 'message' => __( 'A positive workflow id is required.', 'devxpert-pro' ), 'error_code' => 'invalid_workflow_id' );
			}
			// One job: MailerPress handles this path correctly.
			if ( ! empty( $input['job_id'] ) ) {
				return MailerPress_Guard::to_envelope(
					MailerPress_Guard::dispatch_rest(
						'POST',
						'workflows/' . $id . '/retry-failed',
						array( 'job_id' => (int) $input['job_id'] )
					)
				);
			}

			// Every job: MailerPress's retry-all branch reads
			// `Tables::MAILERPRESS_AUTOMATION_JOBS`, which does not exist — the
			// constant is `MAILERPRESS_AUTOMATIONS_JOBS` — so on PHP 8 the
			// request dies with an undefined-constant Error before it retries
			// anything. Verified against MailerPress 2.1.3: omitting `job_id`
			// returns a 500, while passing one succeeds.
			//
			// Rather than surface an exception for a documented capability, we
			// enumerate the FAILED jobs ourselves and drive them through the
			// single-job path that does work.
			$job_ids = self::failed_job_ids( $id );

			if ( null === $job_ids ) {
				return array(
					'success'    => false,
					'message'    => __( 'Could not read the workflow job table, so no job was retried. Pass `job_id` to retry one job directly.', 'devxpert-pro' ),
					'error_code' => 'workflow_jobs_unreadable',
				);
			}

			if ( array() === $job_ids ) {
				return array(
					'success' => true,
					'data'    => array(
						'retried' => 0,
						'message' => __( 'No failed jobs to retry.', 'devxpert-pro' ),
					),
				);
			}

			$retried = array();
			$failed  = array();

			foreach ( $job_ids as $job_id ) {
				$envelope = MailerPress_Guard::to_envelope(
					MailerPress_Guard::dispatch_rest(
						'POST',
						'workflows/' . $id . '/retry-failed',
						array( 'job_id' => $job_id )
					)
				);

				if ( ! empty( $envelope['success'] ) ) {
					$retried[] = $job_id;
				} else {
					$failed[ (string) $job_id ] = $envelope['message'] ?? 'unknown error';
				}
			}

			return array(
				'success' => array() === $failed,
				'data'    => array(
					'retried'     => count( $retried ),
					'job_ids'     => $retried,
					'not_retried' => $failed,
					'message'     => sprintf(
						/* translators: 1: number retried, 2: number that failed */
						__( '%1$d failed job(s) retried, %2$d could not be.', 'devxpert-pro' ),
						count( $retried ),
						count( $failed )
					),
				),
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}

	/**
	 * Ids of this workflow's FAILED jobs, newest last.
	 *
	 * @since 0.11.0
	 *
	 * @param int $automation_id Workflow (automation) id.
	 * @return int[]|null Null when the table cannot be addressed.
	 */
	private static function failed_job_ids( int $automation_id ): ?array {
		$enum = '\\MailerPress\\Core\\Enums\\Tables';
		if ( ! class_exists( $enum ) || ! defined( $enum . '::MAILERPRESS_AUTOMATIONS_JOBS' ) ) {
			return null;
		}

		$table = $enum::get( $enum::MAILERPRESS_AUTOMATIONS_JOBS );
		if ( ! is_string( $table ) || '' === $table ) {
			return null;
		}

		global $wpdb;

		// Table name comes from MailerPress's own enum, never from input, so it
		// cannot be parameterised and does not need to be.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM `{$table}` WHERE automation_id = %d AND status = 'FAILED' ORDER BY created_at ASC",
				$automation_id
			)
		);

		return array_map( 'intval', (array) $rows );
	}
}
