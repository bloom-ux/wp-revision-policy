<?php
/**
 * Unit tests for Config class.
 *
 * @package Bloom_UX\Revision_Policy
 */

namespace Bloom_UX\Revision_Policy\Tests;

use Bloom_UX\Revision_Policy\Config;
use PHPUnit\Framework\TestCase;

/**
 * Config unit tests.
 */
class ConfigTest extends TestCase {

	/**
	 * Reset Config static properties after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Config::$keep_recent     = 99;
		Config::$keep_monthly    = true;
		Config::$monthly_months  = 12;
		Config::$post_types      = null;
		parent::tearDown();
	}

	/**
	 * Test default values when no constants are defined.
	 *
	 * @return void
	 */
	public function test_default_values(): void {
		Config::load();

		$this->assertSame( 99, Config::$keep_recent );
		$this->assertTrue( Config::$keep_monthly );
		$this->assertSame( 12, Config::$monthly_months );
		$this->assertNull( Config::$post_types );
	}

	/**
	 * Test that constants override defaults.
	 *
	 * @return void
	 */
	public function test_constant_overrides(): void {
		if ( ! defined( 'BLOOM_UX_REVISION_KEEP_RECENT' ) ) {
			define( 'BLOOM_UX_REVISION_KEEP_RECENT', 50 );
		}
		if ( ! defined( 'BLOOM_UX_REVISION_KEEP_MONTHLY' ) ) {
			define( 'BLOOM_UX_REVISION_KEEP_MONTHLY', false );
		}
		if ( ! defined( 'BLOOM_UX_REVISION_MONTHLY_MONTHS' ) ) {
			define( 'BLOOM_UX_REVISION_MONTHLY_MONTHS', 6 );
		}

		Config::load();

		$this->assertSame( 50, Config::$keep_recent );
		$this->assertFalse( Config::$keep_monthly );
		$this->assertSame( 6, Config::$monthly_months );
	}

	/**
	 * Test parsing of comma-separated post types string.
	 *
	 * @return void
	 */
	public function test_post_types_string_parsing(): void {
		if ( ! defined( 'BLOOM_UX_REVISION_POST_TYPES' ) ) {
			define( 'BLOOM_UX_REVISION_POST_TYPES', 'post,page' );
		}

		Config::load();

		$this->assertSame( array( 'post', 'page' ), Config::$post_types );
	}

	/**
	 * Test that null post_types resolves to revision-supporting types.
	 *
	 * @return void
	 */
	public function test_post_types_null_means_all_revisions(): void {
		Config::$post_types = null;
		$types = Config::get_post_types();

		$this->assertContains( 'post', $types );
		$this->assertContains( 'page', $types );
	}
}
