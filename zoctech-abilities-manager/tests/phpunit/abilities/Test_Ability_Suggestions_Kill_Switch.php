<?php
/**
 * Feature 095 — behavioural coverage for the ability-suggestions kill switch.
 *
 * Exercises Zoctech_Ability_Library_Registry::apply_suggested_abilities_decoration()
 * against seeded rows to prove:
 *
 *   1. When option `zoctech_disable_ability_suggestions` is unset or `0`,
 *      the decoration preserves `args.meta.zoctech.suggested_abilities` on
 *      every row.
 *   2. When option is `1`, the decoration strips `suggested_abilities` on
 *      every row.
 *   3. Only `suggested_abilities` is stripped — every sibling
 *      `meta.zoctech.*` key (including Feature 088's `suggested_plugins`)
 *      survives. Regression guard against over-stripping.
 *
 * @package Zoctech_Abilities_Manager
 * @since   0.0.34
 */

namespace Zoctech_Abilities_Manager\Tests\PHPUnit\Abilities;

use Zoctech_Abilities_Manager\Includes\Modules\Library\Zoctech_Ability_Library_Registry;
use WP_UnitTestCase;

/**
 * Class Test_Ability_Suggestions_Kill_Switch.
 */
class Test_Ability_Suggestions_Kill_Switch extends WP_UnitTestCase {

	/**
	 * Reset the shared option store before each test so kill-switch state
	 * from one test never leaks into the next.
	 */
	protected function setUp(): void {
		parent::setUp();
		global $__zoctech_test_options;
		$__zoctech_test_options = array();
	}

	/**
	 * Build a fixture row shape identical to what push_definition() emits —
	 * carrying every meta.zoctech.* key we need to guard against
	 * over-stripping.
	 *
	 * @param bool $with_suggestions Whether to include a suggested_abilities entry.
	 * @return array<string,mixed>
	 */
	private function fixture_row( bool $with_suggestions ): array {
		$zoctech = array(
			'sub_group'         => 'posts',
			'tab_group'         => 'core',
			'suggested_plugins' => array(
				array(
					'slug'   => 'better-search-replace',
					'name'   => 'Better Search Replace',
					'reason' => 'Sibling Feature 088 field — must survive Feature 095 strip.',
				),
			),
		);
		if ( $with_suggestions ) {
			$zoctech['suggested_abilities'] = array(
				array(
					'slug'   => 'blocks/outline-post-blocks',
					'reason' => 'Locate block cheaply before editing.',
					'saves'  => '~29K tokens',
				),
				array(
					'slug'   => 'blocks/update-post-block',
					'reason' => 'Surgical write.',
				),
			);
		}
		return array(
			'category'       => 'zoctech-content',
			'category_label' => 'Zoctech Abilities Manager Content',
			'slug'           => 'content/update-page',
			'slug_label'     => 'Update Page',
			'name'           => 'content/update-page',
			'args'           => array(
				'label'       => 'Update Page',
				'description' => 'Update a page.',
				'meta'        => array(
					'zoctech'    => $zoctech,
					'mcp'         => array( 'public' => false, 'type' => 'tool' ),
					'annotations' => array( 'readonly' => false ),
				),
			),
		);
	}

	// -----------------------------------------------------------------------
	// Option OFF (default) — field preserved verbatim.
	// -----------------------------------------------------------------------

	public function test_option_unset_preserves_suggested_abilities(): void {
		global $__zoctech_test_options;
		unset( $__zoctech_test_options['zoctech_disable_ability_suggestions'] );

		$rows       = array( $this->fixture_row( true ) );
		$decorated  = Zoctech_Ability_Library_Registry::apply_suggested_abilities_decoration( $rows );

		$this->assertArrayHasKey(
			'suggested_abilities',
			$decorated[0]['args']['meta']['zoctech'],
			'With option UNSET (default), suggested_abilities must be preserved'
		);
		$this->assertCount( 2, $decorated[0]['args']['meta']['zoctech']['suggested_abilities'] );
	}

	public function test_option_zero_preserves_suggested_abilities(): void {
		global $__zoctech_test_options;
		$__zoctech_test_options['zoctech_disable_ability_suggestions'] = 0;

		$rows      = array( $this->fixture_row( true ) );
		$decorated = Zoctech_Ability_Library_Registry::apply_suggested_abilities_decoration( $rows );

		$this->assertArrayHasKey(
			'suggested_abilities',
			$decorated[0]['args']['meta']['zoctech'],
			'With option = 0, suggested_abilities must be preserved'
		);
	}

	// -----------------------------------------------------------------------
	// Option ON — field stripped from every row.
	// -----------------------------------------------------------------------

	public function test_option_one_strips_suggested_abilities(): void {
		global $__zoctech_test_options;
		$__zoctech_test_options['zoctech_disable_ability_suggestions'] = 1;

		$rows      = array( $this->fixture_row( true ), $this->fixture_row( true ) );
		$decorated = Zoctech_Ability_Library_Registry::apply_suggested_abilities_decoration( $rows );

		foreach ( $decorated as $index => $row ) {
			$this->assertArrayNotHasKey(
				'suggested_abilities',
				$row['args']['meta']['zoctech'],
				"Row {$index}: with option = 1, suggested_abilities MUST be stripped"
			);
		}
	}

	public function test_option_truthy_string_strips(): void {
		global $__zoctech_test_options;
		$__zoctech_test_options['zoctech_disable_ability_suggestions'] = '1';

		$rows      = array( $this->fixture_row( true ) );
		$decorated = Zoctech_Ability_Library_Registry::apply_suggested_abilities_decoration( $rows );

		$this->assertArrayNotHasKey(
			'suggested_abilities',
			$decorated[0]['args']['meta']['zoctech'],
			'Truthy string "1" must be treated identically to int 1'
		);
	}

	// -----------------------------------------------------------------------
	// Regression guards — the strip touches ONLY suggested_abilities.
	// -----------------------------------------------------------------------

	public function test_strip_preserves_sibling_meta_zoctech_keys(): void {
		global $__zoctech_test_options;
		$__zoctech_test_options['zoctech_disable_ability_suggestions'] = 1;

		$rows      = array( $this->fixture_row( true ) );
		$decorated = Zoctech_Ability_Library_Registry::apply_suggested_abilities_decoration( $rows );

		$zoctech = $decorated[0]['args']['meta']['zoctech'];

		$this->assertArrayHasKey( 'sub_group', $zoctech, 'sub_group must survive the strip' );
		$this->assertArrayHasKey( 'tab_group', $zoctech, 'tab_group must survive the strip' );
		$this->assertArrayHasKey(
			'suggested_plugins',
			$zoctech,
			'Feature 088 suggested_plugins must survive Feature 095 strip'
		);
		$this->assertCount( 1, $zoctech['suggested_plugins'], 'suggested_plugins value must be preserved verbatim' );
	}

	public function test_strip_preserves_top_level_meta_keys(): void {
		global $__zoctech_test_options;
		$__zoctech_test_options['zoctech_disable_ability_suggestions'] = 1;

		$rows      = array( $this->fixture_row( true ) );
		$decorated = Zoctech_Ability_Library_Registry::apply_suggested_abilities_decoration( $rows );

		$meta = $decorated[0]['args']['meta'];

		$this->assertArrayHasKey( 'mcp', $meta );
		$this->assertArrayHasKey( 'annotations', $meta );
	}

	public function test_row_without_suggestions_is_untouched_when_option_on(): void {
		global $__zoctech_test_options;
		$__zoctech_test_options['zoctech_disable_ability_suggestions'] = 1;

		$rows      = array( $this->fixture_row( false ) );
		$decorated = Zoctech_Ability_Library_Registry::apply_suggested_abilities_decoration( $rows );

		$this->assertArrayNotHasKey(
			'suggested_abilities',
			$decorated[0]['args']['meta']['zoctech']
		);
		// Sanity — the row is otherwise byte-identical to the fixture (SC-005).
		$this->assertSame( $rows[0], $decorated[0], 'Row with no suggested_abilities is untouched when option ON — SC-005 guarantee' );
	}
}
