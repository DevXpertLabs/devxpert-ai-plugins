<?php
/**
 * Ability: mailerpress/prune-email-logs
 *
 * Deletes rows from the email send log in one call, matched by age, status,
 * service, campaign, recipient, or a subject pattern.
 *
 * **Destructive**, D18 bulk tier: `confirm_count` must equal the number of
 * rows the filter actually matches, established by a COUNT immediately before
 * the DELETE. A filter that matches more than expected aborts rather than
 * deleting the excess — which is the whole point, since a `LIKE` pattern is
 * easy to write too broadly.
 *
 * **Why this owns the SQL.** MailerPress exposes no REST route that deletes
 * log rows, `EmailLogger` has no prune or delete method, and there is no
 * retention cron or WP-CLI command. The only removal anywhere is the full
 * table drop at uninstall. So there is nothing to wrap; the DELETE is written
 * here, parameterised, against the table name resolved from MailerPress's own
 * `Tables` enum rather than a hardcoded prefix.
 *
 * **On `test_sends_only`.** MailerPress has no `is_test` column — the schema
 * has no flag of any kind, and the `isTest` request flag is never persisted
 * (it only changes a mailer's return type). The sole marker is the subject
 * prefix `[MailerPress TEST] - `, and that string is translatable, so it
 * differs on a non-English site. The convenience filter therefore combines it
 * with a structural signal that does not depend on locale: campaign test sends
 * carry no campaign_id, batch_id or contact_id. Both are applied together, and
 * the ability says what it matched so the caller can check before confirming.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Prune_Email_Logs extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'prune-email-logs',
			'slug_label'     => __( 'Prune MailerPress email logs (destructive)', 'devxpert-pro' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/prune-email-logs',
			'args'           => array(
				'label'               => __( 'Prune MailerPress email logs (destructive)', 'devxpert-pro' ),
				'description'         => __( 'Delete email send-log rows in one call, matched by age, status, service, campaign, recipient, or subject pattern. Run with dry_run: true first to see exactly what matches, then pass confirm_count equal to that number. Aborts if the count has changed. MailerPress provides no delete route or retention policy for this table, so rows accumulate indefinitely.', 'devxpert-pro' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'dry_run'         => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => 'Default true: counts and samples matching rows without deleting. Set false, with a correct confirm_count, to actually delete.',
						),
						'confirm_count'   => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Required when dry_run is false. MUST equal the number of rows the filter matches right now.',
						),
						'older_than_days' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only rows created more than this many days ago.',
						),
						'status'          => array(
							'type'        => 'string',
							'enum'        => array( 'success', 'error', 'pending' ),
							'description' => 'Only rows with this send status.',
						),
						'service'         => array(
							'type'        => 'string',
							'description' => 'Only rows sent via this service, e.g. `php`, `smtp`, `brevo`.',
						),
						'campaign_id'     => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Only rows for this campaign.',
						),
						'to_email'        => array(
							'type'        => 'string',
							'description' => 'Only rows sent to this exact address.',
						),
						'subject_like'    => array(
							'type'        => 'string',
							'description' => 'SQL LIKE pattern against the subject, e.g. "[TEST]%". Use % as the wildcard; the value is escaped, so % and _ you type are treated as wildcards deliberately.',
						),
						'test_sends_only' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Match only test sends: the "[MailerPress TEST] - " subject prefix AND no campaign/batch/contact linkage. Note the prefix is translatable, so on a non-English site pass subject_like with your locale\'s wording instead.',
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
						'sub_group' => 'campaigns-destructive',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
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
			global $wpdb;

			$table = $this->table();

			list( $where, $params ) = $this->build_where( $input );

			// An unfiltered prune would silently empty the whole table. Deleting
			// everything should have to be asked for explicitly.
			if ( empty( $where ) ) {
				return array(
					'success'    => false,
					'message'    => __( 'No filter supplied, which would delete every log row. Pass at least one of older_than_days, status, service, campaign_id, to_email, subject_like, or test_sends_only.', 'devxpert-pro' ),
					'error_code' => 'refusing_unfiltered_prune',
				);
			}

			$clause = 'WHERE ' . implode( ' AND ', $where );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is prefix-derived; all values are prepared.
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} {$clause}", ...$params ) );

			$sample = $wpdb->get_results(
				$wpdb->prepare( "SELECT id, to_email, subject, status, service, campaign_id, created_at FROM {$table} {$clause} ORDER BY id LIMIT 5", ...$params ),
				ARRAY_A
			);
			// phpcs:enable

			$dry_run = ! array_key_exists( 'dry_run', $input ) || ! empty( $input['dry_run'] );

			if ( $dry_run ) {
				return array(
					'success' => true,
					'data'    => array(
						'dry_run'       => true,
						'matched'       => $count,
						'sample'        => is_array( $sample ) ? $sample : array(),
						'filters'       => $this->describe( $input ),
						'next_step'     => 0 === $count
							? __( 'Nothing matches this filter, so there is nothing to delete.', 'devxpert-pro' )
							: sprintf(
								/* translators: %d: number of matching rows */
								__( 'Re-run with dry_run: false and confirm_count: %d to delete these rows.', 'devxpert-pro' ),
								$count
							),
					),
				);
			}

			if ( ! array_key_exists( 'confirm_count', $input ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: number of matching rows */
						__( 'confirm_count is required when dry_run is false. This filter currently matches %d row(s).', 'devxpert-pro' ),
						$count
					),
					'error_code' => 'confirm_count_required',
				);
			}

			$confirm = (int) $input['confirm_count'];
			if ( $confirm !== $count ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: supplied count, 2: actual count */
						__( 'Guardrail mismatch: confirm_count %1$d does not match the %2$d row(s) this filter matches right now. Nothing was deleted. Re-run with dry_run: true to see the current set.', 'devxpert-pro' ),
						$confirm,
						$count
					),
					'error_code' => 'confirm_count_mismatch',
				);
			}

			if ( 0 === $count ) {
				return array(
					'success' => true,
					'data'    => array(
						'deleted' => 0,
						'filters' => $this->describe( $input ),
						'note'    => __( 'Nothing matched, so nothing was deleted.', 'devxpert-pro' ),
					),
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is prefix-derived; all values are prepared.
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} {$clause}", ...$params ) );

			if ( false === $deleted ) {
				return array(
					'success'    => false,
					'message'    => __( 'The delete failed at the database layer. Nothing was removed.', 'devxpert-pro' ),
					'error_code' => 'prune_failed',
				);
			}

			return array(
				'success' => true,
				'data'    => array(
					'deleted'  => (int) $deleted,
					'expected' => $count,
					'filters'  => $this->describe( $input ),
				),
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}

	/**
	 * Resolve the log table name.
	 *
	 * Prefers MailerPress's own Tables enum so a rename follows through, since
	 * the prefix is site-dependent and the literal is only a fallback.
	 *
	 * @return string
	 */
	private function table(): string {
		global $wpdb;

		$tables = '\\MailerPress\\Core\\Enums\\Tables';
		if ( class_exists( $tables ) && method_exists( $tables, 'get' ) && defined( $tables . '::MAILERPRESS_EMAIL_LOGS' ) ) {
			return (string) $tables::get( constant( $tables . '::MAILERPRESS_EMAIL_LOGS' ) );
		}

		return $wpdb->prefix . 'mailerpress_email_logs';
	}

	/**
	 * Build the WHERE fragments and their bound values.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{0: array<int, string>, 1: array<int, mixed>}
	 */
	private function build_where( array $input ): array {
		global $wpdb;

		$where  = array();
		$params = array();

		if ( ! empty( $input['older_than_days'] ) ) {
			$where[]  = 'created_at < DATE_SUB( NOW(), INTERVAL %d DAY )';
			$params[] = (int) $input['older_than_days'];
		}

		foreach ( array( 'status' => '%s', 'service' => '%s', 'to_email' => '%s' ) as $key => $fmt ) {
			$value = trim( (string) ( $input[ $key ] ?? '' ) );
			if ( '' !== $value ) {
				$where[]  = "{$key} = {$fmt}";
				$params[] = $value;
			}
		}

		if ( ! empty( $input['campaign_id'] ) ) {
			$where[]  = 'campaign_id = %d';
			$params[] = (int) $input['campaign_id'];
		}

		$subject_like = (string) ( $input['subject_like'] ?? '' );
		if ( '' !== $subject_like ) {
			$where[]  = 'subject LIKE %s';
			$params[] = $subject_like;
		}

		if ( ! empty( $input['test_sends_only'] ) ) {
			// Locale-dependent prefix AND the locale-independent structural
			// signal, because neither alone is trustworthy.
			$where[]  = 'subject LIKE %s';
			$params[] = '%' . $wpdb->esc_like( 'MailerPress TEST' ) . '%';
			$where[]  = 'campaign_id IS NULL AND batch_id IS NULL AND contact_id IS NULL';
		}

		return array( $where, $params );
	}

	/**
	 * Echo the applied filters back so the caller can see what was matched.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	private function describe( array $input ): array {
		$out = array();
		foreach ( array( 'older_than_days', 'status', 'service', 'campaign_id', 'to_email', 'subject_like', 'test_sends_only' ) as $key ) {
			if ( array_key_exists( $key, $input ) && '' !== $input[ $key ] && false !== $input[ $key ] ) {
				$out[ $key ] = $input[ $key ];
			}
		}
		return $out;
	}
}
