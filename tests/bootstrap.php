<?php
/**
 * PHPUnit bootstrap for Playful Sparkle Hide Login tests.
 *
 * Provides a minimal WordPress function and option surface for isolated unit tests.
 *
 * @package PlayfulSparkle\HideLogin
 */

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
define( 'PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME', 'playful-sparkle-hide-login/playful-sparkle-hide-login.php' );

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['pshl_test_hooks'][ $hook ][] = $callback;
}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	add_action( $hook, $callback, $priority, $accepted_args );
}
function remove_action( $hook, $callback, $priority = 10 ) {
	$GLOBALS['pshl_test_removed_hooks'][] = array( $hook, $callback );
}
function do_action( $hook ) {}
function is_plugin_active_for_network( $plugin ) {
	return isset( $GLOBALS['pshl_test_network_options']['active_sitewide_plugins'][ $plugin ] );
}
function get_blog_option( $blog_id, $option, $default = false ) {
	return isset( $GLOBALS['pshl_test_blogs'][ $blog_id ]['options'][ $option ] )
		? $GLOBALS['pshl_test_blogs'][ $blog_id ]['options'][ $option ]
		: $default;
}
if ( ! function_exists( 'add_option' ) ) {
	/**
	 * Test-double implementation of add_option().
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 * @return bool Whether the option was added.
	 */
	function add_option( $option, $value ) {
		$options = isset( $GLOBALS['pshl_test_options'] ) ? $GLOBALS['pshl_test_options'] : array();
		if ( array_key_exists( $option, $options ) ) {
			return false;
		}
		$GLOBALS['pshl_test_options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * Test-double implementation of update_option().
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 * @return bool Whether the option was updated.
	 */
	function update_option( $option, $value ) {
		$GLOBALS['pshl_test_options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * Test-double implementation of esc_attr().
	 *
	 * @param mixed $value Value to escape.
	 * @return string Escaped attribute value.
	 */
	function esc_attr( $value ) {
		return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'checked' ) ) {
	/**
	 * Test-double implementation of checked().
	 *
	 * @param mixed $checked Value being checked.
	 * @param mixed $current Current value.
	 * @param bool  $echo    Whether to echo the result.
	 * @return string Checked attribute or an empty string.
	 */
	function checked( $checked, $current = true, $echo = true ) {
		$result = (string) $checked === (string) $current ? ' checked="checked"' : '';
		if ( $echo ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'disabled' ) ) {
	/**
	 * Test-double implementation of disabled().
	 *
	 * @param mixed $disabled Value being checked.
	 * @param mixed $current  Current value.
	 * @param bool  $echo     Whether to echo the result.
	 * @return string Disabled attribute or an empty string.
	 */
	function disabled( $disabled, $current = true, $echo = true ) {
		$result = (string) $disabled === (string) $current ? ' disabled="disabled"' : '';
		if ( $echo ) {
			echo $result;
		}
		return $result;
	}
}
function add_site_option( $option, $value ) {
	if ( array_key_exists( $option, isset( $GLOBALS['pshl_test_network_options'] ) ? $GLOBALS['pshl_test_network_options'] : array() ) ) {
		return false;
	}
	$GLOBALS['pshl_test_network_options'][ $option ] = $value;
	return true;
}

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
		$base = isset( $GLOBALS['pshl_test_site_url'] ) ? $GLOBALS['pshl_test_site_url'] : 'https://example.test';
		return rtrim( $base, '/' ) . $path;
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
		if ( isset( $GLOBALS['pshl_test_options'] ) && array_key_exists( $option, $GLOBALS['pshl_test_options'] ) ) {
			return $GLOBALS['pshl_test_options'][ $option ];
		}
		if ( 'home' === $option ) {
			return isset( $GLOBALS['pshl_test_home_url'] ) ? $GLOBALS['pshl_test_home_url'] : 'https://example.test';
		}
		if ( 'siteurl' === $option ) {
			return 'https://example.test';
		}
		return $default;
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		return $url;
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite() {
		return ! empty( $GLOBALS['pshl_test_multisite'] );
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		return in_array( $capability, isset( $GLOBALS['pshl_test_capabilities'] ) ? $GLOBALS['pshl_test_capabilities'] : array(), true );
	}
}

if ( ! function_exists( 'is_ssl' ) ) {
	function is_ssl() {
		return false;
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		return ! empty( $GLOBALS['pshl_test_logged_in'] );
	}
}

if ( ! function_exists( 'wp_get_referer' ) ) {
	function wp_get_referer() {
		return isset( $_SERVER['HTTP_REFERER'] ) ? $_SERVER['HTTP_REFERER'] : false;
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $value ) {
		return rtrim( $value, '/\\' ) . '/';
	}
}

if ( ! function_exists( 'wp_sanitize_redirect' ) ) {
	function wp_sanitize_redirect( $value ) {
		return str_replace( ' ', '%20', $value );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url, $base = null ) {
		if ( ! is_array( $args ) ) {
			$args = array( $args => $url );
			$url = $base;
		}
		$query = array();
		foreach ( $args as $key => $value ) {
			$query[] = $key . ( '' === $value ? '' : '=' . $value );
		}
		return $url . '?' . implode( '&', $query );
	}
}

if ( ! function_exists( 'is_network_admin' ) ) {
	function is_network_admin() {
		return ! empty( $GLOBALS['pshl_test_network_admin'] );
	}
	function admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/' . $path;
	}
	function network_admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/network/' . $path;
	}
	function esc_attr_e( $text, $domain = null ) {
		echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
	function esc_url( $url ) {
		return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args ) {
		if ( ! isset( $args['name'] ) ) {
			return isset( $GLOBALS['pshl_test_posts'] ) ? $GLOBALS['pshl_test_posts'] : array();
		}
		return isset( $GLOBALS['pshl_test_post_slugs'] ) && in_array( $args['name'], $GLOBALS['pshl_test_post_slugs'], true ) ? array( 1 ) : array();
	}
}

if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action, $query_arg = false, $stop = true ) {
		return true;
	}
	function get_post_types( $args = array(), $output = 'names' ) {
		return array( 'post' );
	}
	function get_permalink( $post ) {
		return $post->url;
	}
	function wp_remote_get( $url, $args ) {
		$GLOBALS['pshl_test_http_requests'] = isset( $GLOBALS['pshl_test_http_requests'] )
			? $GLOBALS['pshl_test_http_requests'] + 1
			: 1;
		if ( isset( $GLOBALS['pshl_test_clock'] ) ) {
			$GLOBALS['pshl_test_clock'] += 13;
		}
		return array( 'status' => 200, 'headers' => array(), 'body' => '' );
	}
	function is_wp_error( $value ) {
		return false;
	}
	function wp_remote_retrieve_response_code( $response ) {
		return $response['status'];
	}
	function wp_remote_retrieve_headers( $response ) {
		return $response['headers'];
	}
	function wp_remote_retrieve_body( $response ) {
		return $response['body'];
	}
	class PSHL_Test_Json_Response extends Exception {
		public $data;
		public function __construct( $data ) {
			$this->data = $data;
		}
	}
	function wp_send_json_success( $data = null ) {
		throw new PSHL_Test_Json_Response( $data );
	}
}

if ( ! function_exists( 'add_submenu_page' ) ) {
	function add_submenu_page( $parent, $title, $menu_title, $capability, $slug, $callback ) {
		$GLOBALS['pshl_test_menus'][] = array( $parent, $capability, $slug, $title, $menu_title );
	}
}

if ( ! function_exists( 'is_super_admin' ) ) {
	function is_super_admin() {
		return true;
	}
}

if ( ! function_exists( 'check_admin_referer' ) ) {
	function check_admin_referer( $action ) {
		return true;
	}
}

if ( ! function_exists( 'get_site_option' ) ) {
	function get_site_option( $name, $default = false ) {
		return isset( $GLOBALS['pshl_test_network_options'][ $name ] ) ? $GLOBALS['pshl_test_network_options'][ $name ] : $default;
	}
	function update_site_option( $name, $value ) {
		$GLOBALS['pshl_test_network_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return isset( $GLOBALS['pshl_test_user_id'] ) ? $GLOBALS['pshl_test_user_id'] : 1;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $expiration = 0 ) {
		$GLOBALS['pshl_test_transients'][ $key ] = $value;
		return true;
	}
	function get_transient( $key ) {
		return isset( $GLOBALS['pshl_test_transients'][ $key ] ) ? $GLOBALS['pshl_test_transients'][ $key ] : false;
	}
	function delete_transient( $key ) {
		unset( $GLOBALS['pshl_test_transients'][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'add_settings_error' ) ) {
	function add_settings_error( $setting, $code, $message, $type = 'error' ) {
		$GLOBALS['pshl_test_settings_errors'][] = compact( 'setting', 'code', 'message', 'type' );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $name, $value ) {
		return $value;
	}
}

if ( ! function_exists( 'get_blogaddress_by_id' ) ) {
	function get_blogaddress_by_id( $blog_id ) {
		return trailingslashit( $GLOBALS['pshl_test_blogs'][ $blog_id ]['siteurl'] );
	}
	function switch_to_blog( $blog_id ) {
		if ( ! empty( $GLOBALS['pshl_test_uninstall'] ) ) {
			$GLOBALS['pshl_test_uninstall_blog'] = $blog_id;
			return;
		}
		$GLOBALS['pshl_test_previous_blog'] = array(
			'options' => isset( $GLOBALS['pshl_test_options'] ) ? $GLOBALS['pshl_test_options'] : array(),
			'siteurl' => isset( $GLOBALS['pshl_test_site_url'] ) ? $GLOBALS['pshl_test_site_url'] : 'https://example.test',
		);
		$GLOBALS['pshl_test_options'] = $GLOBALS['pshl_test_blogs'][ $blog_id ]['options'];
		$GLOBALS['pshl_test_site_url'] = $GLOBALS['pshl_test_blogs'][ $blog_id ]['siteurl'];
	}
	function restore_current_blog() {
		if ( ! empty( $GLOBALS['pshl_test_uninstall'] ) ) {
			$GLOBALS['pshl_test_uninstall_blog'] = 0;
			return;
		}
		$GLOBALS['pshl_test_options'] = $GLOBALS['pshl_test_previous_blog']['options'];
		$GLOBALS['pshl_test_site_url'] = $GLOBALS['pshl_test_previous_blog']['siteurl'];
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		$GLOBALS['pshl_test_deleted_options'][] = array( isset( $GLOBALS['pshl_test_uninstall_blog'] ) ? $GLOBALS['pshl_test_uninstall_blog'] : 0, $name );
	}
	function delete_site_option( $name ) {
		$GLOBALS['pshl_test_deleted_network_options'][] = $name;
	}
	function delete_site_transient( $name ) {
		$GLOBALS['pshl_test_deleted_site_transients'][] = $name;
	}
	function get_sites( $args ) {
		return array( 1, 2 );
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

if ( ! class_exists( 'WP_Http' ) ) {
	class WP_Http {
		public static function make_absolute_url( $location, $base ) {
			if ( '/' === substr( $location, 0, 1 ) && '/' !== substr( $location, 1, 1 ) ) {
				$parts = parse_url( $base );
				return $parts['scheme'] . '://' . $parts['host'] . $location;
			}
			return $location;
		}
	}
}

require_once dirname( __DIR__ ) . '/classes/singleton.php';
require_once __DIR__ . '/clock.php';
require_once dirname( __DIR__ ) . '/classes/plugin.php';
require_once dirname( __DIR__ ) . '/classes/diagnostics.php';
