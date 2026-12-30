<?php
/**
 * PHPUnit bootstrap for Playful Sparkle Hide Login tests.
 *
 * Provides a minimal WordPress function and option surface for isolated unit tests.
 *
 * @package PlayfulSparkle\HideLogin
 */

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

if ( ! function_exists( 'sanitize_title_with_dashes' ) ) {
	/**
	 * Test-double implementation of WordPress slug sanitization.
	 *
	 * @param mixed $value Submitted slug.
	 * @return string Sanitized URL slug.
	 */
	function sanitize_title_with_dashes( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9_-]+/', '-', $value );

		return trim( preg_replace( '/-+/', '-', $value ), '-' );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * Test-double removal of WordPress request slashes.
	 *
	 * @param mixed $value Unsanitized value.
	 * @return mixed Unslashed string or unchanged non-string value.
	 */
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Test-double implementation of sanitize_key().
	 *
	 * @param mixed $key Key to normalize.
	 * @return string Normalized key.
	 */
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Test-double implementation of sanitize_text_field().
	 *
	 * @param mixed $value Text to normalize.
	 * @return string Trimmed text.
	 */
	function sanitize_text_field( $value ) {
		return trim( (string) $value );
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Test-double translation function.
	 *
	 * @param string      $text   Source text.
	 * @param string|null $domain Optional text domain.
	 * @return string Source text.
	 */
	function __( $text, $domain = null ) {
		return (string) $text;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Test-double wrapper around PHP URL parsing.
	 *
	 * @param mixed $url URL to parse.
	 * @return array<string, int|string>|false Parsed URL or false.
	 */
	function wp_parse_url( $url ) {
		return parse_url( (string) $url );
	}
}

if ( ! function_exists( 'site_url' ) ) {
	/**
	 * Test-double site URL builder.
	 *
	 * @param string $path Relative path.
	 * @return string Test site URL.
	 */
	function site_url( $path = '' ) {
		return 'https://example.test' . $path;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	/**
	 * Test-double homepage URL builder.
	 *
	 * @param string $path Relative path.
	 * @return string Test homepage URL.
	 */
	function home_url( $path = '' ) {
		$base = isset( $GLOBALS['pshl_test_home_url'] ) ? $GLOBALS['pshl_test_home_url'] : 'https://example.test';
		return rtrim( $base, '/' ) . $path;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Test-double WordPress option reader.
	 *
	 * @param string $option  Option name.
	 * @param mixed  $default Default value.
	 * @return mixed Configured test URL or default.
	 */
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
	/**
	 * Test-double HTML tag removal.
	 *
	 * @param mixed $text Source text.
	 * @return string Plain text.
	 */
	function wp_strip_all_tags( $text ) {
		return strip_tags( (string) $text );
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	/**
	 * Test-double removal of trailing slashes.
	 *
	 * @param mixed $value URL or path.
	 * @return string Value without trailing slash characters.
	 */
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
