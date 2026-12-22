<?php
/**
 * Ability: mailerpress/find-workflows-using
 *
 * Given a tag or list id, returns every automation that references it — in a
 * trigger, an action, or a condition — so it can be renamed or deleted without
 * silently breaking a workflow that depends on it.
 *
 * **Why an eyeball scan misses cases.** The id is stored under four different
 * JSON shapes depending on the step, and nothing surfaces the relationship:
 *
 *   | Step                                   | Where the id lives                    |
 *   |----------------------------------------|---------------------------------------|
 *   | TRIGGER `tag_added` / `list_added`     | `settings.tag_id` / `settings.list_id`|
 *   | ACTION `add_tag` / `remove_tag` etc.   | `settings.tag` / `settings.list`      |
 *   |                                        | (legacy fallback: `..._id`)           |
 *   | TRIGGER `mailerpress_contact_optin`    | `settings.tags[]` / `settings.lists[]`|
 *   | CONDITION                              | `settings.condition.rules[].value`    |
 *   |                                        | where `field` is `mp_has_tag`         |
 *   |                                        | or `mp_in_list`                       |
 *
 * Three further traps, all handled here:
 *
 *   - Ids are stored as **strings**, so a numeric comparison misses them.
 *   - A condition `value` may be a **scalar or an array** — MailerPress
 *     collapses single-element arrays when normalising, so both occur.
 *   - A condition `value` may be a **name rather than an id**, because the
 *     evaluator resolves names at read time. Passing `name` catches those.
 *
 * `settings._tag_name` / `_list_name` are display-only sidecars and are never
 * treated as authoritative — they are reported, not matched on.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Workflows
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Workflows;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Find_Workflows_Using extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'find-workflows-using',
			'slug_label'     => __( 'Find MailerPress workflows using a tag or list', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/find-workflows-using',
			'args'           => array(
				'label'               => __( 'Find MailerPress workflows using a tag or list', 'devxpert-mcp' ),
				'description'         => __( 'Returns every automation that references a given tag or list — in a trigger, an action, or a condition — with the exact steps involved. Call this before renaming or deleting a tag or list: nothing else surfaces the dependency, and the id is stored under four different JSON shapes, so scanning by eye reliably misses cases. Pass `name` as well as `id` to also catch conditions that reference the tag or list by name.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'type', 'id' ),
					'properties' => array(
						'type' => array(
							'type'        => 'string',
							'enum'        => array( 'tag', 'list' ),
							'description' => 'Whether the id is a tag id or a list id.',
						),
						'id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'The tag or list id to search for.',
						),
						'name' => array(
							'type'        => 'string',
							'description' => 'Optional. The tag or list NAME, to also catch condition rules that reference it by name rather than id — MailerPress resolves those at read time, so both forms occur in practice.',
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
						'sub_group' => 'workflows',
						'tab_group' => MailerPress_Guard::TAB_GROUP,
					),
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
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

			$type = (string) ( $input['type'] ?? '' );
			$id   = (int) ( $input['id'] ?? 0 );
			$name = trim( (string) ( $input['name'] ?? '' ) );

			if ( ! in_array( $type, array( 'tag', 'list' ), true ) || $id <= 0 ) {
				return array(
					'success'    => false,
					'message'    => __( 'type must be "tag" or "list", and a positive id is required.', 'devxpert-mcp' ),
					'error_code' => 'invalid_lookup_input',
				);
			}

			$steps_t = $wpdb->prefix . 'mailerpress_automations_steps';
			$auto_t  = $wpdb->prefix . 'mailerpress_automations';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are prefix-derived; no user input interpolated.
			$rows = $wpdb->get_results(
				"SELECT s.id, s.automation_id, s.step_id, s.type, s.`key`, s.settings,
				        a.name AS automation_name, a.status AS automation_status
				   FROM {$steps_t} s
				   LEFT JOIN {$auto_t} a ON a.id = s.automation_id
			   ORDER BY s.automation_id, s.id",
				ARRAY_A
			);

			$rows = is_array( $rows ) ? $rows : array();

			$matches   = array();
			$by_wf     = array();
			$scanned   = 0;
			$unreadable = 0;

			foreach ( $rows as $row ) {
				++$scanned;

				$settings = json_decode( (string) ( $row['settings'] ?? '' ), true );
				if ( ! is_array( $settings ) ) {
					++$unreadable;
					continue;
				}

				$where = $this->match( $settings, $type, $id, $name );
				if ( empty( $where ) ) {
					continue;
				}

				$wf_id = (int) ( $row['automation_id'] ?? 0 );

				$matches[] = array(
					'automation_id'     => $wf_id,
					'automation_name'   => (string) ( $row['automation_name'] ?? '' ),
					'automation_status' => (string) ( $row['automation_status'] ?? '' ),
					'step_id'           => (string) ( $row['step_id'] ?? '' ),
					'step_type'         => (string) ( $row['type'] ?? '' ),
					'step_key'          => (string) ( $row['key'] ?? '' ),
					'matched_in'        => $where,
					'display_name'      => (string) ( $settings[ '_' . $type . '_name' ] ?? '' ),
				);

				$by_wf[ $wf_id ] = ( $by_wf[ $wf_id ] ?? 0 ) + 1;
			}

			$data = array(
				'type'              => $type,
				'id'                => $id,
				'matches'           => $matches,
				'match_count'       => count( $matches ),
				'workflow_count'    => count( $by_wf ),
				'workflow_ids'      => array_map( 'intval', array_keys( $by_wf ) ),
				'steps_scanned'     => $scanned,
				'safe_to_delete'    => empty( $matches ),
			);

			if ( $unreadable > 0 ) {
				// Silently skipping unreadable rows would let this report
				// "safe to delete" on evidence it never actually examined.
				$data['unreadable_steps'] = $unreadable;
				$data['warning']          = sprintf(
					/* translators: %d: number of steps whose settings could not be parsed */
					__( '%d step(s) have settings that are not valid JSON and could not be searched, so this result is not exhaustive. Treat "safe to delete" with caution.', 'devxpert-mcp' ),
					$unreadable
				);
				$data['safe_to_delete'] = false;
			}

			if ( '' === $name ) {
				$data['note'] = __( 'Searched by id only. Condition rules can also reference a tag or list by name — pass `name` to cover those too.', 'devxpert-mcp' );
			}

			return array(
				'success' => true,
				'data'    => $data,
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}

	/**
	 * Find every place in one step's settings that references the target.
	 *
	 * @param array<string, mixed> $settings Decoded step settings.
	 * @param string               $type     `tag` or `list`.
	 * @param int                  $id       Target id.
	 * @param string               $name     Optional target name.
	 * @return array<int, string> Human-readable locations; empty when no match.
	 */
	private function match( array $settings, string $type, int $id, string $name ): array {
		$found = array();

		// Ids are persisted as strings, so compare loosely against both forms
		// rather than with a strict integer comparison.
		$is_target = static function ( $value ) use ( $id, $name ): bool {
			if ( is_scalar( $value ) ) {
				$v = trim( (string) $value );
				if ( '' === $v ) {
					return false;
				}
				if ( $v === (string) $id ) {
					return true;
				}
				return '' !== $name && 0 === strcasecmp( $v, $name );
			}
			return false;
		};

		// 1. TRIGGER shape: settings.tag_id / settings.list_id
		$trigger_key = $type . '_id';
		if ( isset( $settings[ $trigger_key ] ) && $is_target( $settings[ $trigger_key ] ) ) {
			$found[] = 'trigger.' . $trigger_key;
		}

		// 2. ACTION shape: settings.tag / settings.list (singular, no suffix)
		if ( isset( $settings[ $type ] ) && $is_target( $settings[ $type ] ) ) {
			$found[] = 'action.' . $type;
		}

		// 3. Optin trigger: settings.tags[] / settings.lists[]
		$plural = $type . 's';
		if ( isset( $settings[ $plural ] ) && is_array( $settings[ $plural ] ) ) {
			foreach ( $settings[ $plural ] as $value ) {
				if ( $is_target( $value ) ) {
					$found[] = 'trigger.' . $plural . '[]';
					break;
				}
			}
		}

		// 4. CONDITION: settings.condition.rules[] where field names the type.
		$field = 'tag' === $type ? 'mp_has_tag' : 'mp_in_list';
		$rules = $settings['condition']['rules'] ?? null;
		if ( is_array( $rules ) ) {
			foreach ( $rules as $index => $rule ) {
				$rule = (array) $rule;
				if ( ( $rule['field'] ?? '' ) !== $field ) {
					continue;
				}

				// `value` is a scalar OR an array — MailerPress collapses
				// single-element arrays when normalising, so both occur.
				$value = $rule['value'] ?? null;
				$hit   = false;

				if ( is_array( $value ) ) {
					foreach ( $value as $item ) {
						if ( $is_target( $item ) ) {
							$hit = true;
							break;
						}
					}
				} else {
					$hit = $is_target( $value );
				}

				if ( $hit ) {
					$found[] = sprintf( 'condition.rules[%d].value (%s)', (int) $index, $field );
				}
			}
		}

		return $found;
	}
}
