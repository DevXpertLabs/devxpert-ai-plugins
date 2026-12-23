<?php
/**
 * Ability: mailerpress/update-workflow-step
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Workflows
 * @since      0.9.12
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Workflows;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;
use Devxpert_Pro\Includes\Abilities\Support\Workflow_Audience_Refs;

defined( 'ABSPATH' ) || exit;

/**
 * Ability: mailerpress/update-workflow-step
 *
 * Edits ONE node of a live automation in place — its `settings`,
 * `next_step_id`, `alternative_step_id`, or canvas `position` — touching
 * nothing else.
 *
 * **Why this cannot go through the REST route.** MailerPress's only workflow
 * write is `PUT workflows/{id}`, and it is not an update: it calls
 * `StepRepository::deleteByAutomationId()` and then re-`create()`s every node
 * from the request body (Api/Workflows.php:2715-2735). Three consequences,
 * all of them silent:
 *
 *   1. Every step row's numeric primary key changes on every save.
 *   2. Branch rows are destroyed and rebuilt from `settings['branches']`
 *      alone, because they foreign-key to that churning primary key.
 *   3. Any step_id present before but absent from the request has its linked
 *      `campaign_type = 'automation'` campaigns **and their batches hard
 *      deleted** (Api/Workflows.php:2683-2711). Omitting one node from a
 *      "partial" update therefore destroys real campaigns.
 *
 * In-flight subscriber jobs survive that churn only incidentally: jobs store
 * `next_step_id` as the VARCHAR `step_id` UUID and resolve it with
 * `findByStepId()`, so as long as the caller echoes every UUID back verbatim,
 * nothing notices. Change or drop a UUID and every job parked on it goes
 * `FAILED` with no retry and no reconciliation
 * (Core/Workflows/Services/WorkflowExecutor.php:127-140).
 *
 * That is a lot of blast radius for "fix one delay value". So this ability
 * uses `StepRepository::update()` instead — an in-place, single-row UPDATE
 * that MailerPress ships but never calls itself. No delete, no re-insert, no
 * primary-key churn, no branch rebuild, and no campaign deletion is even
 * reachable from this path.
 *
 * Scope is deliberately narrow: it cannot add or remove nodes, and cannot
 * change a node's `type` or `key`. Those reshape the graph, and reshaping the
 * graph is exactly when you want the explicitness of `update-workflow`.
 */
final class Update_Workflow_Step extends Ability_Definition {

	/**
	 * MailerPress's step repository. Ships with an in-place `update()` that
	 * nothing in either plugin calls.
	 */
	private const REPOSITORY = '\\MailerPress\\Core\\Workflows\\Repositories\\StepRepository';

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'update-workflow-step',
			'slug_label'     => __( 'Update one MailerPress workflow step', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/update-workflow-step',
			'args'           => array(
				'label'               => __( 'Update one MailerPress workflow step', 'devxpert-mcp' ),
				'description'         => __( 'Edit a single node of an existing automation in place — its settings, next_step_id, alternative_step_id, or canvas position — leaving every other node untouched. Use this for a wrong delay, a wrong template id, or a mis-wired branch. Unlike a full workflow update it cannot disturb other steps, rebuild branches, or delete automation campaigns, and it preserves subscribers\' in-flight progress. It cannot add or remove nodes, or change a node\'s type or key; use update-workflow for structural changes.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'id', 'step_id' ),
					'properties' => array(
						'id'                  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'Workflow (automation) id.',
						),
						'step_id'             => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => 'The step_id of the node to edit, as returned by get-workflow. This is the UUID string, not the numeric row id. Must already exist in this workflow.',
						),
						'settings'            => array(
							'type'        => 'object',
							'description' => 'Replacement settings for this node — replaces them wholesale rather than merging, so send the complete object. The canvas position is carried over automatically unless you also pass `position`. Omit to leave settings untouched.',
						),
						'next_step_id'        => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'Re-point this node\'s primary branch. Null terminates the branch. Must reference an existing step_id in this workflow.',
						),
						'alternative_step_id' => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'Re-point this node\'s alternative (false) branch, for CONDITION nodes. Must reference an existing step_id in this workflow.',
						),
						'position'            => array(
							'type'        => 'object',
							'description' => 'Canvas position for the editor, e.g. {"x":120,"y":340}. Cosmetic only; stored inside settings as _position.',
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
						'readonly'    => false,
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
			$id      = (int) ( $input['id'] ?? 0 );
			$step_id = trim( (string) ( $input['step_id'] ?? '' ) );

			if ( $id <= 0 || '' === $step_id ) {
				return array(
					'success'    => false,
					'message'    => __( 'A positive workflow id and a non-empty step_id are both required.', 'devxpert-mcp' ),
					'error_code' => 'invalid_step_input',
				);
			}

			$has_change = false;
			foreach ( array( 'settings', 'next_step_id', 'alternative_step_id', 'position' ) as $key ) {
				if ( array_key_exists( $key, $input ) ) {
					$has_change = true;
					break;
				}
			}

			if ( ! $has_change ) {
				return array(
					'success'    => false,
					'message'    => __( 'Nothing to change — supply at least one of settings, next_step_id, alternative_step_id, or position.', 'devxpert-mcp' ),
					'error_code' => 'empty_step_patch',
				);
			}

			$repository = self::REPOSITORY;
			if ( ! class_exists( $repository ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %s: fully-qualified class name */
						__( 'MailerPress is active but %s is not available, so this ability cannot run. The installed MailerPress version may not provide it.', 'devxpert-mcp' ),
						$repository
					),
					'error_code' => 'mailerpress_api_missing',
				);
			}

			$repo = new $repository();

			// Scope everything to this automation. `findByStepId()` searches by
			// UUID across the whole table, so resolving the target through the
			// automation's own step list is what stops an id collision from
			// editing a step in a different workflow.
			$steps = (array) $repo->findByAutomationId( $id );

			if ( empty( $steps ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %d: workflow id */
						__( 'Workflow %d has no steps, or does not exist. Nothing was changed.', 'devxpert-mcp' ),
						$id
					),
					'error_code' => 'workflow_has_no_steps',
				);
			}

			$known  = array();
			$target = null;
			foreach ( $steps as $step ) {
				if ( ! is_object( $step ) || ! method_exists( $step, 'getStepId' ) ) {
					continue;
				}
				$uuid    = (string) $step->getStepId();
				$known[] = $uuid;
				if ( $uuid === $step_id ) {
					$target = $step;
				}
			}

			if ( null === $target ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: requested step_id, 2: workflow id, 3: comma-separated list of valid step ids */
						__( 'No step with step_id %1$s exists in workflow %2$d, so nothing was changed. This workflow\'s steps are: %3$s', 'devxpert-mcp' ),
						$step_id,
						$id,
						implode( ', ', array_filter( $known ) )
					),
					'error_code' => 'workflow_step_not_found',
				);
			}

			// A branch pointing at a step that isn't there is accepted without
			// complaint and only breaks later, when a subscriber reaches it.
			$branch_error = $this->validate_branches( $input, $known, $step_id );
			if ( null !== $branch_error ) {
				return $branch_error;
			}

			$data = array();

			$normalized_note = null;

			if ( array_key_exists( 'settings', $input ) ) {
				$settings = (array) $input['settings'];
				$current  = (array) ( $target->getSettings() ?? array() );

				// An `add_tag` / `add_to_list` step needs a numeric id; its own
				// schema says text, so a name arrives here looking valid and
				// only fails once a subscriber reaches the step.
				$step_key = method_exists( $target, 'getKey' ) ? (string) $target->getKey() : '';
				if ( Workflow_Audience_Refs::handles( $step_key ) ) {
					$refs = Workflow_Audience_Refs::normalize_settings( $step_key, $settings, $step_id );
					if ( null !== $refs['error'] ) {
						return array(
							'success'    => false,
							'message'    => $refs['error'],
							'error_code' => 'workflow_audience_ref_invalid',
						);
					}
					$settings        = $refs['settings'];
					$normalized_note = $refs['note'];
				}

				// `_position` is injected into settings by MailerPress itself
				// rather than being a real setting, so a wholesale settings
				// replace would silently reset the node's canvas position.
				if ( array_key_exists( 'position', $input ) ) {
					$settings['_position'] = (array) $input['position'];
				} elseif ( ! array_key_exists( '_position', $settings ) && isset( $current['_position'] ) ) {
					$settings['_position'] = $current['_position'];
				}

				$data['settings'] = $settings;
			} elseif ( array_key_exists( 'position', $input ) ) {
				$settings              = (array) ( $target->getSettings() ?? array() );
				$settings['_position'] = (array) $input['position'];
				$data['settings']      = $settings;
			}

			foreach ( array( 'next_step_id', 'alternative_step_id' ) as $key ) {
				if ( array_key_exists( $key, $input ) ) {
					$value        = $input[ $key ];
					$data[ $key ] = ( null === $value || '' === $value ) ? null : (string) $value;
				}
			}

			$row_id = (int) $target->getId();
			$ok     = (bool) $repo->update( $row_id, $data );

			if ( ! $ok ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: step id, 2: workflow id */
						__( 'MailerPress reported no rows updated for step %1$s in workflow %2$d. Nothing was changed.', 'devxpert-mcp' ),
						$step_id,
						$id
					),
					'error_code' => 'workflow_step_not_updated',
				);
			}

			// Custom triggers re-register on this hook, and a changed trigger
			// setting is otherwise not picked up until the next save.
			do_action( 'mailerpress_workflow_updated', $id );

			return array(
				'success' => true,
				'data'    => array(
					'workflow_id'  => $id,
					'step_id'      => $step_id,
					'row_id'       => $row_id,
					'changed_keys' => array_keys( $data ),
					'steps_total'  => count( $known ),
					'note'         => __( 'Updated in place — no other step was rewritten, no branch rebuilt, and no campaign affected.', 'devxpert-mcp' ),
					'normalized'   => $normalized_note,
				),
			);
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}

	/**
	 * Reject branch targets that do not exist in this workflow.
	 *
	 * MailerPress accepts a dangling `next_step_id` without complaint; the
	 * breakage only appears later, when a subscriber reaches that node, finds
	 * nothing, and the job is marked FAILED with no retry.
	 *
	 * @param array<string, mixed> $input   Ability input.
	 * @param array<int, string>   $known   Every step_id in this workflow.
	 * @param string               $step_id The node being edited.
	 * @return array<string, mixed>|null Error envelope, or null when valid.
	 */
	private function validate_branches( array $input, array $known, string $step_id ): ?array {
		foreach ( array( 'next_step_id', 'alternative_step_id' ) as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			$target = $input[ $key ];
			if ( null === $target || '' === $target ) {
				continue; // Terminating a branch is legitimate.
			}

			$target = (string) $target;

			if ( $target === $step_id ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: branch key, 2: step id */
						__( '%1$s points step %2$s at itself, which would loop forever. Nothing was changed.', 'devxpert-mcp' ),
						$key,
						$step_id
					),
					'error_code' => 'workflow_step_self_reference',
				);
			}

			if ( ! in_array( $target, $known, true ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: 1: branch key, 2: target step id, 3: comma-separated valid step ids */
						__( '%1$s points at %2$s, which is not a step in this workflow. MailerPress would accept this and strand any subscriber who reaches it, so nothing was changed. Valid steps: %3$s', 'devxpert-mcp' ),
						$key,
						$target,
						implode( ', ', array_filter( $known ) )
					),
					'error_code' => 'workflow_step_dangling_branch',
				);
			}
		}

		return null;
	}
}
