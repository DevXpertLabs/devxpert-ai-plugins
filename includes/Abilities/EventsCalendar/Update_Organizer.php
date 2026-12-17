<?php
/**
 * Feature 109 — Update Organizer.
 *
 * @license    GPL-2.0-or-later
 * @package    Devxpert_Abilities_Manager
 * @subpackage Includes\Abilities\EventsCalendar
 * @since      0.0.34
 */

namespace Devxpert_Abilities_Manager\Includes\Abilities\EventsCalendar;

use Devxpert_Abilities_Manager\Includes\Abilities\Utilities\EventsCalendar\Event_Repository;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * events/update-organizer — Update Organizer.
 */
final class Update_Organizer extends Base_Events_Calendar_Ability {

	protected function slug(): string {
		return 'events/update-organizer';
	}

	protected function ability_label(): string {
		return __( 'Update Organizer', 'devxpert-abilities-manager' );
	}

	protected function ability_description(): string {
		return __(
			'Change an existing organizer. Only the fields supplied are touched. Events already linked to it pick the change up automatically, since they store only its ID.',
			'devxpert-abilities-manager'
		);
	}

	protected function sub_group(): string {
		return 'organizers';
	}

	protected function input_properties(): array {
		return array(
			'id' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'The organizer ID.', 'devxpert-abilities-manager' ),
			),
			'title' => array(
				'type'        => 'string',
				'description' => __( 'The organizer name.', 'devxpert-abilities-manager' ),
			),
			'status' => array(
				'type'        => 'string',
				'enum'        => array( 'draft', 'pending', 'private', 'publish' ),
				'description' => __( 'Post status.', 'devxpert-abilities-manager' ),
			),
			'phone' => array(
				'type'        => 'string',
				'description' => __( 'Phone number.', 'devxpert-abilities-manager' ),
			),
			'email' => array(
				'type'        => 'string',
				'description' => __( 'Email address.', 'devxpert-abilities-manager' ),
			),
			'website' => array(
				'type'        => 'string',
				'description' => __( 'Website URL.', 'devxpert-abilities-manager' ),
			),
		);
	}

	protected function required_input(): array {
		return array( 'id' );
	}

	protected function output_properties(): array {
		return array(
			'organizer' => array( 'type' => 'object' ),
		);
	}

	protected function annotations(): array {
		return array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	protected function run( array $input ) {
		$id   = (int) $input['id'];
		$post = Event_Repository::require_post( $id, 'organizer' );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$args = array();

		foreach ( array( 'title' => 'organizer', 'status' => 'status', 'phone' => 'phone', 'email' => 'email', 'website' => 'website' ) as $in => $alias ) {
			if ( array_key_exists( $in, $input ) ) {
				$args[ $alias ] = $input[ $in ];
			}
		}

		if ( array() === $args ) {
			return new WP_Error( 'invalid_input', __( 'Supply at least one field to change.', 'devxpert-abilities-manager' ) );
		}

		$saved = Event_Repository::update( 'organizer', $id, $args );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'organizer'   => Event_Repository::describe_linked( $id, 'organizer' ),
			'message' => sprintf(
				/* translators: 1: comma-separated field names, 2: ID */
				__( 'Updated %1$s on organizer %2$d.', 'devxpert-abilities-manager' ),
				implode( ', ', array_keys( $args ) ),
				$id
			),
		);
	}
}
