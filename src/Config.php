<?php
/**
 * Configuration class for Bloom UX Revision Policy.
 *
 * Reads settings from PHP constants (defined in the environment or wp-config)
 * and falls back to sensible hardcoded defaults.
 *
 * @package Bloom_UX\Revision_Policy
 */

namespace Bloom_UX\Revision_Policy;

/**
 * Holds plugin configuration.
 */
class Config {

	/**
	 * Number of recent revisions to keep.
	 *
	 * @var int
	 */
	public static int $keep_recent = 99;

	/**
	 * Whether to enable monthly retention.
	 *
	 * @var bool
	 */
	public static bool $keep_monthly = true;

	/**
	 * Number of months back for which one monthly revision is kept.
	 *
	 * @var int
	 */
	public static int $monthly_months = 12;

	/**
	 * Post types to target. Null means all post types supporting revisions.
	 *
	 * @var array|null
	 */
	public static ?array $post_types = null;

	/**
	 * Load configuration from constants if they are defined.
	 *
	 * @return void
	 */
	public static function load(): void {
		if ( defined( 'BLOOM_UX_REVISION_KEEP_RECENT' ) ) {
			self::$keep_recent = (int) BLOOM_UX_REVISION_KEEP_RECENT;
		}

		if ( defined( 'BLOOM_UX_REVISION_KEEP_MONTHLY' ) ) {
			self::$keep_monthly = (bool) BLOOM_UX_REVISION_KEEP_MONTHLY;
		}

		if ( defined( 'BLOOM_UX_REVISION_MONTHLY_MONTHS' ) ) {
			self::$monthly_months = (int) BLOOM_UX_REVISION_MONTHLY_MONTHS;
		}

		if ( defined( 'BLOOM_UX_REVISION_POST_TYPES' ) ) {
			$value = BLOOM_UX_REVISION_POST_TYPES;
			if ( is_string( $value ) ) {
				$value = array_filter( array_map( 'trim', explode( ',', $value ) ) );
			}
			self::$post_types = is_array( $value ) && ! empty( $value ) ? $value : null;
		}
	}

	/**
	 * Get the list of post types that should be processed.
	 *
	 * @return array
	 */
	public static function get_post_types(): array {
		if ( null !== self::$post_types ) {
			return self::$post_types;
		}

		$types = get_post_types( array( 'public' => true ), 'names' );
		$out   = array();
		foreach ( $types as $type ) {
			if ( post_type_supports( $type, 'revisions' ) ) {
				$out[] = $type;
			}
		}
		return $out;
	}
}

// Load configuration on class inclusion.
Config::load();
