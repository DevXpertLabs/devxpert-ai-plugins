<?php
/**
 * Ability: buddyboss/manage-group-settings
 *
 * Read and write a group's per-section settings.
 *
 * Kept apart from `manage-group` because the two have genuinely different
 * shapes. A group's name and privacy are fields on a record; its settings are a
 * bag of toggles whose membership is decided at runtime by which components are
 * active, which BuddyBoss version is installed, and which add-ons are present.
 * There is no fixed schema to declare, and pretending otherwise would mean an
 * input schema that is wrong on most sites.
 *
 * So `action=get` is not merely a read — it is how a caller discovers what is
 * settable at all. The write takes an arbitrary `fields` object, and the
 * response reports the section's state afterwards so the effect is visible
 * rather than assumed. A field name BuddyBoss does not recognise is silently
 * ignored by the route, which is why the after-state is returned instead of an
 * echo of the request.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Groups
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Groups;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Manage_Group_Settings extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'manage-group-settings',
			'slug_label'     => __( 'BuddyBoss Manage Group Settings', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/manage-group-settings',
			'args'           => array(
				'label'               => __( 'Read or change a group\'s settings', 'devxpert-pro' ),
				'description'         => __( 'Reads and writes what a group can DO — its forum, invite permissions, media rules and privacy controls — as opposed to manage-group, which writes what a group IS. Always call action=get first: the available settings are decided at runtime by which components and add-ons are active, so there is no fixed list and this is the only way to learn the field names for a given site. action=set takes a fields object of those names. BuddyBoss silently ignores names it does not recognise, so the response reports the section state afterwards rather than echoing what you sent — compare it to confirm the change landed. Privacy is protected on partial writes: BuddyBoss resets an omitted group-status to public rather than leaving it alone, so the current value is re-submitted unless you name one.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'action', 'group_id' ),
					'properties' => array(
						'action'   => array(
							'type'        => 'string',
							'enum'        => array( 'get', 'set' ),
							'description' => 'get lists the settable fields and their values; set writes them.',
						),
						'group_id' => array(
							'type'        => 'integer',
							'description' => 'The group. See list-groups.',
						),
						'section'  => array(
							'type'        => 'string',
							'default'     => 'group-settings',
							'description' => 'Which settings section, by BuddyBoss nav slug: `group-settings` holds privacy, invite and post permissions; `edit-details` holds name and description; `forum` appears only when group forums are active; add-ons register more (LearnDash adds `courses`). Not a fixed list — pass an unknown one and the error names what this group actually offers.',
						),
						'fields'   => array(
							'type'        => 'object',
							'description' => 'set only. Field name to value, using names returned by action=get.',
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
						'sub_group' => 'groups',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'groups' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$action   = (string) ( $input['action'] ?? '' );
			$group_id = (int) ( $input['group_id'] ?? 0 );
			$section  = (string) ( $input['section'] ?? 'settings' );

			if ( ! in_array( $action, array( 'get', 'set' ), true ) ) {
				return BuddyBoss_Guard::failure(
					__( 'action must be get or set.', 'devxpert-pro' ),
					'devxpert_invalid_action'
				);
			}

			if ( $group_id <= 0 ) {
				return BuddyBoss_Guard::failure(
					__( 'group_id is required.', 'devxpert-pro' ),
					'devxpert_missing_group_id'
				);
			}

			if ( 'get' === $action ) {
				$envelope = BuddyBoss_Guard::to_envelope(
					BuddyBoss_Guard::dispatch(
						'GET',
						'groups/' . $group_id . '/settings',
						array( 'nav' => $section )
					)
				);

				if ( empty( $envelope['success'] ) ) {
					return $this->explain_bad_section( $envelope, $section );
				}

				return BuddyBoss_Guard::success(
					array(
						'action'   => 'get',
						'group_id' => $group_id,
						'section'  => $section,
						'fields'   => $this->flatten( $envelope['data'] ),
						'note'     => __( 'These field names are what action=set accepts. They vary by site — do not carry them between installations.', 'devxpert-pro' ),
					)
				);
			}

			$fields = (array) ( $input['fields'] ?? array() );

			if ( empty( $fields ) ) {
				return BuddyBoss_Guard::failure(
					__( 'set needs a fields object. Call action=get first to see which names this group accepts.', 'devxpert-pro' ),
					'devxpert_missing_fields'
				);
			}

			$fields = $this->preserve_privacy( $group_id, $section, $fields );

			// `fields` is ONE parameter carrying the whole map — not the field
			// names spread as top-level params, which the route ignores and then
			// rejects as a missing `fields`.
			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch(
					'PUT',
					'groups/' . $group_id . '/settings',
					array(
						'nav'    => $section,
						'fields' => $fields,
					)
				)
			);

			if ( empty( $envelope['success'] ) ) {
				return $this->explain_bad_section( $envelope, $section );
			}

			return BuddyBoss_Guard::success(
				array(
					'action'    => 'set',
					'group_id'  => $group_id,
					'section'   => $section,
					'submitted' => array_keys( $fields ),
					// The state as it now is, not the state as requested.
					// Unrecognised names are dropped without complaint by the
					// route, so only reading back distinguishes a typo from a
					// change that took effect.
					'fields'    => $this->flatten( $envelope['data'] ),
					'note'      => __( 'Compare `fields` against what you submitted: names BuddyBoss does not recognise are ignored without error.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}

	/**
	 * Stop a partial write from silently making a private group public.
	 *
	 * `update_settings_fields()` resolves each submitted setting against the
	 * group's CURRENT value when the caller omits it — `bp_group_get_invite_status()`,
	 * `bp_group_get_media_status()` and the rest. `group-status` is the one
	 * exception: omit it and it falls back to `bp_get_new_group_status()` or
	 * plain `'public'`, never to what the group is now.
	 *
	 * So changing who may post in a hidden group, without mentioning privacy,
	 * publishes it — along with its whole activity stream, to everyone. Nothing
	 * in the request or the response would say so.
	 *
	 * The current status is therefore read and re-submitted whenever the caller
	 * did not name one. Passing `group-status` explicitly still works and still
	 * changes privacy; this only fills the gap.
	 *
	 * @param int                  $group_id Group being written.
	 * @param string               $section  Settings section.
	 * @param array<string, mixed> $fields   Fields the caller supplied.
	 * @return array<string, mixed>
	 */
	private function preserve_privacy( int $group_id, string $section, array $fields ): array {
		if ( 'group-settings' !== $section || array_key_exists( 'group-status', $fields ) ) {
			return $fields;
		}

		if ( ! function_exists( 'groups_get_group' ) ) {
			return $fields;
		}

		$group = \groups_get_group( $group_id );

		if ( empty( $group->status ) ) {
			return $fields;
		}

		$fields['group-status'] = $group->status;

		return $fields;
	}

	/**
	 * Turn "Invalid parameter(s): nav" into the list of sections that exist.
	 *
	 * The nav slugs are decided at runtime — `forum` appears only when group
	 * forums are active, and `bb_integration_rest_group_settings_nav_items`
	 * lets add-ons register their own — so no schema enum can be right on every
	 * site. When the route rejects one, say what this site actually accepts
	 * rather than leaving the caller to guess a second time.
	 *
	 * @param array<string, mixed> $envelope Failed dispatch envelope.
	 * @param string               $section  What was attempted.
	 * @return array<string, mixed>
	 */
	private function explain_bad_section( array $envelope, string $section ): array {
		if ( false === strpos( (string) ( $envelope['message'] ?? '' ), 'nav' ) ) {
			return $envelope;
		}

		$available = array( 'edit-details', 'group-settings' );

		if (
			BuddyBoss_Guard::component_active( 'forums' )
			&& function_exists( 'bbp_is_group_forums_active' )
			&& \bbp_is_group_forums_active()
		) {
			$available[] = 'forum';
		}

		/** This filter is BuddyBoss's own; applying it here reports add-on sections too. */
		$available = (array) apply_filters( 'bb_integration_rest_group_settings_nav_items', $available );

		$envelope['message'] = sprintf(
			/* translators: 1: the section that was rejected, 2: comma-separated valid slugs */
			__( '"%1$s" is not a settings section on this site. Available sections: %2$s.', 'devxpert-pro' ),
			$section,
			implode( ', ', array_map( 'strval', $available ) )
		);

		$envelope['error_code'] = 'devxpert_invalid_section';

		return $envelope;
	}

	/**
	 * Reduce BuddyBoss's settings payload to name => value.
	 *
	 * The route returns nested field descriptors carrying labels, markup and
	 * option lists. A caller setting a value needs the name, the current value
	 * and the permitted options; the rest is form-rendering detail that would
	 * dominate the response.
	 *
	 * @param mixed $data Raw settings payload.
	 * @return array<int, array<string, mixed>>
	 */
	private function flatten( $data ): array {
		$out = array();

		foreach ( (array) $data as $entry ) {
			$entry = (array) $entry;

			// The payload is a FLAT list of field objects, each carrying its own
			// name/type/value/options — not groups-with-fields, which is what an
			// earlier version looked for and why every section came back empty.
			// Both shapes are handled so an add-on section that does nest still
			// works.
			if ( isset( $entry['fields'] ) && is_array( $entry['fields'] ) ) {
				foreach ( $entry['fields'] as $nested ) {
					$out[] = $this->field( (array) $nested, $entry['label'] ?? null );
				}
				continue;
			}

			if ( isset( $entry['name'] ) ) {
				$out[] = $this->field( $entry, null );
			}
		}

		return $out;
	}

	/**
	 * Reduce one settings field to the part a caller acts on.
	 *
	 * Option descriptions are dropped: BuddyBoss ships them as HTML lists
	 * explaining each choice in prose, which is several times the size of the
	 * rest of the response and tells an agent nothing the value does not.
	 *
	 * @param array<string, mixed> $field   Raw field record.
	 * @param string|null          $section Owning section label, when nested.
	 * @return array<string, mixed>
	 */
	private function field( array $field, ?string $section ): array {
		$options = array();

		foreach ( (array) ( $field['options'] ?? array() ) as $option ) {
			$option = (array) $option;

			if ( ! isset( $option['value'] ) ) {
				continue;
			}

			$options[] = array(
				'value' => (string) $option['value'],
				'label' => isset( $option['label'] ) ? wp_strip_all_tags( (string) $option['label'] ) : null,
			);
		}

		return array(
			'name'    => $field['name'] ?? null,
			'label'   => isset( $field['label'] ) ? wp_strip_all_tags( (string) $field['label'] ) : null,
			'type'    => $field['type'] ?? null,
			'value'   => $field['value'] ?? null,
			'options' => $options,
			'section' => $section,
		);
	}
}
