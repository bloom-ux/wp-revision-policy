<?php
/**
 * Plugin Name: Bloom UX Revision Policy
 * Description: Must-use plugin to enforce a configurable revision retention policy for WordPress posts and pages.
 * Version: 1.0.0
 * Author: Bloom UX
 *
 * @package bloom-ux-revision-policy
 */

namespace Bloom_UX\Revision_Policy;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Autoload classes from the src directory.
spl_autoload_register(
	function ( $class ) {
		$prefix = __NAMESPACE__ . '\\';
		$base   = __DIR__ . '/src/';

		$len = strlen( $prefix );
		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		$relative = substr( $class, $len );
		$file     = $base . 'class-' . str_replace( '\\', '/', strtolower( str_replace( '_', '-', $relative ) ) ) . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

// Initialize CLI command when WP-CLI is present.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	CLI_Command::register();
}

// Hook deferred cleanup after a post is saved.
add_action( 'save_post', array( Cleaner::class, 'cleanup_post' ), 20, 1 );
