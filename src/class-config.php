<?php
/**
 * Configuration class for Bloom UX Revision Policy.
 *
 * Reads settings from PHP constants (defined in the environment or wp-config)
 * and falls back to sensible hardcoded defaults.
 *
 * @package bloom-ux-revision-policy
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
	 * Load configuration from environment variables or constants.
	 *
	 * Environment variables take precedence over PHP constants.
	 *
	 * @return void
	 */
	public static function load(): void {
		$keep_recent = self::get_env_or_constant( 'BLOOM_UX_REVISION_KEEP_RECENT' );
		if ( null !== $keep_recent ) {
			self::$keep_recent = (int) $keep_recent;
		}

		$keep_monthly = self::get_env_or_constant( 'BLOOM_UX_REVISION_KEEP_MONTHLY' );
		if ( null !== $keep_monthly ) {
			self::$keep_monthly = self::parse_bool( $keep_monthly );
		}

		$monthly_months = self::get_env_or_constant( 'BLOOM_UX_REVISION_MONTHLY_MONTHS' );
		if ( null !== $monthly_months ) {
			self::$monthly_months = (int) $monthly_months;
		}

		$post_types = self::get_env_or_constant( 'BLOOM_UX_REVISION_POST_TYPES' );
		if ( null !== $post_types ) {
			if ( is_string( $post_types ) ) {
				$post_types = array_filter( array_map( 'trim', explode( ',', $post_types ) ) );
			}
			self::$post_types = is_array( $post_types ) && ! empty( $post_types ) ? $post_types : null;
		}
	}

	/**
	 * Retrieve a value from an environment variable or a PHP constant.
	 *
	 * @param string $name Name of the env var / constant.
	 * @return mixed|null The value, or null if neither is set.
	 */
	protected static function get_env_or_constant( string $name ): mixed {
		$value = getenv( $name );
		if ( false !== $value ) {
			return $value;
		}

		if ( isset( $_ENV[ $name ] ) ) {
			return $_ENV[ $name ];
		}

		if ( defined( $name ) ) {
			return constant( $name );
		}

		return null;
	}

	/**
	 * Parse a mixed value into a boolean.
	 *
	 * @param mixed $value Value to parse.
	 * @return bool
	 */
	protected static function parse_bool( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( strtolower( (string) $value ), array( 'true', '1', 'yes', 'on' ), true );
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
