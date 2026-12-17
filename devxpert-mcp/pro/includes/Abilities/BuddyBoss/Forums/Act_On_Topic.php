<?php
/**
 * Ability: buddyboss/act-on-topic
 *
 * Toggle a topic's state: close, sticky, spam, trash, favorite, subscribe.
 *
 * The route takes `action` together with a `value` boolean, and `value` is the
 * DESIRED STATE rather than a toggle: `rest_update_close()` closes an open topic
 * only when `value` is truthy and opens a closed one only when it is falsy, so
 * the handlers are already idempotent. Omitting `value` is the trap — it
 * defaults to empty, which means every call lands in the "open it" branch
 * whatever the caller meant. This ability therefore always sends `value`
 * explicitly, and takes its input as desired states (`closed: true`) to match.
 *
 * It still reads the topic first, but only to report `changed` honestly, and it
 * re-reads afterwards to confirm the state actually holds. That verification
 * earns its place: bbPress's handlers re-save the post, so one action within a
 * call can overwrite another, and "the request succeeded" is not evidence the
 * state changed.
 *
 * `merge` and `split` are deliberately NOT here. They also live on the actions
 * controller, but they rewrite the parent of every reply in a thread and cannot
 * be undone, which puts them in a different risk class from a flag that can be
 * toggled back. They live in `restructure-topic` with their own guardrails.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Forums
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Forums;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Act_On_Topic extends Ability_Definition {

	/**
	 * Desired-state parameter => the BuddyBoss action that toggles it, and the
	 * field on the topic record that reports its current value.
	 *
	 * @var array<string, array{action: string, field: string}>
	 */
	private const TOGGLES = array(
		'closed'       => array(
			'action' => 'close',
			'field'  => 'is_closed',
		),
		'sticky'       => array(
			'action' => 'sticky',
			'field'  => 'is_sticky',
		),
		'super_sticky' => array(
			'action' => 'super_sticky',
			'field'  => 'is_super_sticky',
		),
		'spam'         => array(
			'action' => 'spam',
			'field'  => 'is_spam',
		),
	);

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'act-on-topic',
			'slug_label'     => __( 'BuddyBoss Act On Topic', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/act-on-topic',
			'args'           => array(
				'label'               => __( 'Close, pin, spam or trash a topic', 'devxpert-pro' ),
				'description'         => __( 'Sets a topic\'s state: closed, sticky, super_sticky or spam. Pass the state you want as a boolean — closed=true to close, closed=false to reopen — rather than a verb. BuddyBoss\'s own route is a toggle, so sending the same action twice undoes it; this reads the topic first and does nothing when it is already in the requested state, reporting changed=false. Safe to retry. The final state is read back and compared with what you asked for, and anything that did not hold is named in not_applied — bbPress handlers can overwrite each other within one call, so success from the write alone is not proof the state changed. Use trash=true to move a topic to the trash, which is reversible from wp-admin. Merging and splitting topics are NOT here: they rewrite every reply\'s parent irreversibly and live in restructure-topic.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'topic_id' ),
					'properties' => array(
						'topic_id'     => array(
							'type'        => 'integer',
							'description' => 'The topic. See list-topics.',
						),
						'closed'       => array(
							'type'        => 'boolean',
							'description' => 'true closes the topic to new replies, false reopens it.',
						),
						'sticky'       => array(
							'type'        => 'boolean',
							'description' => 'Pin to the top of its forum.',
						),
						'super_sticky' => array(
							'type'        => 'boolean',
							'description' => 'Pin across all forums.',
						),
						'spam'         => array(
							'type'        => 'boolean',
							'description' => 'Mark as spam, or unmark it.',
						),
						'trash'        => array(
							'type'        => 'boolean',
							'description' => 'true moves the topic to the trash. Reversible from wp-admin; not a permanent delete.',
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
						'sub_group' => 'forums',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'forums' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$topic_id = (int) ( $input['topic_id'] ?? 0 );
			if ( $topic_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'topic_id is required. Use list-topics to find it.', 'devxpert-pro' ),
					'devxpert_missing_topic_id'
				);
			}

			// Deliberate order, not the schema's: the sticky handlers re-save the
			// post, which can reset the status a close has just written. Applying
			// the sticky family first and the status-bearing actions last keeps
			// them from overwriting one another.
			$order     = array( 'sticky', 'super_sticky', 'closed', 'spam' );
			$requested = array();
			foreach ( $order as $key ) {
				if ( array_key_exists( $key, $input ) ) {
					$requested[ $key ] = (bool) $input[ $key ];
				}
			}

			$wants_trash = ! empty( $input['trash'] );

			if ( empty( $requested ) && ! $wants_trash ) {
				return BuddyBoss_Guard::failure(
					__( 'Pass at least one of closed, sticky, super_sticky, spam or trash.', 'devxpert-pro' ),
					'devxpert_nothing_to_do'
				);
			}

			// Read current state BEFORE acting: the route toggles, so acting
			// without knowing the starting point is how "close this" becomes
			// "reopen this".
			$current = $this->current_state( $topic_id );
			if ( isset( $current['error'] ) ) {
				return $current['error'];
			}

			$applied   = array();
			$unchanged = array();

			foreach ( $requested as $key => $want ) {
				$field = self::TOGGLES[ $key ]['field'];
				$have  = ! empty( $current['topic'][ $field ] );

				if ( $have === $want ) {
					$unchanged[] = $key;
					continue;
				}

				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch(
						'POST',
						'topics/action/' . $topic_id,
						array(
							'action' => self::TOGGLES[ $key ]['action'],
							// Always sent. Left out, it defaults to empty and the
							// handler reads that as "open/unstick/unspam it"
							// regardless of what was asked for.
							'value'  => $want,
						)
					)
				);

				if ( empty( $envelope['success'] ) ) {
					// Report what already succeeded — a partial application the
					// caller cannot see is worse than the failure itself.
					return BuddyBoss_Guard::failure(
						sprintf(
							/* translators: 1: the state that failed, 2: the underlying message, 3: states already applied */
							__( 'Setting %1$s failed: %2$s. Already applied before the failure: %3$s.', 'devxpert-pro' ),
							$key,
							(string) ( $envelope['message'] ?? __( 'unknown error', 'devxpert-pro' ) ),
							empty( $applied ) ? __( 'none', 'devxpert-pro' ) : implode( ', ', $applied )
						),
						'devxpert_partial_action_failure'
					);
				}

				$applied[] = $key;
			}

			if ( $wants_trash ) {
				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch(
						'POST',
						'topics/action/' . $topic_id,
						array(
							'action' => 'trash',
							'value'  => true,
						)
					)
				);

				if ( empty( $envelope['success'] ) ) {
					return $envelope;
				}

				$applied[] = 'trash';
			}

			$data = array(
				'topic_id'  => $topic_id,
				'changed'   => ! empty( $applied ),
				'applied'   => $applied,
				'unchanged' => $unchanged,
				'note'      => empty( $applied )
					? __( 'The topic was already in every state you asked for, so nothing was sent. This ability is safe to retry.', 'devxpert-pro' )
					: null,
			);

			// Re-read and compare. bbPress's handlers interact — the sticky ones
			// rewrite post status — so "the request succeeded" is not evidence
			// that the state actually changed. Anything that did not stick is
			// named, because a silently reverted moderation action is worse than
			// a failed one.
			if ( ! empty( $applied ) && ! $wants_trash ) {
				$after = $this->current_state( $topic_id );

				if ( ! isset( $after['error'] ) ) {
					$diverged = array();

					foreach ( $requested as $key => $want ) {
						$field = self::TOGGLES[ $key ]['field'];
						if ( ! empty( $after['topic'][ $field ] ) !== $want ) {
							$diverged[] = $key;
						}
					}

					$data['verified'] = empty( $diverged );

					if ( ! empty( $diverged ) ) {
						$data['not_applied'] = $diverged;
						$data['warnings']    = array(
							sprintf(
								/* translators: %s: comma-separated state names */
								__( 'These states did not hold after the write: %s. bbPress handlers can overwrite one another within a single call — re-run this ability with only the affected state to set it on its own.', 'devxpert-pro' ),
								implode( ', ', $diverged )
							),
						);
					}
				}
			}

			return BuddyBoss_Guard::success( $data );
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Read the topic's current flags.
	 *
	 * @param int $topic_id Topic id.
	 * @return array{topic?: array<string, mixed>, error?: array<string, mixed>}
	 */
	private function current_state( int $topic_id ): array {
		$envelope = BuddyBoss_Guard::to_envelope(
			BuddyBoss_Guard::dispatch( 'GET', 'topics/' . $topic_id )
		);

		if ( empty( $envelope['success'] ) ) {
			return array( 'error' => $envelope );
		}

		$raw = (array) $envelope['data'];
		$raw = isset( $raw[0] ) ? (array) $raw[0] : $raw;

		return array( 'topic' => Forum_Shapes::topic( $raw ) );
	}
}
