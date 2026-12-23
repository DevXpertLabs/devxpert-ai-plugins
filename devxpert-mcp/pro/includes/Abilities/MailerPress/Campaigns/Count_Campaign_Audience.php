<?php
/**
 * Ability: mailerpress/count-campaign-audience
 *
 * Dispatches to `POST /wp-json/mailerpress/v1/campaign/count-audience`.
 *
 * Pre-send validation. Given a targeting spec (classic lists/tags OR a segment), return the count of matching contacts without actually creating a send batch.
 *
 * @package    Devxpert_Pro
 * @subpackage Includes/Abilities/MailerPress/Campaigns
 * @since      0.9.6
 */

declare( strict_types=1 );

namespace Devxpert_Pro\Includes\Abilities\MailerPress\Campaigns;

use Devxpert_Abilities_Manager\Includes\Modules\Library\Ability_Definition;
use Devxpert_Pro\Includes\Abilities\MailerPress\MailerPress_Guard;

defined( 'ABSPATH' ) || exit;

final class Count_Campaign_Audience extends Ability_Definition {

	protected function ability(): array {
		return array(
			'category'       => MailerPress_Guard::CATEGORY,
			'category_label' => MailerPress_Guard::CATEGORY_LABEL,
			'slug'           => 'count-campaign-audience',
			'slug_label'     => __( 'Count the audience for a would-be MailerPress send', 'devxpert-mcp' ),
			'name'           => MailerPress_Guard::NAME_PREFIX . '/count-campaign-audience',
			'args'           => array(
				'label'               => __( 'Count the audience for a would-be MailerPress send', 'devxpert-mcp' ),
				'description'         => __( 'Pre-send validation. Given a targeting spec (classic lists/tags OR a segment), return the count of matching contacts without actually creating a send batch.', 'devxpert-mcp' ),
				'category'            => MailerPress_Guard::CATEGORY,
				'execute_callback'    => array( $this, 'execute' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array(  ),
					'properties' => array(
						'recipientTargeting' => array( 'type' => 'string', 'enum' => array( 'classic', 'segment' ), 'description' => 'Default classic.' ),
						'lists' => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'description' => 'List ids (classic targeting).' ),
						'tags' => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'description' => 'Tag ids (classic targeting).' ),
						'segment' => array( 'type' => 'object', 'description' => 'Segment config (segment targeting). Match shape from list-segment-condition-metadata.' ),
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
						'sub_group' => 'campaigns',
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
			$params = array();
			if ( isset( $input['recipientTargeting'] ) ) { $params['recipientTargeting'] = (string) $input['recipientTargeting']; }
			foreach ( array( 'lists', 'tags', 'segment' ) as $key ) {
				if ( isset( $input[ $key ] ) && ( is_array( $input[ $key ] ) || is_object( $input[ $key ] ) ) ) { $params[ $key ] = (array) $input[ $key ]; }
			}
			return MailerPress_Guard::to_envelope( MailerPress_Guard::dispatch_rest( 'POST', 'campaign/count-audience', $params ) );
		} catch ( \Throwable $e ) {
			return MailerPress_Guard::exception_envelope( $e );
		}
	}
}
