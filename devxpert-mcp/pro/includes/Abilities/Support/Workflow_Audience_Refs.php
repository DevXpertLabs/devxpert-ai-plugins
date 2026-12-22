<?php
/**
 * Resolve tag / list references inside workflow step settings to numeric ids.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/Support
 * @since      0.11.0
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\Support;

use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

/**
 * MailerPress's own step handlers demand a numeric id where their settings schema advertises text.
 *
 * `AddTagStepHandler::handle()` reads `settings['tag']`, casts it with `(int)`, and fails the job
 * with `Invalid tag ID` when the result is `<= 0` — yet `getDefinition()` publishes that same key
 * as `'type' => 'text'` labelled "Tag". `RemoveTagStepHandler` matches it, and the two list
 * handlers do the same with `settings['list']`. An agent reading the schema writes the tag's name,
 * MailerPress stores it without complaint, and the step only fails once a real subscriber reaches
 * it — by which time the failure is a retry row in a log nobody is watching.
 *
 * Measured on a production site: five `add_tag` steps on an ENABLED automation, 12 FAILED job
 * records over four days, and both target tags still at zero contacts.
 *
 * So the coercion belongs here, on the write path, in one place: a name is resolved to its id
 * before the workflow is stored, and an id that does not exist is rejected outright rather than
 * written and discovered later. Resolution is by name, case-insensitively, against MailerPress's
 * own tag and list tables — never a blind `(int)` cast, which is exactly the bug being fixed.
 *
 * @since 0.11.0
 */
final class Workflow_Audience_Refs {

	/**
	 * Step keys whose `settings['tag']` must be a tag id.
	 *
	 * @since 0.11.0
	 * @var   string[]
	 */
	private const TAG_STEPS = array( 'add_tag', 'remove_tag' );

	/**
	 * Step keys whose `settings['list']` must be a list id.
	 *
	 * @since 0.11.0
	 * @var   string[]
	 */
	private const LIST_STEPS = array( 'add_to_list', 'remove_from_list' );

	/**
	 * Per-request lookup caches: `array{0: array<string,int>, 1: array<int,bool>}` or null.
	 *
	 * @since 0.11.0
	 * @var   array<string, array{names: array<string, int>, ids: array<int, bool>}>|array<string, null>
	 */
	private static array $cache = array();

	/**
	 * Normalize every tag / list reference in a `nodes` payload.
	 *
	 * @since 0.11.0
	 *
	 * @param array<int, mixed> $nodes Nodes as supplied by the caller.
	 * @return array{nodes: array<int, mixed>, errors: string[], notes: string[]}
	 */
	public static function normalize_nodes( array $nodes ): array {
		$errors = array();
		$notes  = array();

		foreach ( $nodes as $index => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			$key = isset( $node['key'] ) ? (string) $node['key'] : '';
			if ( ! self::handles( $key ) ) {
				continue;
			}

			$label  = isset( $node['step_id'] ) ? (string) $node['step_id'] : (string) $index;
			$result = self::normalize_settings( $key, (array) ( $node['settings'] ?? array() ), $label );

			if ( null !== $result['error'] ) {
				$errors[] = $result['error'];
				continue;
			}
			if ( null !== $result['note'] ) {
				$notes[] = $result['note'];
			}

			$nodes[ $index ]['settings'] = $result['settings'];
		}

		return array(
			'nodes'  => $nodes,
			'errors' => $errors,
			'notes'  => $notes,
		);
	}

	/**
	 * Does this step key carry a tag / list reference we must resolve?
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Step key.
	 */
	public static function handles( string $key ): bool {
		return in_array( $key, self::TAG_STEPS, true ) || in_array( $key, self::LIST_STEPS, true );
	}

	/**
	 * Normalize one step's settings.
	 *
	 * @since 0.11.0
	 *
	 * @param string               $key      Step key — `add_tag`, `remove_tag`, `add_to_list`, `remove_from_list`.
	 * @param array<string, mixed> $settings The step's settings.
	 * @param string               $label    Step id (or index) used in error text.
	 * @return array{settings: array<string, mixed>, error: string|null, note: string|null}
	 */
	public static function normalize_settings( string $key, array $settings, string $label = '' ): array {
		$is_tag       = in_array( $key, self::TAG_STEPS, true );
		$settings_key = $is_tag ? 'tag' : 'list';
		$kind         = $is_tag ? 'tag' : 'list';
		$where        = '' === $label ? '' : sprintf( ' (step %s)', $label );

		// MailerPress's remove handlers also accept `tag_id` / `list_id`; honour
		// whichever the caller used, but always write back the canonical key the
		// add handlers read, so one payload works for both.
		$raw = $settings[ $settings_key ] ?? ( $settings[ $settings_key . '_id' ] ?? null );

		if ( null === $raw || '' === $raw || array() === $raw ) {
			return array(
				'settings' => $settings,
				'error'    => sprintf(
					/* translators: 1: step key, 2: settings key, 3: optional " (step x)" */
					__( '%1$s%3$s has no %2$s set. MailerPress would store the step and fail the job for every subscriber who reaches it.', 'devxpert-mcp' ),
					$key,
					$settings_key,
					$where
				),
				'note'     => null,
			);
		}

		$map = self::lookup( $kind );
		if ( null === $map ) {
			return array(
				'settings' => $settings,
				'error'    => sprintf(
					/* translators: 1: "tag" or "list", 2: optional " (step x)" */
					__( 'Could not read the MailerPress %1$s list to validate %2$s, so nothing was written.', 'devxpert-mcp' ),
					$kind,
					$where
				),
				'note'     => null,
			);
		}

		$note = null;

		if ( is_numeric( $raw ) ) {
			$id = (int) $raw;
			if ( $id <= 0 || ! isset( $map['ids'][ $id ] ) ) {
				return array(
					'settings' => $settings,
					'error'    => sprintf(
						/* translators: 1: step key, 2: optional " (step x)", 3: "tag"/"list", 4: the id, 5: valid ids */
						__( '%1$s%2$s references %3$s id %4$s, which does not exist on this site. Nothing was written. Valid ids: %5$s', 'devxpert-mcp' ),
						$key,
						$where,
						$kind,
						(string) $raw,
						implode( ', ', array_map( 'strval', array_keys( $map['ids'] ) ) )
					),
					'note'     => null,
				);
			}
		} else {
			$needle = strtolower( trim( (string) $raw ) );
			if ( ! isset( $map['names'][ $needle ] ) ) {
				return array(
					'settings' => $settings,
					'error'    => sprintf(
						/* translators: 1: step key, 2: optional " (step x)", 3: "tag"/"list", 4: the name, 5: known names */
						__( '%1$s%2$s references %3$s "%4$s", which does not exist on this site. MailerPress requires a numeric id here and would fail the job at run time. Nothing was written. Known %3$ss: %5$s', 'devxpert-mcp' ),
						$key,
						$where,
						$kind,
						(string) $raw,
						implode( ', ', array_keys( $map['names'] ) )
					),
					'note'     => null,
				);
			}

			$id   = $map['names'][ $needle ];
			$note = sprintf(
				/* translators: 1: step key, 2: optional " (step x)", 3: "tag"/"list", 4: name, 5: resolved id */
				__( '%1$s%2$s: resolved %3$s "%4$s" to id %5$d — MailerPress requires the id, not the name.', 'devxpert-mcp' ),
				$key,
				$where,
				$kind,
				(string) $raw,
				$id
			);
		}

		// Write the id back as a string: that is the shape MailerPress's own editor
		// stores, and every handler casts with `(int)` on read regardless.
		$settings[ $settings_key ] = (string) $id;
		unset( $settings[ $settings_key . '_id' ] );

		return array(
			'settings' => $settings,
			'error'    => null,
			'note'     => $note,
		);
	}

	/**
	 * Build (and cache for this request) the name -> id and id -> true maps.
	 *
	 * @since 0.11.0
	 *
	 * @param string $kind `tag` or `list`.
	 * @return array{names: array<string, int>, ids: array<int, bool>}|null Null when the lookup failed.
	 */
	private static function lookup( string $kind ): ?array {
		if ( array_key_exists( $kind, self::$cache ) ) {
			return self::$cache[ $kind ];
		}

		$route    = 'tag' === $kind ? 'tags' : 'list';
		$id_field = 'tag' === $kind ? 'tag_id' : 'list_id';

		$envelope = MailerPress_Guard::to_envelope(
			MailerPress_Guard::dispatch_rest( 'GET', $route, array( 'perPages' => 200, 'paged' => 1 ) )
		);

		if ( empty( $envelope['success'] ) || ! isset( $envelope['data']['posts'] ) || ! is_array( $envelope['data']['posts'] ) ) {
			self::$cache[ $kind ] = null;
			return null;
		}

		$names = array();
		$ids   = array();

		foreach ( $envelope['data']['posts'] as $row ) {
			// MailerPress hands these back from `$wpdb->get_results()` in its
			// default OBJECT mode, so a row is a stdClass and not an array.
			if ( is_object( $row ) ) {
				$row = (array) $row;
			}
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = (int) ( $row[ $id_field ] ?? ( $row['id'] ?? 0 ) );
			if ( $id <= 0 ) {
				continue;
			}
			$ids[ $id ] = true;
			$name       = strtolower( trim( (string) ( $row['name'] ?? '' ) ) );
			if ( '' !== $name ) {
				$names[ $name ] = $id;
			}
		}

		self::$cache[ $kind ] = array(
			'names' => $names,
			'ids'   => $ids,
		);

		return self::$cache[ $kind ];
	}

	/**
	 * Drop the per-request caches. Used by tests, and after a tag / list is created.
	 *
	 * @since 0.11.0
	 */
	public static function flush(): void {
		self::$cache = array();
	}
}
