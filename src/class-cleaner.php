<?php
/**
 * Cleaner class that enforces the revision retention policy.
 *
 * @package bloom-ux-revision-policy
 */

namespace Bloom_UX\Revision_Policy;

/**
 * Handles revision filtering and deletion.
 */
class Cleaner {

	/**
	 * Clean up revisions for a single post after it has been saved.
	 *
	 * This is the lightweight deferred cleanup triggered by save_post.
	 *
	 * @param int $post_id The post ID.
	 * @return void
	 */
	public static function cleanup_post( int $post_id ): void {
		// Avoid running during autosave or revision saves.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		$types = Config::get_post_types();
		if ( ! in_array( $post->post_type, $types, true ) ) {
			return;
		}

		self::enforce_policy( array( $post_id ), false );
	}

	/**
	 * Enforce the retention policy on a set of post IDs.
	 *
	 * @param array $post_ids Array of post IDs.
	 * @param bool  $dry_run  If true, no deletions are performed.
	 * @return array Statistics keyed by post_id.
	 */
	public static function enforce_policy( array $post_ids, bool $dry_run = false ): array {
		global $wpdb;

		if ( empty( $post_ids ) ) {
			return array();
		}

		$stats = array();

		foreach ( $post_ids as $post_id ) {
			$revisions = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_date FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d ORDER BY post_date DESC",
					$post_id
				),
				ARRAY_A
			);

			if ( empty( $revisions ) ) {
				continue;
			}

			$total       = count( $revisions );
			$keep_ids    = self::select_revisions_to_keep( $revisions );
			$delete_ids  = array_diff( wp_list_pluck( $revisions, 'ID' ), $keep_ids );
			$deleted     = 0;

			if ( ! $dry_run && ! empty( $delete_ids ) ) {
				$deleted = self::delete_revisions( $delete_ids );
			} elseif ( $dry_run ) {
				$deleted = count( $delete_ids );
			}

			$stats[ $post_id ] = array(
				'total'     => $total,
				'kept'      => count( $keep_ids ),
				'deleted'   => $deleted,
				'dry_run'   => $dry_run,
			);
		}

		return $stats;
	}

	/**
	 * Enforce the policy across all eligible posts.
	 *
	 * @param string|null $post_type Optional post type filter.
	 * @param bool        $dry_run   If true, no deletions are performed.
	 * @return array Statistics.
	 */
	public static function enforce_policy_all( ?string $post_type = null, bool $dry_run = false ): array {
		global $wpdb;

		$types = Config::get_post_types();
		if ( null !== $post_type ) {
			if ( ! in_array( $post_type, $types, true ) ) {
				return array();
			}
			$types = array( $post_type );
		}

		if ( empty( $types ) ) {
			return array();
		}

		$in_clause = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$query     = "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent <> 0 AND post_parent IN (SELECT ID FROM {$wpdb->posts} WHERE post_type IN ({$in_clause}))";

		$post_ids = $wpdb->get_col( $wpdb->prepare( $query, ...$types ) );

		if ( empty( $post_ids ) ) {
			return array();
		}

		return self::enforce_policy( array_map( 'intval', $post_ids ), $dry_run );
	}

	/**
	 * Select revision IDs to keep based on the configured policy.
	 *
	 * @param array $revisions List of revisions with ID and post_date keys.
	 * @return array IDs to keep.
	 */
	protected static function select_revisions_to_keep( array $revisions ): array {
		$keep_recent = Config::$keep_recent;
		$keep_monthly = Config::$keep_monthly;
		$monthly_months = Config::$monthly_months;

		$keep_ids = array();

		// 1. Keep the N most recent revisions.
		$recent = array_slice( $revisions, 0, $keep_recent );
		foreach ( $recent as $rev ) {
			$keep_ids[] = (int) $rev['ID'];
		}

		// 2. If monthly retention is enabled, keep the last revision of each month.
		if ( $keep_monthly && $monthly_months > 0 ) {
			$remaining = array_slice( $revisions, $keep_recent );
			if ( ! empty( $remaining ) ) {
				$now       = new \DateTime( 'now', new \DateTimeZone( 'UTC' ) );
				$threshold = ( clone $now )->modify( "-{$monthly_months} months" )->setTime( 0, 0, 0 );

				$months = array();
				foreach ( $remaining as $rev ) {
					$date = new \DateTime( $rev['post_date'], new \DateTimeZone( 'UTC' ) );
					if ( $date < $threshold ) {
						continue;
					}

					$key = $date->format( 'Y-m' );
					// Keep the most recent revision for each month.
					if ( ! isset( $months[ $key ] ) ) {
						$months[ $key ] = (int) $rev['ID'];
					}
				}

				$keep_ids = array_merge( $keep_ids, array_values( $months ) );
			}
		}

		return array_unique( $keep_ids );
	}

	/**
	 * Delete a batch of revisions.
	 *
	 * @param array $ids Revision IDs to delete.
	 * @return int Number of deleted revisions.
	 */
	protected static function delete_revisions( array $ids ): int {
		global $wpdb;

		if ( empty( $ids ) ) {
			return 0;
		}

		$ids      = array_map( 'intval', $ids );
		$chunks   = array_chunk( $ids, 500 );
		$deleted  = 0;

		foreach ( $chunks as $chunk ) {
			$in_clause = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$count     = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->posts} WHERE ID IN ({$in_clause})",
					...$chunk
				)
			);
			if ( false !== $count ) {
				$deleted += (int) $count;
			}
		}

		return $deleted;
	}

	/**
	 * Get statistics about current revision counts.
	 *
	 * @param string|null $post_type Optional post type filter.
	 * @return array
	 */
	public static function get_stats( ?string $post_type = null ): array {
		global $wpdb;

		$types = Config::get_post_types();
		if ( null !== $post_type ) {
			if ( ! in_array( $post_type, $types, true ) ) {
				return array();
			}
			$types = array( $post_type );
		}

		if ( empty( $types ) ) {
			return array(
				'posts_with_revisions' => 0,
				'total_revisions'      => 0,
				'average_per_post'     => 0,
			);
		}

		$in_clause = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$results   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_parent, COUNT(*) as revision_count FROM {$wpdb->posts} p INNER JOIN {$wpdb->posts} parent ON p.post_parent = parent.ID AND parent.post_type IN ({$in_clause}) WHERE p.post_type = 'revision' AND p.post_parent <> 0 GROUP BY p.post_parent",
				...$types
			),
			ARRAY_A
		);

		$posts_with_revisions = count( $results );
		$total_revisions      = 0;
		$counts               = array();
		foreach ( $results as $row ) {
			$count            = (int) $row['revision_count'];
			$counts[]         = $count;
			$total_revisions += $count;
		}

		sort( $counts );
		$n = count( $counts );

		return array(
			'posts_with_revisions' => $posts_with_revisions,
			'total_revisions'      => $total_revisions,
			'average_per_post'     => $posts_with_revisions > 0 ? round( $total_revisions / $posts_with_revisions, 2 ) : 0.0,
			'min'                  => $counts[0] ?? 0,
			'q1'                   => self::percentile( $counts, 25 ),
			'median'               => self::percentile( $counts, 50 ),
			'q3'                   => self::percentile( $counts, 75 ),
			'max'                  => $counts[ $n - 1 ] ?? 0,
		);
	}

	/**
	 * Calculate a percentile for a sorted data set.
	 *
	 * Uses linear interpolation between closest ranks.
	 *
	 * @param array $sorted Sorted array of numeric values.
	 * @param float $p      Percentile to compute (0-100).
	 * @return float
	 */
	protected static function percentile( array $sorted, float $p ): float {
		$n = count( $sorted );
		if ( 0 === $n ) {
			return 0.0;
		}
		if ( 1 === $n ) {
			return (float) $sorted[0];
		}

		$index  = ( $p / 100 ) * ( $n - 1 );
		$lower  = (int) floor( $index );
		$upper  = (int) ceil( $index );
		$weight = $index - $lower;

		return $sorted[ $lower ] * ( 1 - $weight ) + $sorted[ $upper ] * $weight;
	}
}
