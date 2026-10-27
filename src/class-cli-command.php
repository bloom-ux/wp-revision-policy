<?php
/**
 * WP-CLI command for Bloom UX Revision Policy.
 *
 * @package bloom-ux-revision-policy
 */

namespace Bloom_UX\Revision_Policy;

/**
 * WP-CLI command class.
 */
class CLI_Command {

	/**
	 * Register the WP-CLI command.
	 *
	 * @return void
	 */
	public static function register(): void {
		\WP_CLI::add_command( 'revision-policy', __CLASS__ );
	}

	/**
	 * Clean up revisions according to the retention policy.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show what would be deleted without actually deleting.
	 *
	 * [--post-type=<type>]
	 * : Limit cleanup to a specific post type.
	 *
	 * [--blog-id=<id>]
	 * : In a multisite network, target a specific blog ID.
	 *
	 * [--network]
	 * : Run against all active sites in the network.
	 *
	 * ## EXAMPLES
	 *
	 *     wp revision-policy clean
	 *     wp revision-policy clean --dry-run
	 *     wp revision-policy clean --post-type=page
	 *     wp revision-policy clean --blog-id=5
	 *     wp revision-policy clean --network --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function clean( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$dry_run   = isset( $assoc_args['dry-run'] );
		$post_type = $assoc_args['post-type'] ?? null;
		$blog_id   = isset( $assoc_args['blog-id'] ) ? (int) $assoc_args['blog-id'] : null;
		$network   = isset( $assoc_args['network'] );

		$this->validate_network_args( $network, $blog_id );

		$this->log_policy();
		if ( $dry_run ) {
			\WP_CLI::log( '--- DRY RUN MODE ---' );
		}

		if ( $network ) {
			$this->clean_network( $post_type, $dry_run );
			return;
		}

		if ( null !== $blog_id && is_multisite() ) {
			switch_to_blog( $blog_id );
		}

		$totals = $this->clean_current_site( $post_type, $dry_run );

		if ( null !== $blog_id && is_multisite() ) {
			restore_current_blog();
		}

		$this->report_clean_result( $totals, $dry_run, 1 );
	}

	/**
	 * Display revision statistics.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<type>]
	 * : Limit statistics to a specific post type.
	 *
	 * [--blog-id=<id>]
	 * : In a multisite network, target a specific blog ID.
	 *
	 * [--network]
	 * : Run against all active sites in the network.
	 *
	 * ## EXAMPLES
	 *
	 *     wp revision-policy stats
	 *     wp revision-policy stats --post-type=page
	 *     wp revision-policy stats --blog-id=5
	 *     wp revision-policy stats --network
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function stats( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$post_type = $assoc_args['post-type'] ?? null;
		$blog_id   = isset( $assoc_args['blog-id'] ) ? (int) $assoc_args['blog-id'] : null;
		$network   = isset( $assoc_args['network'] );

		$this->validate_network_args( $network, $blog_id );

		if ( $network ) {
			$this->stats_network( $post_type );
			return;
		}

		if ( null !== $blog_id && is_multisite() ) {
			switch_to_blog( $blog_id );
		}

		$this->stats_current_site( $post_type );

		if ( null !== $blog_id && is_multisite() ) {
			restore_current_blog();
		}
	}

	/**
	 * Validate the multisite-only arguments.
	 *
	 * @param bool     $network Whether --network was passed.
	 * @param int|null $blog_id Blog ID passed via --blog-id, if any.
	 * @return void
	 */
	private function validate_network_args( bool $network, ?int $blog_id ): void {
		if ( ! $network ) {
			return;
		}

		if ( ! is_multisite() ) {
			\WP_CLI::error( 'The --network flag requires a multisite installation.' );
		}

		if ( null !== $blog_id ) {
			\WP_CLI::error( 'The --network and --blog-id flags cannot be used together.' );
		}
	}

	/**
	 * Log the loaded retention policy.
	 *
	 * @return void
	 */
	private function log_policy(): void {
		\WP_CLI::log( sprintf( 'Retention policy: keep %d recent revisions.', Config::$keep_recent ) );
		if ( Config::$keep_monthly ) {
			\WP_CLI::log( sprintf( 'Monthly retention: keep 1 revision per month for the last %d months.', Config::$monthly_months ) );
		} else {
			\WP_CLI::log( 'Monthly retention: disabled.' );
		}
	}

	/**
	 * Return the IDs of every active site in the network.
	 *
	 * @return int[]
	 */
	private function get_active_site_ids(): array {
		$site_ids = get_sites(
			array(
				'archived' => 0,
				'deleted'  => 0,
				'spam'     => 0,
				'number'   => 0,
				'fields'   => 'ids',
			)
		);

		return array_map( 'intval', $site_ids );
	}

	/**
	 * Run the cleanup on every active site in the network.
	 *
	 * @param string|null $post_type Optional post type filter.
	 * @param bool        $dry_run   If true, no deletions are performed.
	 * @return void
	 */
	private function clean_network( ?string $post_type, bool $dry_run ): void {
		$site_ids = $this->get_active_site_ids();

		if ( empty( $site_ids ) ) {
			\WP_CLI::warning( 'No active sites found in the network.' );
			return;
		}

		$total_posts   = 0;
		$total_deleted = 0;

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );

			\WP_CLI::log( sprintf( '--- Site %d: %s ---', $site_id, get_option( 'home' ) ) );

			$totals = $this->clean_current_site( $post_type, $dry_run );

			$total_posts   += $totals['posts'];
			$total_deleted += $totals['deleted'];

			restore_current_blog();
		}

		$this->report_clean_result(
			array(
				'posts'   => $total_posts,
				'deleted' => $total_deleted,
			),
			$dry_run,
			count( $site_ids )
		);
	}

	/**
	 * Run the cleanup on the current site.
	 *
	 * @param string|null $post_type Optional post type filter.
	 * @param bool        $dry_run   If true, no deletions are performed.
	 * @return array{posts: int, deleted: int} Cleanup totals.
	 */
	private function clean_current_site( ?string $post_type, bool $dry_run ): array {
		$types = Config::get_post_types();
		if ( null !== $post_type && ! in_array( $post_type, $types, true ) ) {
			\WP_CLI::error( sprintf( 'Post type "%s" does not support revisions or is not configured.', $post_type ) );
		}

		$stats = Cleaner::enforce_policy_all( $post_type, $dry_run );

		if ( empty( $stats ) ) {
			\WP_CLI::log( 'No posts with revisions found.' );
			return array(
				'posts'   => 0,
				'deleted' => 0,
			);
		}

		$total_posts   = count( $stats );
		$total_deleted = 0;
		$current       = 0;

		foreach ( $stats as $post_id => $stat ) {
			++$current;
			$total_deleted += $stat['deleted'];

			$label = $dry_run ? 'Would delete' : 'Deleted';
			\WP_CLI::log(
				sprintf(
					'[%d/%d] Post ID %d: %d revisions → kept %d. %s: %d',
					$current,
					$total_posts,
					$post_id,
					$stat['total'],
					$stat['kept'],
					$label,
					$stat['deleted']
				)
			);
		}

		return array(
			'posts'   => $total_posts,
			'deleted' => $total_deleted,
		);
	}

	/**
	 * Print the final cleanup summary.
	 *
	 * @param array{posts: int, deleted: int} $totals     Aggregated cleanup totals.
	 * @param bool                            $dry_run    Whether this was a dry run.
	 * @param int                             $site_count Number of processed sites.
	 * @return void
	 */
	private function report_clean_result( array $totals, bool $dry_run, int $site_count ): void {
		if ( 0 === $totals['posts'] ) {
			\WP_CLI::success( 'No posts with revisions found.' );
			return;
		}

		$message = $dry_run
			? sprintf( 'Dry run complete. Would delete %d revisions across %d posts', $totals['deleted'], $totals['posts'] )
			: sprintf( 'Cleanup complete. Deleted %d revisions across %d posts', $totals['deleted'], $totals['posts'] );

		if ( $site_count > 1 ) {
			$message .= sprintf( ' in %d sites', $site_count );
		}

		\WP_CLI::success( $message . '.' );
	}

	/**
	 * Print revision statistics for every active site in the network.
	 *
	 * @param string|null $post_type Optional post type filter.
	 * @return void
	 */
	private function stats_network( ?string $post_type ): void {
		$site_ids = $this->get_active_site_ids();

		if ( empty( $site_ids ) ) {
			\WP_CLI::warning( 'No active sites found in the network.' );
			return;
		}

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );

			\WP_CLI::log( sprintf( '--- Site %d: %s ---', $site_id, get_option( 'home' ) ) );

			$this->stats_current_site( $post_type );

			restore_current_blog();
		}
	}

	/**
	 * Print revision statistics for the current site.
	 *
	 * @param string|null $post_type Optional post type filter.
	 * @return void
	 */
	private function stats_current_site( ?string $post_type ): void {
		$stats = Cleaner::get_stats( $post_type );

		\WP_CLI::log( 'Revision Statistics' );
		\WP_CLI::log( '-------------------' );
		\WP_CLI::log( sprintf( 'Posts with revisions: %d', $stats['posts_with_revisions'] ) );
		\WP_CLI::log( sprintf( 'Total revisions:      %d', $stats['total_revisions'] ) );
		\WP_CLI::log( sprintf( 'Average per post:     %.2f', $stats['average_per_post'] ) );
		if ( $stats['posts_with_revisions'] > 0 ) {
			\WP_CLI::log( sprintf( 'Min / Q1 / Median / Q3 / Max: %d / %.1f / %.1f / %.1f / %d', $stats['min'], $stats['q1'], $stats['median'], $stats['q3'], $stats['max'] ) );
		}
	}
}
