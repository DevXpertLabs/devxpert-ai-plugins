<?php
/**
 * Tests for Devxpert_Abilities_Validator and Devxpert_Abilities_Sanitizer.
 *
 * Covers: slug validation, php_code blocked-function + T_EVAL scan, syntax
 * errors caught via ParseError, unknown-key rejection across all callback
 * modes, schema size/depth guards, fail-closed server filtering inputs,
 * immutable-field stripping for non-db rows, and sparse-update pass-through.
 *
 * @package Devxpert_Abilities_Manager
 * @since   0.1.0
 */

namespace Devxpert_Abilities_Manager\Tests\PHPUnit\Abilities;

use WP_UnitTestCase;
use Devxpert_Abilities_Manager\Includes\Utilities\Devxpert_Abilities_Validator;
use Devxpert_Abilities_Manager\Includes\Utilities\Devxpert_Abilities_Sanitizer;

/**
 * Class AbilitiesValidationTest
 *
 * @since 0.1.0
 */
class AbilitiesValidationTest extends WP_UnitTestCase {

	// =========================================================================
	// Slug validation
	// =========================================================================

	/**
	 * The validate_slug_suffix method passes for a valid alphanumeric-hyphen suffix.
	 *
	 * @return void
	 */
	public function test_validate_slug_suffix_passes_valid() {
		$result = Devxpert_Abilities_Validator::validate_slug_suffix( 'my-ability_01' );
		$this->assertTrue( $result );
	}

	/**
	 * The validate_slug_suffix method rejects empty string.
	 *
	 * @return void
	 */
	public function test_validate_slug_suffix_rejects_empty() {
		$result = Devxpert_Abilities_Validator::validate_slug_suffix( '' );
		$this->assertWPError( $result );
	}

	/**
	 * The validate_slug_suffix method rejects a forward-slash (namespace separator).
	 *
	 * @return void
	 */
	public function test_validate_slug_suffix_rejects_slash() {
		$result = Devxpert_Abilities_Validator::validate_slug_suffix( 'my/ability' );
		$this->assertWPError( $result );
	}

	/**
	 * The validate_slug_suffix method rejects invalid characters (e.g. spaces, dots).
	 *
	 * @return void
	 */
	public function test_validate_slug_suffix_rejects_invalid_chars() {
		$result = Devxpert_Abilities_Validator::validate_slug_suffix( 'my ability.test' );
		$this->assertWPError( $result );
	}

	/**
	 * The validate_slug_suffix method rejects a suffix that makes the full slug exceed 255 chars.
	 *
	 * @return void
	 */
	public function test_validate_slug_suffix_rejects_overlong() {
		// 247 chars of 'a' + 'devxpert/' (9) = 256 chars > SLUG_MAX_LENGTH (255).
		$result = Devxpert_Abilities_Validator::validate_slug_suffix( str_repeat( 'a', 247 ) );
		$this->assertWPError( $result );
	}

	// php_code callback type was removed in Feature 021 (registered_callback model replaced it).
	// validate_php_code() and sanitize_php_code() no longer exist; tests removed accordingly.

	// =========================================================================
	// callback_config: unknown-key rejection
	// =========================================================================

	/**
	 * The filter_hook config rejects unknown keys.
	 *
	 * @return void
	 */
	public function test_filter_hook_config_rejects_unknown_keys() {
		$result = Devxpert_Abilities_Validator::validate_callback_config(
			'filter_hook',
			array(
				'hook_name'   => 'my_hook',
				'extra_param' => 'bad',
			)
		);
		$this->assertWPError( $result );
	}

	/**
	 * The filter_hook config requires non-empty hook_name.
	 *
	 * @return void
	 */
	public function test_filter_hook_config_requires_hook_name() {
		$result = Devxpert_Abilities_Validator::validate_callback_config( 'filter_hook', array() );
		$this->assertWPError( $result );
	}

	/**
	 * The filter_hook config passes with valid hook_name.
	 *
	 * @return void
	 */
	public function test_filter_hook_config_passes_with_valid_hook_name() {
		$result = Devxpert_Abilities_Validator::validate_callback_config(
			'filter_hook',
			array(
				'hook_name' => 'my_hook',
			)
		);
		$this->assertTrue( $result );
	}

	/**
	 * The wp_remote_post config rejects headers key (PD-002: no caller header propagation).
	 *
	 * @return void
	 */
	public function test_wp_remote_post_config_rejects_headers_key() {
		$result = Devxpert_Abilities_Validator::validate_callback_config(
			'wp_remote_post',
			array(
				'url'     => 'https://example.com/api',
				'headers' => array( 'Authorization' => 'Bearer token' ),
			)
		);
		$this->assertWPError( $result );
	}

	/**
	 * The wp_remote_post config rejects non-HTTPS URL.
	 *
	 * @return void
	 */
	public function test_wp_remote_post_config_rejects_non_https_url() {
		$result = Devxpert_Abilities_Validator::validate_callback_config(
			'wp_remote_post',
			array(
				'url' => 'http://example.com/api',
			)
		);
		$this->assertWPError( $result );
	}

	/**
	 * The wp_remote_post config rejects unknown keys.
	 *
	 * @return void
	 */
	public function test_wp_remote_post_config_rejects_unknown_keys() {
		$result = Devxpert_Abilities_Validator::validate_callback_config(
			'wp_remote_post',
			array(
				'url'    => 'https://example.com/api',
				'method' => 'POST',
			)
		);
		$this->assertWPError( $result );
	}

	/**
	 * The wp_remote_post config passes with valid url and optional timeout.
	 *
	 * @return void
	 */
	public function test_wp_remote_post_config_passes_valid() {
		$result = Devxpert_Abilities_Validator::validate_callback_config(
			'wp_remote_post',
			array(
				'url'     => 'https://example.com/api',
				'timeout' => 15,
			)
		);
		$this->assertTrue( $result );
	}

	/**
	 * The noop callback_config always passes regardless of config value.
	 *
	 * @return void
	 */
	public function test_noop_config_always_passes() {
		$this->assertTrue( Devxpert_Abilities_Validator::validate_callback_config( 'noop', null ) );
		$this->assertTrue( Devxpert_Abilities_Validator::validate_callback_config( 'noop', array() ) );
	}

	// =========================================================================
	// Schema size/depth guards
	// =========================================================================

	/**
	 * The validate_schema method rejects a payload exceeding 64 KB.
	 *
	 * @return void
	 */
	public function test_validate_schema_rejects_oversized_payload() {
		// Build a schema array whose JSON encoding exceeds 64 KB.
		$schema = array( 'properties' => array() );
		for ( $i = 0; $i < 3000; $i++ ) {
			$schema['properties'][ 'field_' . $i ] = array(
				'type'        => 'string',
				'description' => str_repeat( 'x', 10 ),
			);
		}
		$result = Devxpert_Abilities_Validator::validate_schema( $schema );
		$this->assertWPError( $result );
	}

	/**
	 * The validate_schema method rejects a schema nested deeper than JSON_MAX_DEPTH (10).
	 *
	 * @return void
	 */
	public function test_validate_schema_rejects_excess_depth() {
		$schema = array();
		$ref    = &$schema;
		for ( $i = 0; $i <= 11; $i++ ) {
			$ref['nested'] = array();
			$ref           = &$ref['nested'];
		}
		$result = Devxpert_Abilities_Validator::validate_schema( $schema );
		$this->assertWPError( $result );
	}

	/**
	 * The validate_schema method passes for null (optional field).
	 *
	 * @return void
	 */
	public function test_validate_schema_passes_null() {
		$this->assertTrue( Devxpert_Abilities_Validator::validate_schema( null ) );
	}

	/**
	 * The validate_schema method passes for a small valid schema.
	 *
	 * @return void
	 */
	public function test_validate_schema_passes_valid() {
		$result = Devxpert_Abilities_Validator::validate_schema(
			array(
				'type'       => 'object',
				'properties' => array( 'name' => array( 'type' => 'string' ) ),
			)
		);
		$this->assertTrue( $result );
	}

	// =========================================================================
	// Aggregate validator
	// =========================================================================

	/**
	 * The validate_ability method requires slug_suffix on create.
	 *
	 * @return void
	 */
	public function test_validate_ability_requires_slug_suffix_on_create() {
		$result = Devxpert_Abilities_Validator::validate_ability( array(), true );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_slug', $result->get_error_code() );
	}

	/**
	 * The validate_ability method passes minimal valid create payload.
	 *
	 * @return void
	 */
	public function test_validate_ability_passes_minimal_create() {
		$result = Devxpert_Abilities_Validator::validate_ability(
			array(
				'slug_suffix' => 'my-ability',
			),
			true
		);
		$this->assertTrue( $result );
	}

	/**
	 * The validate_ability method rejects invalid status.
	 *
	 * @return void
	 */
	public function test_validate_ability_rejects_invalid_status() {
		$result = Devxpert_Abilities_Validator::validate_ability(
			array(
				'slug_suffix' => 'valid',
				'status'      => 'archived',
			),
			true
		);
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_status', $result->get_error_code() );
	}

	/**
	 * The validate_ability method validates callback_config for the correct type.
	 *
	 * @return void
	 */
	public function test_validate_ability_validates_callback_config_for_type() {
		// php_code with a blocked function in config should fail.
		$result = Devxpert_Abilities_Validator::validate_ability(
			array(
				'slug_suffix'     => 'valid',
				'callback_type'   => 'php_code',
				'callback_config' => array( 'code' => 'exec("ls");' ),
			),
			true
		);
		$this->assertWPError( $result );
	}

	// =========================================================================
	// Sanitizer: strip_protected_fields_for_non_db (immutable-field enforcement)
	// =========================================================================

	/**
	 * The strip_protected_fields_for_non_db removes identity and execution fields.
	 *
	 * @return void
	 */
	public function test_strip_protected_fields_removes_identity_fields() {
		$fields = array(
			'label'           => 'Override Label',
			'description'     => 'Override Desc',
			'category'        => 'Override Cat',
			'callback_type'   => 'php_code',
			'callback_config' => array( 'code' => 'return 1;' ),
			'input_schema'    => array( 'type' => 'object' ),
			'output_schema'   => array( 'type' => 'object' ),
			'status'          => 'publish',
			'ability_slug'    => 'devxpert/override',
			'slug_suffix'     => 'override',
			'source'          => 'plugin',
			'show_in_mcp'     => true,   // editable — must survive.
			'readonly'        => false,  // editable — must survive.
			'mcp_type'        => 'tool', // editable — must survive.
		);

		$result = Devxpert_Abilities_Sanitizer::strip_protected_fields_for_non_db( $fields );

		// Protected fields must be gone.
		$this->assertArrayNotHasKey( 'input_schema', $result );
		$this->assertArrayNotHasKey( 'output_schema', $result );
		$this->assertArrayNotHasKey( 'status', $result );
		$this->assertArrayNotHasKey( 'ability_slug', $result );
		$this->assertArrayNotHasKey( 'slug_suffix', $result );
		$this->assertArrayNotHasKey( 'source', $result );

		// Editable override fields must survive.
		$this->assertArrayHasKey( 'label', $result );
		$this->assertArrayHasKey( 'description', $result );
		$this->assertArrayHasKey( 'category', $result );
		$this->assertArrayHasKey( 'callback_type', $result );
		$this->assertArrayHasKey( 'callback_config', $result );
		$this->assertArrayHasKey( 'show_in_mcp', $result );
		$this->assertArrayHasKey( 'readonly', $result );
		$this->assertArrayHasKey( 'mcp_type', $result );
	}

	/**
	 * The strip_protected_fields_for_non_db is a no-op for empty input.
	 *
	 * @return void
	 */
	public function test_strip_protected_fields_noop_for_empty() {
		$result = Devxpert_Abilities_Sanitizer::strip_protected_fields_for_non_db( array() );
		$this->assertSame( array(), $result );
	}

	// =========================================================================
	// Sanitizer: sanitize_callback_config clamps timeout and strips headers
	// =========================================================================

	/**
	 * The sanitize_callback_config method for wp_remote_post clamps timeout to 1–30.
	 *
	 * @return void
	 */
	public function test_sanitize_callback_config_clamps_timeout() {
		$result = Devxpert_Abilities_Sanitizer::sanitize_callback_config(
			'wp_remote_post',
			array(
				'url'     => 'https://example.com',
				'timeout' => 999,
			)
		);

		$this->assertNotNull( $result );
		$this->assertSame( 30, $result['timeout'] );
	}

	/**
	 * The sanitize_callback_config method for wp_remote_post strips unknown keys including headers.
	 *
	 * @return void
	 */
	public function test_sanitize_callback_config_strips_headers_key() {
		$result = Devxpert_Abilities_Sanitizer::sanitize_callback_config(
			'wp_remote_post',
			array(
				'url'     => 'https://example.com',
				'headers' => array( 'Authorization' => 'Bearer token' ),
			)
		);

		$this->assertNotNull( $result );
		$this->assertArrayNotHasKey( 'headers', $result );
	}

	// =========================================================================
	// validate_label — Feature 013: empty-string guard
	// =========================================================================

	/**
	 * The validate_label method passes for a valid non-empty label.
	 *
	 * @return void
	 */
	public function test_validate_label_passes_valid() {
		$result = Devxpert_Abilities_Validator::validate_label( 'My Ability Label' );
		$this->assertTrue( $result );
	}

	/**
	 * The validate_label method accepts null (nullable for update/override flows).
	 *
	 * @return void
	 */
	public function test_validate_label_accepts_null() {
		$result = Devxpert_Abilities_Validator::validate_label( null );
		$this->assertTrue( $result );
	}

	/**
	 * The validate_label method rejects empty string.
	 *
	 * @return void
	 */
	public function test_validate_label_rejects_empty_string() {
		$result = Devxpert_Abilities_Validator::validate_label( '' );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_label', $result->get_error_code() );
	}

	/**
	 * The validate_label method rejects whitespace-only string.
	 *
	 * @return void
	 */
	public function test_validate_label_rejects_whitespace_only() {
		$result = Devxpert_Abilities_Validator::validate_label( '   ' );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_label', $result->get_error_code() );
	}

	// =========================================================================
	// validate_category — Feature 013: empty-string guard
	// =========================================================================

	/**
	 * The validate_category method passes for a valid non-empty category.
	 *
	 * @return void
	 */
	public function test_validate_category_passes_valid() {
		$result = Devxpert_Abilities_Validator::validate_category( 'general' );
		$this->assertTrue( $result );
	}

	/**
	 * The validate_category method accepts null (nullable for update/override flows).
	 *
	 * @return void
	 */
	public function test_validate_category_accepts_null() {
		$result = Devxpert_Abilities_Validator::validate_category( null );
		$this->assertTrue( $result );
	}

	/**
	 * The validate_category method rejects empty string.
	 *
	 * @return void
	 */
	public function test_validate_category_rejects_empty_string() {
		$result = Devxpert_Abilities_Validator::validate_category( '' );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_category', $result->get_error_code() );
	}

	/**
	 * The validate_category method rejects whitespace-only string.
	 *
	 * @return void
	 */
	public function test_validate_category_rejects_whitespace_only() {
		$result = Devxpert_Abilities_Validator::validate_category( '	' );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_category', $result->get_error_code() );
	}

	// =========================================================================
	// validate_description — Feature 013: new static method
	// =========================================================================

	/**
	 * The validate_description method passes for a valid non-empty description.
	 *
	 * @return void
	 */
	public function test_validate_description_passes_valid() {
		$result = Devxpert_Abilities_Validator::validate_description( 'A clear description of the ability.' );
		$this->assertTrue( $result );
	}

	/**
	 * The validate_description method accepts null (nullable for partial-update flows).
	 *
	 * @return void
	 */
	public function test_validate_description_accepts_null() {
		$result = Devxpert_Abilities_Validator::validate_description( null );
		$this->assertTrue( $result );
	}

	/**
	 * The validate_description method rejects empty string.
	 *
	 * @return void
	 */
	public function test_validate_description_rejects_empty_string() {
		$result = Devxpert_Abilities_Validator::validate_description( '' );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_description', $result->get_error_code() );
	}

	/**
	 * The validate_description method rejects whitespace-only string.
	 *
	 * @return void
	 */
	public function test_validate_description_rejects_whitespace_only() {
		$result = Devxpert_Abilities_Validator::validate_description( '   ' );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_description', $result->get_error_code() );
	}

	/**
	 * The validate_description method rejects non-string value.
	 *
	 * @return void
	 */
	public function test_validate_description_rejects_non_string() {
		$result = Devxpert_Abilities_Validator::validate_description( 42 );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_description', $result->get_error_code() );
	}

	/**
	 * The validate_description method rejects description exceeding 1000 characters.
	 *
	 * @return void
	 */
	public function test_validate_description_rejects_over_max_length() {
		$result = Devxpert_Abilities_Validator::validate_description( str_repeat( 'a', 1001 ) );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_description', $result->get_error_code() );
	}

	/**
	 * The validate_description method passes for a description at exactly the maximum length.
	 *
	 * @return void
	 */
	public function test_validate_description_passes_at_max_length() {
		$result = Devxpert_Abilities_Validator::validate_description( str_repeat( 'a', 1000 ) );
		$this->assertTrue( $result );
	}

	/**
	 * The validate_description method error data carries HTTP status 400.
	 *
	 * @return void
	 */
	public function test_validate_description_error_carries_400_status() {
		$result = Devxpert_Abilities_Validator::validate_description( '' );
		$this->assertWPError( $result );
		$data = $result->get_error_data( 'invalid_description' );
		$this->assertArrayHasKey( 'status', $data );
		$this->assertSame( 400, $data['status'] );
	}

}
