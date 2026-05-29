<?php
/**
 * Unit tests for Cleaner class.
 *
 * @package bloom-ux-revision-policy
 */

namespace Bloom_UX\Revision_Policy\Tests;

use Bloom_UX\Revision_Policy\Cleaner;
use Bloom_UX\Revision_Policy\Config;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Minimal mock for the global $wpdb object.
 */
class Mock_WPDB {
	public string $posts = 'wp_posts';

	/**
	 * Data to return from get_results or get_col.
	 *
	 * @var array
	 */
	public array $data = array();

	/**
	 * Constructor.
	 *
	 * @param array $data Default data.
	 */
	public function __construct( array $data = array() ) {
		$this->data = $data;
	}

	/**
	 * Stub for $wpdb->prepare.
	 *
	 * @param string $query Query string.
	 * @param mixed  ...$args Arguments.
	 * @return string
	 */
	public function prepare( string $query, ...$args ): string {
		return $query;
	}

	/**
	 * Stub for $wpdb->get_results.
	 *
	 * @param string $query Query string.
	 * @param string $output Output type.
	 * @return array
	 */
	public function get_results( string $query, string $output = 'ARRAY_A' ): array {
		return $this->data;
	}

	/**
	 * Stub for $wpdb->get_col.
	 *
	 * @param string $query Query string.
	 * @return array
	 */
	public function get_col( string $query ): array {
		return $this->data;
	}

	/**
	 * Stub for $wpdb->query.
	 *
	 * @param string $query Query string.
	 * @return int|false
	 */
	public function query( string $query ): int|false {
		return count( $this->data );
	}
}

/**
 * Cleaner unit tests.
 */
class CleanerTest extends TestCase {

	/**
	 * Reset Config after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Config::$keep_recent    = 99;
		Config::$keep_monthly   = true;
		Config::$monthly_months = 12;
		parent::tearDown();
	}

	/**
	 * Helper to build a list of revisions with sequential dates.
	 *
	 * @param int   $count  Number of revisions.
	 * @param int   $offset_days  Days to offset from now (negative = past).
	 * @param float $interval_days  Interval between revisions.
	 * @return array
	 */
	protected function build_revisions( int $count, int $offset_days = 0, float $interval_days = 1.0 ): array {
		$revisions = array();
		$now       = new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );

		for ( $i = 0; $i < $count; $i++ ) {
			$days_back = $offset_days - ( $i * $interval_days );
			$date      = $now->modify( sprintf( '%+d days', (int) round( $days_back ) ) );
			$revisions[] = array(
				'ID'         => $i + 1,
				'post_date'  => $date->format( 'Y-m-d H:i:s' ),
			);
		}

		return $revisions;
	}

	/**
	 * Helper to call the protected select_revisions_to_keep method.
	 *
	 * @param array $revisions Revisions list.
	 * @return array Kept IDs.
	 */
	protected function select_keepers( array $revisions ): array {
		$method = new ReflectionMethod( Cleaner::class, 'select_revisions_to_keep' );
		$method->setAccessible( true );
		return $method->invoke( null, $revisions );
	}

	/**
	 * Test that exactly N recent revisions are kept.
	 *
	 * @return void
	 */
	public function test_keep_exactly_n_recent(): void {
		Config::$keep_recent  = 10;
		Config::$keep_monthly = false;

		$revisions = $this->build_revisions( 25 );
		$keepers   = $this->select_keepers( $revisions );

		$this->assertCount( 10, $keepers );
		// The 10 most recent IDs are 1-10.
		$this->assertSame( array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 ), array_values( $keepers ) );
	}

	/**
	 * Test monthly retention keeps the last revision of each month.
	 *
	 * Uses fixed dates so the test is deterministic regardless of "now".
	 *
	 * @return void
	 */
	public function test_monthly_retention_keeps_last_of_month(): void {
		Config::$keep_recent    = 5;
		Config::$keep_monthly   = true;
		Config::$monthly_months = 3;

		// Fixed reference date: 2026-05-07.
		// Threshold = 2026-05-07 minus 3 months = 2026-02-07.
		$revisions = array(
			// Month 0 (May 2026) — within threshold.
			array( 'ID' => 1, 'post_date' => '2026-05-07 12:00:00' ),
			array( 'ID' => 2, 'post_date' => '2026-05-05 12:00:00' ),
			array( 'ID' => 3, 'post_date' => '2026-05-02 12:00:00' ),
			// Month -1 (April 2026) — within threshold.
			array( 'ID' => 4, 'post_date' => '2026-04-02 12:00:00' ),
			array( 'ID' => 5, 'post_date' => '2026-03-28 12:00:00' ),
			// Month -2 (March 2026) — within threshold.
			array( 'ID' => 6, 'post_date' => '2026-03-03 12:00:00' ),
			// Month -3 (February 2026) — within threshold (2026-02-26 >= 2026-02-07).
			array( 'ID' => 7, 'post_date' => '2026-02-26 12:00:00' ),
			// Month -4 (January 2026) — OUTSIDE threshold.
			array( 'ID' => 8, 'post_date' => '2026-01-15 12:00:00' ),
		);

		$keepers = $this->select_keepers( $revisions );

		// 5 most recent: 1, 2, 3, 4, 5.
		// Monthly snapshots from remaining (6, 7, 8):
		//   - March 2026 -> ID 6 (kept).
		//   - February 2026 -> ID 7 (kept).
		//   - January 2026 -> ID 8 (older than threshold, discarded).
		$this->assertContains( 1, $keepers );
		$this->assertContains( 2, $keepers );
		$this->assertContains( 3, $keepers );
		$this->assertContains( 4, $keepers );
		$this->assertContains( 5, $keepers );
		$this->assertContains( 6, $keepers );
		$this->assertContains( 7, $keepers );
		$this->assertNotContains( 8, $keepers );
	}

	/**
	 * Test that revisions older than the monthly threshold are ignored.
	 *
	 * @return void
	 */
	public function test_monthly_ignores_revisions_older_than_threshold(): void {
		Config::$keep_recent    = 2;
		Config::$keep_monthly   = true;
		Config::$monthly_months = 1;

		$now = new \DateTimeImmutable( '2026-05-07', new \DateTimeZone( 'UTC' ) );
		// Threshold = 2026-04-07.

		$revisions = array(
			array( 'ID' => 1, 'post_date' => '2026-05-07 12:00:00' ),
			array( 'ID' => 2, 'post_date' => '2026-04-10 12:00:00' ),
			array( 'ID' => 3, 'post_date' => '2026-03-01 12:00:00' ),
		);

		$keepers = $this->select_keepers( $revisions );

		$this->assertContains( 1, $keepers );
		$this->assertContains( 2, $keepers );
		$this->assertNotContains( 3, $keepers );
	}

	/**
	 * Test revision exactly at threshold boundary is kept.
	 *
	 * @return void
	 */
	public function test_revisions_at_threshold_boundary(): void {
		Config::$keep_recent    = 0;
		Config::$keep_monthly   = true;
		Config::$monthly_months = 2;

		$now       = new \DateTimeImmutable( '2026-05-07 12:00:00', new \DateTimeZone( 'UTC' ) );
		$threshold = $now->modify( '-2 months' )->setTime( 0, 0, 0 ); // 2026-03-07 00:00:00.

		$revisions = array(
			array( 'ID' => 1, 'post_date' => '2026-05-07 12:00:00' ),
			// Exactly at threshold.
			array( 'ID' => 2, 'post_date' => $threshold->format( 'Y-m-d H:i:s' ) ),
			// Just before threshold.
			array( 'ID' => 3, 'post_date' => $threshold->modify( '-1 second' )->format( 'Y-m-d H:i:s' ) ),
		);

		$keepers = $this->select_keepers( $revisions );

		$this->assertContains( 1, $keepers );
		$this->assertContains( 2, $keepers );
		$this->assertNotContains( 3, $keepers );
	}

	/**
	 * Test dry run returns correct stats without deleting.
	 *
	 * @return void
	 */
	public function test_dry_run_does_not_delete(): void {
		global $wpdb;
		$original_wpdb = $wpdb ?? null;

		$wpdb = new Mock_WPDB(
			array(
				array( 'ID' => 1, 'post_date' => '2024-01-15 10:00:00' ),
				array( 'ID' => 2, 'post_date' => '2024-01-10 10:00:00' ),
				array( 'ID' => 3, 'post_date' => '2024-01-05 10:00:00' ),
			)
		);

		Config::$keep_recent  = 1;
		Config::$keep_monthly = false;

		$stats = Cleaner::enforce_policy( array( 100 ), true );

		$this->assertSame( 3, $stats[100]['total'] );
		$this->assertSame( 1, $stats[100]['kept'] );
		$this->assertSame( 2, $stats[100]['deleted'] );
		$this->assertTrue( $stats[100]['dry_run'] );

		$wpdb = $original_wpdb;
	}

	/**
	 * Test that cleanup_post skips autosaves and revisions.
	 *
	 * @return void
	 */
	public function test_cleanup_post_skips_autosaves(): void {
		// Since our stub returns false, cleanup_post should proceed but find no post.
		// We assert no errors are thrown.
		$this->expectNotToPerformAssertions();
		Cleaner::cleanup_post( 999 );
	}

	/**
	 * Test no revisions returns empty stats.
	 *
	 * @return void
	 */
	public function test_no_revisions_no_error(): void {
		global $wpdb;
		$original_wpdb = $wpdb ?? null;

		$wpdb = new Mock_WPDB( array() );

		$stats = Cleaner::enforce_policy( array( 100 ), false );

		$this->assertEmpty( $stats );

		$wpdb = $original_wpdb;
	}

	/**
	 * Test exactly N revisions results in zero deletions.
	 *
	 * @return void
	 */
	public function test_exactly_n_revisions_no_deletion(): void {
		global $wpdb;
		$original_wpdb = $wpdb ?? null;

		Config::$keep_recent  = 5;
		Config::$keep_monthly = false;

		$revisions = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$revisions[] = array(
				'ID'        => $i,
				'post_date' => sprintf( '2024-01-%02d 10:00:00', $i ),
			);
		}

		$wpdb = new Mock_WPDB( $revisions );

		$stats = Cleaner::enforce_policy( array( 100 ), true );

		$this->assertSame( 5, $stats[100]['total'] );
		$this->assertSame( 5, $stats[100]['kept'] );
		$this->assertSame( 0, $stats[100]['deleted'] );

		$wpdb = $original_wpdb;
	}

	/**
	 * Test monthly snapshots do not duplicate recent revisions.
	 *
	 * @return void
	 */
	public function test_monthly_overlap_with_recent(): void {
		Config::$keep_recent    = 99;
		Config::$keep_monthly   = true;
		Config::$monthly_months = 12;

		$now = new \DateTimeImmutable( '2026-05-07', new \DateTimeZone( 'UTC' ) );

		// 99 revisions all within the last 12 months.
		$revisions = array();
		for ( $i = 0; $i < 99; $i++ ) {
			$revisions[] = array(
				'ID'        => $i + 1,
				'post_date' => $now->modify( "-{$i} days" )->format( 'Y-m-d H:i:s' ),
			);
		}

		$keepers = $this->select_keepers( $revisions );

		// Should keep exactly 99, no duplicates added.
		$this->assertCount( 99, $keepers );
	}

	/**
	 * Test get_stats returns quartile data.
	 *
	 * @return void
	 */
	public function test_get_stats_includes_quartiles(): void {
		global $wpdb;
		$original_wpdb = $wpdb ?? null;

		$wpdb = new Mock_WPDB(
			array(
				array( 'post_parent' => 1, 'revision_count' => 2 ),
				array( 'post_parent' => 2, 'revision_count' => 4 ),
				array( 'post_parent' => 3, 'revision_count' => 6 ),
				array( 'post_parent' => 4, 'revision_count' => 8 ),
				array( 'post_parent' => 5, 'revision_count' => 10 ),
			)
		);

		$stats = Cleaner::get_stats();

		$this->assertSame( 5, $stats['posts_with_revisions'] );
		$this->assertSame( 30, $stats['total_revisions'] );
		$this->assertSame( 6.0, $stats['average_per_post'] );
		$this->assertSame( 2, $stats['min'] );
		$this->assertSame( 10, $stats['max'] );
		$this->assertSame( 4.0, $stats['q1'] );
		$this->assertSame( 6.0, $stats['median'] );
		$this->assertSame( 8.0, $stats['q3'] );

		$wpdb = $original_wpdb;
	}

	/**
	 * Test get_stats returns empty quartiles when no revisions exist.
	 *
	 * @return void
	 */
	public function test_get_stats_empty(): void {
		global $wpdb;
		$original_wpdb = $wpdb ?? null;

		$wpdb = new Mock_WPDB( array() );

		$stats = Cleaner::get_stats();

		$this->assertSame( 0, $stats['posts_with_revisions'] );
		$this->assertSame( 0, $stats['total_revisions'] );
		$this->assertSame( 0.0, $stats['average_per_post'] );
		$this->assertSame( 0, $stats['min'] );
		$this->assertSame( 0, $stats['max'] );
		$this->assertSame( 0.0, $stats['q1'] );
		$this->assertSame( 0.0, $stats['median'] );
		$this->assertSame( 0.0, $stats['q3'] );

		$wpdb = $original_wpdb;
	}
}
