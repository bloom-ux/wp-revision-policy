<?php
/**
 * PHPUnit bootstrap file.
 *
 * @package bloom-ux-revision-policy
 */

// Minimal WordPress constants.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

// Minimal stubs for WordPress functions used by the plugin.
if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	function wp_is_post_autosave( $post_id ) {
		return false;
	}
}

if ( ! function_exists( 'wp_is_post_revision' ) ) {
	function wp_is_post_revision( $post_id ) {
		return false;
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post ) {
		return null;
	}
}

if ( ! function_exists( 'get_post_types' ) ) {
	function get_post_types( $args = array(), $output = 'names' ) {
		return array( 'post', 'page' );
	}
}

if ( ! function_exists( 'post_type_supports' ) ) {
	function post_type_supports( $post_type, $feature ) {
		return in_array( $post_type, array( 'post', 'page' ), true );
	}
}

if ( ! function_exists( 'wp_list_pluck' ) ) {
	function wp_list_pluck( $list, $field ) {
		$out = array();
		foreach ( $list as $item ) {
			if ( is_object( $item ) && isset( $item->$field ) ) {
				$out[] = $item->$field;
			} elseif ( is_array( $item ) && isset( $item[ $field ] ) ) {
				$out[] = $item[ $field ];
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

// Autoload plugin classes.
require_once __DIR__ . '/../src/class-config.php';
require_once __DIR__ . '/../src/class-cleaner.php';
