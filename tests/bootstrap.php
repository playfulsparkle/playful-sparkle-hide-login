<?php
/** PHPUnit bootstrap for Playful Sparkle Hide Login tests. */

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

if ( ! function_exists( 'sanitize_title_with_dashes' ) ) {
	function sanitize_title_with_dashes( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9_-]+/', '-', $value );

		return trim( preg_replace( '/-+/', '-', $value ), '-' );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		return trim( (string) $value );
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) {
		return (string) $text;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url ) {
		return parse_url( (string) $url );
	}
}

if ( ! function_exists( 'site_url' ) ) {
	function site_url( $path = '' ) {
		return 'https://example.test' . $path;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		$base = isset( $GLOBALS['pshl_test_home_url'] ) ? $GLOBALS['pshl_test_home_url'] : 'https://example.test';
		return rtrim( $base, '/' ) . $path;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default = false ) {
		if ( 'home' === $option ) {
			return isset( $GLOBALS['pshl_test_home_url'] ) ? $GLOBALS['pshl_test_home_url'] : 'https://example.test';
		}
		if ( 'siteurl' === $option ) {
			return 'https://example.test';
		}
		return $default;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return strip_tags( (string) $text );
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' );
	}
}

if ( ! class_exists( 'WP' ) ) {
	class WP {
		public $public_query_vars = array( 'm', 'p', 'name', 'page_id' );
		public $private_query_vars = array( 'error', 'preview' );
	}
}

require_once dirname( __DIR__ ) . '/classes/singleton.php';
require_once dirname( __DIR__ ) . '/classes/plugin.php';
require_once dirname( __DIR__ ) . '/classes/diagnostics.php';
