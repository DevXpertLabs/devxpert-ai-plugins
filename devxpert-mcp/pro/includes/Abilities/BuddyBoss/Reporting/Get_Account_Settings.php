<?php
/**
 * Ability: buddyboss/get-account-settings
 *
 * One member's own account and notification preferences.
 *
 * Read-only, and that is a deliberate asymmetry with the rest of the suite.
 * These settings include how a member wants to be contacted and who may see
 * their profile — preferences they set for themselves. An administrator changing
 * them through an API would silently override somebody's stated choice about
 * their own privacy and email, which is a different class of act from
 * administering shared community objects. Reading them is useful for diagnosing
 * "why is this member not getting notifications"; writing them is left to the
 * member.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/BuddyBoss/Reporting
 * @since      0.9.14
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\BuddyBoss\Reporting;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\BuddyBoss\BuddyBoss_Guard;

defined( 'ABSPATH' ) || exit;

final class Get_Account_Settings extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => BuddyBoss_Guard::CATEGORY,
			'category_label' => BuddyBoss_Guard::CATEGORY_LABEL,
			'slug'           => 'get-account-settings',
			'slug_label'     => __( 'BuddyBoss Get Account Settings', 'devxpert-pro' ),
			'name'           => BuddyBoss_Guard::NAME_PREFIX . '/get-account-settings',
			'args'           => array(
				'label'               => __( 'Read a member\'s account and notification preferences', 'devxpert-pro' ),
				'description'         => __( 'Returns a member\'s own settings — notification preferences, profile visibility and messaging rules. Useful for answering "why is this person not receiving notifications" without guessing. Read-only on purpose: these are choices a member made about their own privacy and email, and changing them through an API would override a stated preference silently. If they need changing, the member should change them.', 'devxpert-pro' ),
				'category'            => BuddyBoss_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'user_id' => array(
							'type'        => 'integer',
							'description' => 'Whose settings to read. Defaults to the account running this.',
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
						'sub_group' => 'reporting',
						'tab_group' => BuddyBoss_Guard::TAB_GROUP,
					),
				),
			),
		);
	}

	public function execute( array $input = array() ): array {
		$preflight = BuddyBoss_Guard::preflight( 'settings' );
		if ( null !== $preflight ) {
			return $preflight;
		}

		try {
			$params = array();

			if ( ! empty( $input['user_id'] ) ) {
				$params['user_id'] = (int) $input['user_id'];
			}

			$envelope = BuddyBoss_Guard::to_envelope(
				BuddyBoss_Guard::dispatch( 'GET', 'account-settings', $params )
			);

			if ( empty( $envelope['success'] ) ) {
				return $envelope;
			}

			$sections = array();
			foreach ( (array) $envelope['data'] as $section ) {
				$section = (array) $section;

				$fields = array();
				foreach ( (array) ( $section['options'] ?? array() ) as $option ) {
					$option   = (array) $option;
					$fields[] = array(
						'name'  => $option['name'] ?? null,
						'label' => isset( $option['label'] ) ? wp_strip_all_tags( (string) $option['label'] ) : null,
						'value' => $option['value'] ?? null,
						'type'  => $option['type'] ?? null,
					);
				}

				$sections[] = array(
					'name'   => $section['name'] ?? null,
					'label'  => isset( $section['label'] ) ? wp_strip_all_tags( (string) $section['label'] ) : null,
					'fields' => $fields,
				);
			}

			return BuddyBoss_Guard::success(
				array(
					'user_id'  => $params['user_id'] ?? get_current_user_id(),
					'sections' => $sections,
					'note'     => __( 'Read-only. These are the member\'s own preferences and are not writable through this suite.', 'devxpert-pro' ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return BuddyBoss_Guard::exception_envelope();
		}
	}
}
