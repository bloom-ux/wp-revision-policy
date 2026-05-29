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
		\WP_CLI::add_command( 'bloom-ux revision-policy', __CLASS__ );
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
	 * ## EXAMPLES
	 *
	 *     wp bloom-ux revision-policy clean
	 *     wp bloom-ux revision-policy clean --dry-run
	 *     wp bloom-ux revision-policy clean --post-type=page
	 *     wp bloom-ux revision-policy clean --blog-id=5
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function clean( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$dry_run   = isset( $assoc_args['dry-run'] );
		$post_type = $assoc_args['post-type'] ?? null;
		$blog_id   = isset( $assoc_args['blog-id'] ) ? (int) $assoc_args['blog-id'] : null;

		if ( null !== $blog_id && is_multisite() ) {
			switch_to_blog( $blog_id );
		}

		$types = Config::get_post_types();
		if ( null !== $post_type && ! in_array( $post_type, $types, true ) ) {
			\WP_CLI::error( sprintf( 'Post type "%s" does not support revisions or is not configured.', $post_type ) );
			return;
		}

		\WP_CLI::log( sprintf( 'Retention policy: keep %d recent revisions.', Config::$keep_recent ) );
		if ( Config::$keep_monthly ) {
			\WP_CLI::log( sprintf( 'Monthly retention: keep 1 revision per month for the last %d months.', Config::$monthly_months ) );
		} else {
			\WP_CLI::log( 'Monthly retention: disabled.' );
		}

		if ( $dry_run ) {
			\WP_CLI::log( '--- DRY RUN MODE ---' );
		}

		$stats = Cleaner::enforce_policy_all( $post_type, $dry_run );

		if ( empty( $stats ) ) {
			\WP_CLI::success( 'No posts with revisions found.' );
			if ( null !== $blog_id && is_multisite() ) {
				restore_current_blog();
			}
			return;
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

		if ( $dry_run ) {
			\WP_CLI::success( sprintf( 'Dry run complete. Would delete %d revisions across %d posts.', $total_deleted, $total_posts ) );
		} else {
			\WP_CLI::success( sprintf( 'Cleanup complete. Deleted %d revisions across %d posts.', $total_deleted, $total_posts ) );
		}

		if ( null !== $blog_id && is_multisite() ) {
			restore_current_blog();
		}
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
	 * ## EXAMPLES
	 *
	 *     wp bloom-ux revision-policy stats
	 *     wp bloom-ux revision-policy stats --post-type=page
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function stats( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$post_type = $assoc_args['post-type'] ?? null;
		$blog_id   = isset( $assoc_args['blog-id'] ) ? (int) $assoc_args['blog-id'] : null;

		if ( null !== $blog_id && is_multisite() ) {
			switch_to_blog( $blog_id );
		}

		$stats = Cleaner::get_stats( $post_type );

		\WP_CLI::log( 'Revision Statistics' );
		\WP_CLI::log( '-------------------' );
		\WP_CLI::log( sprintf( 'Posts with revisions: %d', $stats['posts_with_revisions'] ) );
		\WP_CLI::log( sprintf( 'Total revisions:      %d', $stats['total_revisions'] ) );
		\WP_CLI::log( sprintf( 'Average per post:     %.2f', $stats['average_per_post'] ) );
		if ( $stats['posts_with_revisions'] > 0 ) {
			\WP_CLI::log( sprintf( 'Min / Q1 / Median / Q3 / Max: %d / %.1f / %.1f / %.1f / %d', $stats['min'], $stats['q1'], $stats['median'], $stats['q3'], $stats['max'] ) );
		}

		if ( null !== $blog_id && is_multisite() ) {
			restore_current_blog();
		}
	}
}
