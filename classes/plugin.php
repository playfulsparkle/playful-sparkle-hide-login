<?php

namespace PlayfulSparkle\HideLogin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Core login-routing and settings integration.
 *
 * @package PlayfulSparkle\HideLogin
 */
class Plugin {

	use Singleton;

	/**
	 * WordPress option and Settings API identifiers use snake_case.
	 * Rendered HTML IDs use kebab-case and are kept in separate constants.
	 */
	const OPTION_LOGIN_SLUG = 'playful_sparkle_hide_login_login_slug';
	const OPTION_ENABLED = 'playful_sparkle_hide_login_enabled';
	const OPTION_REDIRECT_SLUG = 'playful_sparkle_hide_login_redirect_slug';
	const OPTION_REDIRECT_DESTINATION = 'playful_sparkle_hide_login_redirect_destination';
	const SETTINGS_SECTION_ID = 'playful_sparkle_hide_login_settings_section';
	const SETTINGS_NETWORK_ERROR_ID = 'playful_sparkle_hide_login_network';
	const SETTINGS_ERROR_LOGIN_SLUG = 'invalid_login_slug';
	const SETTINGS_ERROR_REDIRECT_SLUG = 'invalid_redirect_slug';
	const SETTINGS_ERROR_NETWORK_SLUGS = 'invalid_network_slugs';
	const AJAX_ACTION_DISMISS_ADMIN_NOTICE = 'playful_sparkle_hide_login_dismiss_admin_notice';
	const AJAX_ACTION_GENERATE_LOGIN_SLUG = 'playful_sparkle_hide_login_generate_slug';
	const NONCE_ACTION_DISMISS_ADMIN_NOTICE = 'playful_sparkle_hide_login_dismissible_notice';
	const NONCE_ACTION_GENERATE_LOGIN_SLUG = 'playful_sparkle_hide_login_generate_slug';
	const DISMISSIBLE_NOTICE_WARNING_COMMENTS = 'playful_sparkle_hide_login_disable_notice_warning_comments';
	const HTML_LOGIN_SLUG_ID = 'playful-sparkle-hide-login-login-slug';
	const HTML_REDIRECT_SLUG_ID = 'playful-sparkle-hide-login-redirect-slug';
	const HTML_REDIRECT_DESTINATION_ID = 'playful-sparkle-hide-login-redirect-destination';

	/**
	 * Whether the current request was redirected away from the default login PHP script.
	 *
	 * @var bool
	 */
	private $wp_login_php;

	/**
	 * Cached WordPress query variables that must not be used as login URL slugs.
	 *
	 * @var array|null
	 */
	private $cached_forbidden_slugs;

	/**
	 * Allowed WordPress origins, cached by site and configured URL values.
	 *
	 * @var array<string, string[]>
	 */
	private $allowed_origins_cache = array();

	/**
	 * Plugin activation checks cached for the current request.
	 *
	 * @var array<string, bool>
	 */
	private $active_plugin_cache = array();

	/**
	 * Whether conflict-related deactivation has already been attempted.
	 *
	 * @var bool|null Null until attempted, then true.
	 */
	private $conflict_plugin_cache = null;

	/**
	 * Initialize plugin hooks and deconflict with the Rename wp-login.php plugin.
	 *
	 * Network and site activation conflicts deactivate this plugin and register a
	 * corresponding administrator notice. Otherwise, routing, settings, AJAX,
	 * export-data, and diagnostics hooks are registered with WordPress.
	 *
	 * @return void
	 */
	protected function init() {
		if ( is_multisite() && $this->is_plugin_active_for_network_lightweight( 'rename-wp-login/rename-wp-login.php' ) ) {
			$this->handle_plugin_conflict( 'network_admin_notices' );
			return;
		}

		if ( $this->is_plugin_active_lightweight( 'rename-wp-login/rename-wp-login.php' ) ) {
			$this->handle_plugin_conflict( 'admin_notices' );
			return;
		}

		$this->register_multisite_hooks();
		$this->register_core_hooks();
		$this->register_admin_hooks();
	}

	/**
	 * Deactivate this plugin and register the conflict notice for the active scope.
	 *
	 * @param string $notice_hook WordPress administration notice hook.
	 * @return void
	 */
	private function handle_plugin_conflict( $notice_hook ) {
		$this->deactivate_plugin_from_conflict();
		add_action( $notice_hook, array( $this, 'admin_notices_plugin_conflict' ) );
		if ( null !== $this->get_get_parameter( 'activate' ) ) {
			unset( $_GET['activate'] );
		}
	}

	/**
	 * Register Multisite-only settings and administration hooks.
	 *
	 * @return void
	 */
	private function register_multisite_hooks() {
		if ( is_multisite() && $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME ) ) {
			add_action( 'wpmu_options', array( $this, 'wpmu_options' ) );
			add_action( 'update_wpmu_options', array( $this, 'update_wpmu_options' ) );

			add_filter( 'network_admin_plugin_action_links_' . PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME, array(
					$this,
					'plugin_action_links'
			) );
		}

		if ( is_multisite() ) {
			add_action( 'wp_before_admin_bar_render', array( $this, 'modify_mysites_menu' ), 999 );
		}
	}

	/**
	 * Register routing, URL filtering, privacy, and diagnostics hooks.
	 *
	 * @return void
	 */
	private function register_core_hooks() {
		add_filter( 'plugin_action_links_' . PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME, array( $this, 'plugin_action_links' ) );
		add_filter( 'site_url', array( $this, 'site_url' ), 10, 4 );
		add_filter( 'network_site_url', array( $this, 'network_site_url' ), 10, 3 );
		add_filter( 'update_welcome_email', array( $this, 'welcome_email' ), 10, 2 );

		if ( ! $this->is_login_rewrite_enabled() ) {
			return;
		}

		add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ), 9999 );
		add_action( 'init', array( $this, 'init_block_access' ) );
		add_action( 'wp_loaded', array( $this, 'wp_loaded' ) );
		add_action( 'setup_theme', array( $this, 'setup_theme' ), 1 );

		add_filter( 'wp_redirect', array( $this, 'wp_redirect' ), 10, 2 );

		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

		add_action( 'template_redirect', array( $this, 'redirect_export_data' ) );
		add_filter( 'login_url', array( $this, 'login_url' ), 10, 3 );

		add_filter( 'user_request_action_email_content', array( $this, 'user_request_action_email_content' ), 999, 2 );

		add_filter( 'site_status_tests', array( $this, 'site_status_tests' ) );
	}

	/**
	 * Register administration settings, notices, AJAX, and assets.
	 *
	 * @return void
	 */
	private function register_admin_hooks() {
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'admin_init' ) );
			add_action( 'admin_menu', array( $this, 'register_settings_menu_page' ) );
			add_action( 'admin_notices', array( $this, 'admin_notices' ) );
			add_action( 'network_admin_notices', array( $this, 'admin_notices' ) );
			add_action( 'wp_ajax_' . self::AJAX_ACTION_DISMISS_ADMIN_NOTICE, array( $this, 'dismiss_admin_notice' ) );
			add_action( 'wp_ajax_' . self::AJAX_ACTION_GENERATE_LOGIN_SLUG, array( $this, 'ajax_generate_login_slug' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts_notifs' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts_settings' ) );
			add_action( 'admin_notices', array( $this, 'warning_options_discussion' ) );
			add_filter( 'manage_sites_action_links', array( $this, 'manage_sites_action_links' ), 10, 3 );
			Diagnostics::get_instance();
		}
	}

	/**
	 * Retrieve and sanitize a scalar GET parameter.
	 *
	 * @param string $key Parameter name.
	 * @return string|null
	 */
	private function get_get_parameter( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This helper only reads query parameters for display/routing; it does not perform state changes.
		if ( ! is_string( $key ) || '' === $key || ! isset( $_GET[ $key ] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only routing input; state changes validate a core confirmation key.
		$value = wp_unslash( $_GET[ $key ] );
		if ( ! is_scalar( $value ) ) {
			return null;
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Retrieve a submitted settings/AJAX value after WordPress request slashes are removed.
	 *
	 * Settings API submissions are protected by options.php, network settings use the
	 * siteoptions nonce, and AJAX callers verify their action-specific nonce first.
	 * Password fields are returned unchanged because sanitizing a password can alter
	 * valid credentials; callers pass them directly to WordPress authentication.
	 *
	 * @param string $key POST field name.
	 * @return string|false|null String value, false for a malformed value, or null when absent.
	 */
	private function get_post_parameter( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Callers use the Settings API nonce, multisite siteoptions nonce, plugin AJAX nonce, or WordPress core public form workflow as documented above.
		if ( ! is_string( $key ) || '' === $key || ! is_array( $_POST ) || ! array_key_exists( $key, $_POST ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Callers use Settings API/siteoptions nonces, plugin AJAX nonce/capability checks, or core authentication workflows.
		$value = wp_unslash( $_POST[ $key ] );
		if ( ! is_string( $value ) ) {
			return false;
		}

		return $value;
	}

	/**
	 * Retrieve a WordPress login request value and sanitize it for header/URL use.
	 *
	 * WordPress core performs action-specific nonce checks in wp-login.php. This plugin
	 * only inspects the action and redirect target to preserve the core login workflow.
	 *
	 * @param string $key Request field name.
	 * @return string|null
	 */
	private function get_request_parameter( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Read-only login request fields are delegated to WordPress core, which performs action-specific nonce validation.
		if ( ! is_string( $key ) || '' === $key || ! isset( $_REQUEST[ $key ] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Core validates authentication actions and confirmation keys; this helper only reads routing parameters.
		$value = wp_unslash( $_REQUEST[ $key ] );
		if ( ! is_scalar( $value ) ) {
			return null;
		}

		return wp_sanitize_redirect( (string) $value );
	}

	/**
	 * Return the bounded, unslashed query string for the current request.
	 *
	 * @return string
	 */
	private function get_request_query_string() {
		if ( ! isset( $_SERVER['QUERY_STRING'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- QUERY_STRING is a structured URL component; it is validated here and sanitized with wp_sanitize_redirect() below.
		$raw_query_string = wp_unslash( $_SERVER['QUERY_STRING'] );
		if ( ! is_string( $raw_query_string ) || strlen( $raw_query_string ) > 8192 || preg_match( '/[\x00-\x1F\x7F]/', $raw_query_string ) ) {
			return '';
		}

		$query_string = wp_sanitize_redirect( $raw_query_string );
		if ( ! is_string( $query_string ) || strlen( $query_string ) > 8192 ) {
			return '';
		}

		return $query_string;
	}

	/**
	 * Append the current request query parameters to a local redirect URL.
	 *
	 * @param string $url Base redirect URL.
	 * @return string
	 */
	private function append_request_query_string( $url ) {
		$query_string = $this->get_request_query_string();
		if ( '' === $query_string ) {
			return $url;
		}

		$separator = false === strpos( $url, '?' ) ? '?' : '&';
		return wp_sanitize_redirect( $url . $separator . $query_string );
	}

	/**
	 * Parse the current request URI without assuming that a path component exists.
	 *
	 * @return array
	 */
	private function get_request_parts() {
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The raw request target must remain intact for URL parsing; length, control characters, and path structure are validated immediately below.
			$request_uri = wp_unslash( $_SERVER['REQUEST_URI'] );
			if ( ! is_string( $request_uri ) ) {
				return array();
			}
		} else {
			$request_uri = '/';
		}

		// A request target should be small and must not contain raw control characters.
		if ( strlen( $request_uri ) > 8192 || preg_match( '/[\x00-\x1F\x7F]/', $request_uri ) ) {
			return array();
		}

		$request = parse_url( $request_uri );
		if ( ! is_array( $request ) ) {
			return array();
		}

		if ( isset( $request['path'] ) && is_string( $request['path'] ) ) {
			$request['path'] = rawurldecode( $request['path'] );
			if ( preg_match( '/[\x00-\x1F\x7F]/', $request['path'] ) ) {
				return array();
			}
		}

		return $request;
	}

	/**
	 * Determine whether a URL is local to this WordPress installation.
	 * WordPress-generated URLs may be trusted after URL syntax and scheme validation.
	 *
	 * @param string   $url                   URL to inspect.
	 * @param int|null $blog_id               Optional multisite blog ID.
	 * @param bool     $trusted_wordpress_url Whether the URL came from a core URL filter.
	 * @return bool
	 */
	private function is_local_url( $url, $blog_id = null, $trusted_wordpress_url = false ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		$url_parts = parse_url( $url );
		if ( false === $url_parts ) {
			return false;
		}

		// Path-relative URLs remain on the current origin. Reject protocol-relative URLs
		// unless their host is explicitly one of this WordPress installation's origins.
		if ( empty( $url_parts['host'] ) ) {
			return ! isset( $url_parts['scheme'] ) && 0 !== strpos( $url, '//' );
		}

		if ( isset( $url_parts['user'] ) || isset( $url_parts['pass'] ) ) {
			return false;
		}

		$scheme = isset( $url_parts['scheme'] )
			? strtolower( $url_parts['scheme'] )
			: ( is_ssl() ? 'https' : 'http' );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		$url_host = strtolower( rtrim( $url_parts['host'], '.' ) );
		$url_port = isset( $url_parts['port'] )
			? (int) $url_parts['port']
			: ( 'https' === $scheme ? 443 : 80 );

		if ( '' === $url_host || $url_port < 1 || $url_port > 65535 ) {
			return false;
		}

		// URLs received directly from WordPress's site_url/network_site_url filters
		// have already been constructed by core and may include a legitimate domain
		// mapping or reverse-proxy host supplied by another URL filter. Still reject
		// malformed URLs, credentials, and non-HTTP schemes above. Never apply this
		// trust mode to request-controlled wp_redirect() destinations.
		if ( $trusted_wordpress_url ) {
			return true;
		}

		$requested_origin = $scheme . '://' . $url_host . ':' . $url_port;
		$allowed_origins  = $this->get_allowed_wordpress_origins( $blog_id );

		return in_array( $requested_origin, $allowed_origins, true );
	}

	/**
	 * Lightweight request-local plugin activation checks using WordPress option data.
	 *
	 * @param string $plugin Plugin basename.
	 * @return bool
	 */
	private function is_plugin_active_lightweight( $plugin ) {
		$cache_key = 'site:' . (string) $plugin;
		if ( array_key_exists( $cache_key, $this->active_plugin_cache ) ) {
			return $this->active_plugin_cache[ $cache_key ];
		}
		$active = (array) get_option( 'active_plugins', array() );
		$active = in_array( (string) $plugin, $active, true );
		$this->active_plugin_cache[ $cache_key ] = $active;
		return $active;
	}

	/**
	 * Lightweight multisite network plugin activation check.
	 *
	 * @param string $plugin Plugin basename.
	 * @return bool
	 */
	private function is_plugin_active_for_network_lightweight( $plugin ) {
		$cache_key = 'network:' . (string) $plugin;
		if ( array_key_exists( $cache_key, $this->active_plugin_cache ) ) {
			return $this->active_plugin_cache[ $cache_key ];
		}
		$active = false;
		if ( is_multisite() ) {
			$active_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
			$active = isset( $active_plugins[ (string) $plugin ] );
		}
		$this->active_plugin_cache[ $cache_key ] = $active;
		return $active;
	}

	/**
	 * Load the administration plugin API only for an actual deactivation operation.
	 *
	 * @return void
	 */
	private function deactivate_plugin_from_conflict() {
		if ( null !== $this->conflict_plugin_cache ) {
			return;
		}
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME );
		}
		$this->conflict_plugin_cache = true;
	}

	/**
	 * Build allowed origins from stored WordPress URLs without invoking URL filters.
	 *
	 * URL filters are deliberately avoided here because a domain-mapping callback may
	 * call site_url() or home_url() and re-enter this plugin's routing filters.
	 *
	 * @param int|null $blog_id Optional multisite blog ID associated with the URL filter.
	 * @return array
	 */
	private function get_allowed_wordpress_origins( $blog_id = null ) {
		$effective_blog_id = null !== $blog_id ? (int) $blog_id : ( function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0 );
		$home_url_value = get_option( 'home' );
		$siteurl_value = get_option( 'siteurl' );
		$network_domain = '';
		if ( is_multisite() && isset( $GLOBALS['current_site']->domain ) ) {
			$network_domain = (string) $GLOBALS['current_site']->domain;
		}
		$blog_home = is_multisite() && $effective_blog_id > 0 ? get_blog_option( $effective_blog_id, 'home' ) : '';
		$blog_siteurl = is_multisite() && $effective_blog_id > 0 ? get_blog_option( $effective_blog_id, 'siteurl' ) : '';
		$cache_key = $effective_blog_id . '|' . md5(
			(string) $home_url_value . '|' .
			(string) $siteurl_value . '|' .
			(string) $blog_home . '|' .
			(string) $blog_siteurl . '|' .
			$network_domain
		);
		if ( isset( $this->allowed_origins_cache[ $cache_key ] ) ) {
			return $this->allowed_origins_cache[ $cache_key ];
		}

		$urls = array(
			$home_url_value,
			$siteurl_value,
		);

		if ( is_multisite() ) {
			if ( null !== $blog_id && (int) $blog_id > 0 ) {
				$urls[] = get_blog_option( (int) $blog_id, 'home' );
				$urls[] = get_blog_option( (int) $blog_id, 'siteurl' );
			}


			global $current_site;
			if ( is_object( $current_site ) && ! empty( $current_site->domain ) ) {
				$network_domain = $current_site->domain;
				$urls[] = 'http://' . $network_domain . '/';
				$urls[] = 'https://' . $network_domain . '/';
			}
		}

		$origins = array();
		foreach ( $urls as $candidate_url ) {
			if ( ! is_string( $candidate_url ) || '' === $candidate_url ) {
				continue;
			}

			$parts = parse_url( $candidate_url );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
				continue;
			}

			if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
				continue;
			}

			$host = strtolower( rtrim( $parts['host'], '.' ) );
			if ( '' === $host || preg_match( '/[\x00-\x20\x7F]/', $host ) ) {
				continue;
			}

			if ( isset( $parts['port'] ) ) {
				$port = (int) $parts['port'];
				if ( $port < 1 || $port > 65535 ) {
					continue;
				}

				$schemes = isset( $parts['scheme'] )
					? array( strtolower( $parts['scheme'] ) )
					: array( 'http', 'https' );
				foreach ( $schemes as $allowed_scheme ) {
					$origins[] = $allowed_scheme . '://' . $host . ':' . $port;
				}
			} else {
				// WordPress may switch between HTTP and HTTPS (for example behind TLS
				// termination). Treat both default ports as the same configured host.
				$origins[] = 'http://' . $host . ':80';
				$origins[] = 'https://' . $host . ':443';
			}
		}

		$origins = array_values( array_unique( $origins ) );
		$this->allowed_origins_cache[ $cache_key ] = $origins;
		return $origins;
	}

	/**
	 * Identify WordPress endpoints that cannot safely be used as login or decoy slugs.
	 *
	 * @param string $slug Candidate slug.
	 * @return bool
	 */
	private function is_reserved_slug( $slug ) {
		if ( ! is_string( $slug ) || '' === $slug || strlen( $slug ) > 200 ) {
			return true;
		}

		$slug = strtolower( $slug );

		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*$/D', $slug ) ) {
			return true;
		}

		return 0 === strpos( $slug, 'wp-login' )
			|| 0 === strpos( $slug, 'wp-admin' )
			|| in_array( $slug, array( 'wp-register', 'wp-signup', 'wp-activate', 'wp-content', 'wp-includes', 'wp-json', 'index', 'xmlrpc' ), true );
	}

	/**
	 * Read a site-specific plugin setting.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $default     Default value.
	 * @return mixed
	 */
	private function get_site_setting_option( $option_name, $default = false ) {
		return get_option( $option_name, $default );
	}

	/**
	 * Read a network-wide plugin setting.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $default     Default value.
	 * @return mixed
	 */
	private function get_network_setting_option( $option_name, $default = false ) {
		return get_site_option( $option_name, $default );
	}

	/**
	 * Read a setting belonging to a specific site.
	 *
	 * @param int    $blog_id    Site ID.
	 * @param string $option_name Option name.
	 * @param mixed  $default     Default value.
	 * @return mixed
	 */
	private function get_blog_setting_option( $blog_id, $option_name, $default = false ) {
		// get_blog_option() is a multisite-only WordPress function. On a
		// single-site installation, the current site's options are stored in
		// the regular options table and must be read with get_option().
		if ( ! is_multisite() ) {
			return get_option( $option_name, $default );
		}

		if ( function_exists( 'get_blog_option' ) ) {
			return \get_blog_option( $blog_id, $option_name, $default );
		}

		// Defensive fallback for unusual multisite bootstrap environments.
		if ( function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
			switch_to_blog( (int) $blog_id );
			$value = get_option( $option_name, $default );
			restore_current_blog();
			return $value;
		}

		return $default;
	}

	private function is_network_rewrite_disabled() {
		return is_multisite()
			&& $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME )
			&& '0' === (string) $this->get_network_setting_option( self::OPTION_ENABLED, null );
	}

	/**
	 * Resolve the site override, network default, or pre-checkbox legacy setting.
	 *
	 * @param int|string|null $blog_id Optional site ID.
	 * @return bool
	 */
	public function is_login_rewrite_enabled( $blog_id = null ) {
		if ( $this->is_network_rewrite_disabled() ) {
			return false;
		}
		$enabled = $blog_id
			? $this->get_blog_setting_option( $blog_id, self::OPTION_ENABLED, null )
			: $this->get_site_setting_option( self::OPTION_ENABLED, null );
		if ( null !== $enabled ) {
			return '1' === (string) $enabled;
		}

		if ( is_multisite() && $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME ) ) {
			$enabled = $this->get_network_setting_option( self::OPTION_ENABLED, null );
			if ( null !== $enabled ) {
				return '1' === (string) $enabled;
			}
			$network_slug = $this->get_network_setting_option( self::OPTION_LOGIN_SLUG, false );
			if ( is_string( $network_slug ) && '' !== $network_slug ) {
				return true;
			}
		}

		$legacy_slug = $blog_id
			? $this->get_blog_setting_option( $blog_id, self::OPTION_LOGIN_SLUG, false )
			: $this->get_site_setting_option( self::OPTION_LOGIN_SLUG, false );
		return is_string( $legacy_slug ) && '' !== $legacy_slug;
	}

	/**
	 * Normalize a submitted URL slug without accepting path or query delimiters.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	private function normalize_slug( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );
		if ( '' === $value || preg_match( '/[\/\\?#%\x00-\x1F\x7F]/', $value ) ) {
			return '';
		}

		$slug = sanitize_title_with_dashes( $value );
		if ( ! is_string( $slug ) || $this->is_reserved_slug( $slug ) ) {
			return '';
		}

		return $slug;
	}

	/**
	 * Validate both settings together to prevent cross-field collisions.
	 *
	 * @param string $login_slug Login path segment.
	 * @param string $redirect_slug Decoy path segment.
	 * @return bool
	 */
	private function is_valid_settings_pair( $login_slug, $redirect_slug ) {
		return $this->is_valid_login_slug( $login_slug, $redirect_slug )
			&& $this->is_valid_redirect_slug( $redirect_slug, $login_slug );
	}

	/**
	 * Read a submitted value when present, otherwise normalize the supplied fallback.
	 *
	 * @param string $key Request field name.
	 * @param mixed  $fallback Fallback value.
	 * @return string
	 */
	private function get_submitted_slug( $key, $fallback ) {
		$submitted_value = $this->get_post_parameter( $key );
		if ( false === $submitted_value ) {
			return '';
		}

		if ( null !== $submitted_value ) {
			return $this->normalize_slug( sanitize_text_field( $submitted_value ) );
		}

		return $this->normalize_slug( $fallback );
	}

	/**
	 * Get a site setting, falling back to network defaults when network-activated.
	 *
	 * @param string $option_name Option name.
	 * @param string $default     Default slug.
	 * @return string
	 */
	private function get_effective_setting_slug( $option_name, $default ) {
		$local_value = $this->get_site_setting_option( $option_name, null );
		$local_slug  = $this->normalize_slug( $local_value );
		if ( '' !== $local_slug ) {
			return $local_slug;
		}

		if ( is_multisite() && $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME ) ) {
			$network_slug = $this->normalize_slug( $this->get_network_setting_option( $option_name, $default ) );
			if ( '' !== $network_slug ) {
				return $network_slug;
			}
		}

		return $default;
	}

	/**
	 * Return the last valid effective settings pair, or conservative defaults.
	 *
	 * @return array
	 */
	private function get_safe_saved_settings_pair() {
		$login_slug    = $this->get_effective_setting_slug( self::OPTION_LOGIN_SLUG, '' );
		$redirect_slug = $this->get_effective_setting_slug( self::OPTION_REDIRECT_SLUG, '404' );

		if ( ! $this->is_valid_settings_pair( $login_slug, $redirect_slug ) ) {
			$login_slug    = $this->new_login_slug();
			$redirect_slug = $this->new_redirect_slug();
		}

		if ( ! $this->is_valid_settings_pair( $login_slug, $redirect_slug ) ) {
			$redirect_slug = '404' === $login_slug ? 'not-found' : '404';
		}

		if ( ! $this->is_valid_settings_pair( $login_slug, $redirect_slug ) ) {
			$login_slug = $this->new_login_slug();
		}

		if ( ! $this->is_valid_settings_pair( $login_slug, $redirect_slug ) ) {
			$redirect_slug = '404';
		}

		if ( ! $this->is_valid_settings_pair( $login_slug, $redirect_slug ) ) {
			// This is an exceptionally defensive fallback for manually corrupted data.
			$login_slug    = $this->new_login_slug();
			$redirect_slug = 'not-found';
		}

		if ( ! $this->is_valid_settings_pair( $login_slug, $redirect_slug ) ) {
			// Keep the values non-empty; the runtime validators still reject bad requests.
			$redirect_slug = '404';
		}

		return array(
			'login'    => $login_slug,
			'redirect' => $redirect_slug,
		);
	}

	/**
	 * Validate a login slug before storing it.
	 *
	 * @param string $slug Candidate slug.
	 * @param string|null $redirect_slug Optional decoy slug to compare against.
	 * @return bool
	 */
	private function is_valid_login_slug( $slug, $redirect_slug = null ) {
		if ( null === $redirect_slug ) {
			$redirect_slug = $this->new_redirect_slug();
		}

		return is_string( $slug )
			&& ! $this->is_reserved_slug( $slug )
			&& ! in_array( $slug, $this->forbidden_slugs(), true )
			&& $slug !== $redirect_slug;
	}

	/**
	 * Validate the decoy destination slug before storing it.
	 *
	 * Avoid wp-admin and wp-login endpoints because they are intercepted by the
	 * plugin itself and could cause a redirect loop or expose the login form.
	 *
	 * @param string $slug Candidate slug.
	 * @param string|null $login_slug Optional login slug to compare against.
	 * @return bool
	 */
	private function is_valid_redirect_slug( $slug, $login_slug = null ) {
		if ( null === $login_slug ) {
			$login_slug = $this->new_login_slug();
		}

		return is_string( $slug )
			&& ! $this->is_reserved_slug( $slug )
			&& ! in_array( $slug, $this->forbidden_slugs(), true )
			&& $slug !== $login_slug;
	}

	/**
	 * Sanitize the login URL option while preserving the previous value on failure.
	 *
	 * @param mixed $value Submitted option value.
	 * @return string
	 */
	public function sanitize_login_slug( $value ) {
		$saved_pair    = $this->get_safe_saved_settings_pair();
		$login_slug    = $this->get_submitted_slug( self::OPTION_LOGIN_SLUG, $value );
		$redirect_slug = $this->get_submitted_slug( self::OPTION_REDIRECT_SLUG, $this->get_effective_setting_slug( self::OPTION_REDIRECT_SLUG, '404' ) );

		$valid_slug = $this->is_submitted_redirect_destination_homepage()
			? $this->is_valid_login_slug( $login_slug, '' )
			: $this->is_valid_settings_pair( $login_slug, $redirect_slug );

		if ( ! $valid_slug ) {
			add_settings_error(
				self::OPTION_LOGIN_SLUG,
				self::SETTINGS_ERROR_LOGIN_SLUG,
				__( 'Enter a valid login URL slug that is not reserved or the same as the redirection URL.', 'playful-sparkle-hide-login' ),
				'error'
			);

			return $saved_pair['login'];
		}

		return $login_slug;
	}

	/**
	 * Sanitize the decoy destination as part of the complete submitted settings pair.
	 *
	 * @param mixed $value Submitted option value.
	 * @return string
	 */
	public function sanitize_redirect_slug( $value ) {
		$saved_pair    = $this->get_safe_saved_settings_pair();
		$login_slug    = $this->get_submitted_slug( self::OPTION_LOGIN_SLUG, $this->get_effective_setting_slug( self::OPTION_LOGIN_SLUG, 'login' ) );
		$redirect_slug = $this->get_submitted_slug( self::OPTION_REDIRECT_SLUG, $value );

		if ( $this->is_submitted_redirect_destination_homepage() ) {
			return $saved_pair['redirect'];
		}

		if ( ! $this->is_valid_settings_pair( $login_slug, $redirect_slug ) ) {
			add_settings_error(
				self::OPTION_REDIRECT_SLUG,
				self::SETTINGS_ERROR_REDIRECT_SLUG,
				__( 'Enter a valid redirection URL slug that differs from the login URL.', 'playful-sparkle-hide-login' ),
				'error'
			);

			return $saved_pair['redirect'];
		}

		return $redirect_slug;
	}

	/**
	 * Filter the Site Health async-test list.
	 *
	 * Hooked to the site_status_tests filter. The plugin removes the loopback
	 * requests test because its own on-demand diagnostics perform bounded loopbacks.
	 *
	 * @param array<string, mixed> $tests Site Health test configuration.
	 * @return array<string, mixed> Filtered test configuration.
	 */
	public function site_status_tests( $tests ) {
		if ( isset( $tests['async'] ) && is_array( $tests['async'] ) ) {
			unset( $tests['async']['loopback_requests'] );
		}

		return $tests;
	}

	/**
	 * Remove the private login route from privacy confirmation emails.
	 *
	 * Hooked to the user_request_action_email_content filter.
	 *
	 * @param string               $email_text  Email body supplied by WordPress.
	 * @param array<string, mixed> $email_data Confirmation data, including confirm_url.
	 * @return string Filtered email body.
	 */
	public function user_request_action_email_content( $email_text, $email_data ) {
		if ( ! is_string( $email_text ) || ! is_array( $email_data ) || empty( $email_data['confirm_url'] ) || ! is_string( $email_data['confirm_url'] ) ) {
			return $email_text;
		}

		$parts = parse_url( $email_data['confirm_url'] );
		$site_parts = parse_url( get_option( 'siteurl' ) );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || ! is_array( $site_parts ) ) {
			return $email_text;
		}

		$slug = $this->new_login_slug();
		$query = isset( $parts['query'] ) ? explode( '&', $parts['query'] ) : array();
		$query = array_filter(
			$query,
			static function ( $argument ) use ( $slug ) {
				$key = explode( '=', $argument, 2 )[0];
				return rawurldecode( $key ) !== $slug;
			}
		);
		$confirm_url = $parts['scheme'] . '://' . $parts['host'];
		if ( isset( $parts['port'] ) ) {
			$confirm_url .= ':' . $parts['port'];
		}
		$confirm_url .= rtrim( isset( $site_parts['path'] ) ? $site_parts['path'] : '', '/' ) . '/wp-login.php';
		if ( $query ) {
			$confirm_url .= '?' . implode( '&', $query );
		}
		if ( isset( $parts['fragment'] ) ) {
			$confirm_url .= '#' . $parts['fragment'];
		}

		return str_replace( '###CONFIRM_URL###', esc_url_raw( $confirm_url ), $email_text );
	}

	/**
	 * Determine whether the site permalink structure has a trailing slash.
	 *
	 * @return bool True when WordPress stores a permalink structure ending in a slash.
	 */
	private function use_trailing_slashes() {
		$permalink_structure = get_option( 'permalink_structure' );

		return is_string( $permalink_structure ) && '/' === substr( $permalink_structure, -1 );
	}

	/**
	 * Apply the site's trailing-slash preference to a URL or path.
	 *
	 * @param string $string URL or path to normalize.
	 * @return string The normalized value.
	 */
	private function user_trailingslashit( $string ) {

		return $this->use_trailing_slashes() ? trailingslashit( $string ) : untrailingslashit( $string );

	}

	/**
	 * Load the WordPress theme template after marking a hidden login route as the index.
	 *
	 * This callback emulates WordPress theme loading for an internal login-form
	 * request after plugins_loaded has remapped $pagenow.
	 *
	 * @return never This method terminates execution through wp_die or require/die.
	 */
	private function wp_template_loader() {

		global $pagenow;

		$pagenow = 'index.php';

		if ( ! defined( 'WP_USE_THEMES' ) ) {

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP_USE_THEMES is a WordPress core constant required by the core template loader.
			define( 'WP_USE_THEMES', true );

		}

		wp();

		require_once( ABSPATH . WPINC . '/template-loader.php' );

		die;

	}

	/**
	 * Replace wp-admin links in the multisite toolbar with private login links.
	 *
	 * Hooked to wp_before_admin_bar_render. Blog nodes are updated only when their
	 * node IDs are shaped like WordPress blog IDs.
	 *
	 * @return void
	 */
	public function modify_mysites_menu() {
		global $wp_admin_bar;

		if ( ! is_object( $wp_admin_bar ) ) {
			return;
		}

		$all_toolbar_nodes = $wp_admin_bar->get_nodes();
		if ( ! is_array( $all_toolbar_nodes ) ) {
			return;
		}

		foreach ( $all_toolbar_nodes as $node ) {
			if ( ! is_object( $node ) || empty( $node->id ) || ! isset( $node->href ) || ! is_string( $node->href ) ) {
				continue;
			}

			if ( preg_match( '/^blog-(\d+)(.*)/', $node->id, $matches ) ) {
				$blog_id = $matches[1];
				if ( ! $this->is_login_rewrite_enabled( $blog_id ) ) {
					continue;
				}
				if ( $login_slug = $this->new_login_slug( $blog_id ) ) {
					if ( ! $matches[2] || '-d' === $matches[2] ) {
						$args       = $node;
						$old_href = $args->href;
						$admin_suffix = '/wp-admin/';
						if ( substr( $old_href, -strlen( $admin_suffix ) ) === $admin_suffix ) {
							$args->href = substr( $old_href, 0, -strlen( $admin_suffix ) ) . trailingslashit( $login_slug );
						}
						if ( $old_href !== $args->href ) {
							$wp_admin_bar->add_node( $args );
						}
					} elseif ( strpos( $node->href, '/wp-admin/' ) !== false ) {
						$wp_admin_bar->remove_node( $node->id );
					}
				}
			}
		}
	}

	/**
	 * Resolve the effective private login slug for a site.
	 *
	 * Site and network options are preferred. If no valid slug exists, a cryptographically
	 * secure login-<suffix> value is generated and persisted for the requested scope.
	 *
	 * @param int|string $blog_id Optional multisite blog ID.
	 * @return string Effective login slug.
	 */
	private function new_login_slug( $blog_id = '' ) {
		if ( $blog_id ) {
			$stored_value = $this->get_blog_setting_option( $blog_id, self::OPTION_LOGIN_SLUG, false );
			$slug         = $this->normalize_slug( $stored_value );
			if ( '' !== $slug && ! $this->is_reserved_slug( $slug ) && ! in_array( $slug, $this->forbidden_slugs(), true ) ) {
				return $slug;
			}
		} else {
			$stored_value = $this->get_site_setting_option( self::OPTION_LOGIN_SLUG, false );
			$slug         = $this->normalize_slug( $stored_value );
			if ( '' !== $slug && ! $this->is_reserved_slug( $slug ) && ! in_array( $slug, $this->forbidden_slugs(), true ) ) {
				return $slug;
			}
		}

		$network_active = is_multisite()
			&& function_exists( 'is_plugin_active_for_network' )
			&& $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME );

		if ( $network_active ) {
			$network_value = $this->get_network_setting_option( self::OPTION_LOGIN_SLUG, false );
			$network_slug  = $this->normalize_slug( $network_value );
			if ( '' !== $network_slug && ! $this->is_reserved_slug( $network_slug ) && ! in_array( $network_slug, $this->forbidden_slugs(), true ) ) {
				return $network_slug;
			}
		}

		try {
			$generated_slug = self::generate_secure_login_slug();
		} catch ( \Exception $exception ) {
			if ( defined( 'WP_CLI' ) ) {
				return 'login';
			}

			wp_die(
				esc_html__( 'A secure login URL is unavailable because the system random number generator failed. Restore access with WP-CLI by deactivating Playful Sparkle Hide Login.', 'playful-sparkle-hide-login' ),
				'',
				array( 'response' => 503 )
			);
			return 'login';
		}

		if ( $network_active ) {
			if ( false === $this->get_network_setting_option( self::OPTION_LOGIN_SLUG, false ) ) {
				add_site_option( self::OPTION_LOGIN_SLUG, $generated_slug );
			} else {
				update_site_option( self::OPTION_LOGIN_SLUG, $generated_slug );
			}

			$stored_slug = $this->normalize_slug( $this->get_network_setting_option( self::OPTION_LOGIN_SLUG, false ) );
		} elseif ( $blog_id ) {
			update_blog_option( $blog_id, self::OPTION_LOGIN_SLUG, $generated_slug );
			$stored_slug = $this->normalize_slug( $this->get_blog_setting_option( $blog_id, self::OPTION_LOGIN_SLUG, false ) );
		} else {
			if ( false === $this->get_site_setting_option( self::OPTION_LOGIN_SLUG, false ) ) {
				add_option( self::OPTION_LOGIN_SLUG, $generated_slug );
			} else {
				update_option( self::OPTION_LOGIN_SLUG, $generated_slug );
			}

			$stored_slug = $this->normalize_slug( $this->get_site_setting_option( self::OPTION_LOGIN_SLUG, false ) );
		}

		if ( '' !== $stored_slug && ! $this->is_reserved_slug( $stored_slug ) && ! in_array( $stored_slug, $this->forbidden_slugs(), true ) ) {
			return $stored_slug;
		}

		return $generated_slug;
	}

	/**
	 * Resolve the effective decoy URL slug.
	 *
	 * Invalid or stale values are not reused, and the login slug is always excluded
	 * to prevent the decoy route from becoming a redirect loop.
	 *
	 * @return string Effective decoy slug.
	 */
	private function new_redirect_slug() {
		$slug = $this->get_site_setting_option( self::OPTION_REDIRECT_SLUG, false );
		if ( is_string( $slug ) && '' !== $slug && ! $this->is_reserved_slug( $slug ) && ! in_array( $slug, $this->forbidden_slugs(), true ) && $slug !== $this->new_login_slug() ) {
			return $slug;
		}

		if ( is_multisite() && $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME ) ) {
			$network_slug = $this->get_network_setting_option( self::OPTION_REDIRECT_SLUG, '404' );
			if ( is_string( $network_slug ) && '' !== $network_slug && ! $this->is_reserved_slug( $network_slug ) && ! in_array( $network_slug, $this->forbidden_slugs(), true ) && $network_slug !== $this->new_login_slug() ) {
				return $network_slug;
			}
		}

		// A stale or corrupted setting must not make the decoy point back to the login URL.
		return '404' === $this->new_login_slug() ? 'not-found' : '404';
	}

	/**
	 * Resolve whether blocked requests use the homepage or a custom decoy path.
	 *
	 * @return 'homepage'|'custom' Effective redirect destination mode.
	 */
	private function new_redirect_destination() {
		$destination = $this->get_site_setting_option( self::OPTION_REDIRECT_DESTINATION, false );

		if ( 'homepage' === $destination || 'custom' === $destination ) {
			return $destination;
		}

		if ( is_multisite() && $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME ) ) {
			$network_destination = $this->get_network_setting_option( self::OPTION_REDIRECT_DESTINATION, 'custom' );
			if ( 'homepage' === $network_destination || 'custom' === $network_destination ) {
				return $network_destination;
			}
		}

		return 'custom';
	}

	/**
	 * Normalize the submitted redirect destination setting.
	 *
	 * @param mixed $value Submitted destination value.
	 * @return 'homepage'|'custom' Homepage or custom-decoy mode.
	 */
	public function sanitize_redirect_destination( $value ) {
		return 'homepage' === $value ? 'homepage' : 'custom';
	}

	/**
	 * Determine whether the current POST submission selected the homepage destination.
	 *
	 * @return bool True when the sanitized redirect-destination field is homepage.
	 */
	private function is_submitted_redirect_destination_homepage() {
		$destination = $this->get_post_parameter( self::OPTION_REDIRECT_DESTINATION );

		return is_string( $destination )
			&& 'homepage' === sanitize_key( $destination );
	}

	/**
	 * Build the effective private login URL for this site or a multisite blog.
	 *
	 * The method applies the plugin's home URL filter and formats the slug according
	 * to the WordPress permalink structure.
	 *
	 * @param string|null $scheme Optional URL scheme.
	 * @param int|null    $blog_id Optional multisite blog ID.
	 * @return string Private login URL.
	 */
	public function new_login_url( $scheme = null, $blog_id = null ) {

		if ( is_multisite() && null !== $blog_id && (int) $blog_id > 0 ) {
			$url = get_site_url( (int) $blog_id, '/', $scheme );
		} else {
			$url = site_url( '/', $scheme );
		}

		$url = apply_filters( 'playful_sparkle_hide_login_home_url', $url );

		if ( get_option( 'permalink_structure' ) ) {
			return $this->user_trailingslashit( trailingslashit( $url ) . $this->new_login_slug( $blog_id ) );
		}

		return trailingslashit( $url ) . '?' . rawurlencode( $this->new_login_slug( $blog_id ) );
	}

	/**
	 * Build the URL used for logged-out decoy and administration redirects.
	 *
	 * @param string|null $scheme Optional URL scheme.
	 * @return string Homepage or custom decoy URL.
	 */
	public function new_redirect_url( $scheme = null ) {
		if ( 'homepage' === $this->new_redirect_destination() ) {
			return home_url( '/', $scheme );
		}

		if ( get_option( 'permalink_structure' ) ) {

			return $this->user_trailingslashit( home_url( '/', $scheme ) . $this->new_redirect_slug() );

		} else {

			return home_url( '/', $scheme ) . '?' . $this->new_redirect_slug();

		}

	}

	/**
	 * Render the administration notice for an incompatible plugin conflict.
	 *
	 * Hooked to network_admin_notices or admin_notices when Rename wp-login.php is active.
	 *
	 * @return void
	 */
	public function admin_notices_plugin_conflict() {
		printf(
			'<div class="error notice is-dismissible"><p>%s</p></div>',
			esc_html__( 'Playful Sparkle Hide Login could not be activated because Rename wp-login.php is active. Deactivate the conflicting plugin to use Playful Sparkle Hide Login.', 'playful-sparkle-hide-login' )
		);
	}

	/**
	 * Generate a URL-safe login path using cryptographically secure randomness.
	 *
	 * Sixteen random bytes provide 128 bits of entropy. Hex encoding produces
	 * a lowercase path segment containing only URL-safe characters.
	 *
	 * @return string
	 */
	private static function generate_secure_login_suffix() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Generate the default login path for a new installation.
	 *
	 * @return string
	 */
	private static function generate_secure_login_slug() {
		return 'login-' . self::generate_secure_login_suffix();
	}


	/**
	 * Create the initial private login path without overwriting existing settings.
	 *
	 * @param bool $network_wide Whether activation applies to the whole network.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		try {
			if ( is_multisite() && $network_wide ) {
				update_site_option( self::OPTION_ENABLED, '0' );
				$existing_slug = get_site_option( self::OPTION_LOGIN_SLUG, false );
				if ( false === $existing_slug || '' === $existing_slug ) {
					$generated_slug = self::generate_secure_login_slug();
					if ( false === $existing_slug ) {
						add_site_option( self::OPTION_LOGIN_SLUG, $generated_slug );
					} else {
						update_site_option( self::OPTION_LOGIN_SLUG, $generated_slug );
					}
				}
			} else {
				update_option( self::OPTION_ENABLED, '0' );
				$existing_slug = get_option( self::OPTION_LOGIN_SLUG, false );
				if ( false === $existing_slug || '' === $existing_slug ) {
					$generated_slug = self::generate_secure_login_slug();
					if ( false === $existing_slug ) {
						add_option( self::OPTION_LOGIN_SLUG, $generated_slug );
					} else {
						update_option( self::OPTION_LOGIN_SLUG, $generated_slug );
					}
				}
			}
		} catch ( \Exception $exception ) {
			wp_die(
				esc_html__( 'A secure login URL could not be generated because the system random number generator is unavailable. Please check the server PHP environment before activating this plugin.', 'playful-sparkle-hide-login' )
			);
		}

		do_action( 'playful_sparkle_hide_login_activate' );
	}

	/**
	 * Render the network-wide settings controls.
	 *
	 * Hooked to the wpmu_options action in multisite. This callback requires
	 * manage_network_options and renders network defaults for login and decoy routes.
	 *
	 * @return void
	 */
	public function wpmu_options() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		$network_login_slug    = $this->normalize_slug( $this->get_network_setting_option( self::OPTION_LOGIN_SLUG, $this->new_login_slug() ) );
		$network_redirect_slug = $this->normalize_slug( $this->get_network_setting_option( self::OPTION_REDIRECT_SLUG, '404' ) );
		$network_destination   = $this->sanitize_redirect_destination( $this->get_network_setting_option( self::OPTION_REDIRECT_DESTINATION, 'custom' ) );
		if ( ! $this->is_valid_settings_pair( $network_login_slug, $network_redirect_slug ) ) {
			$network_login_slug    = $this->new_login_slug();
			$network_redirect_slug = '404' === $network_login_slug ? 'not-found' : '404';
		}

		?>
		<h3><?php esc_html_e( 'Playful Sparkle Hide Login', 'playful-sparkle-hide-login' ); ?></h3>
		<?php $this->restore_network_settings_error(); ?>
		<?php settings_errors( self::SETTINGS_NETWORK_ERROR_ID ); ?>
		<?php $this->render_recovery_notice(); ?>
		<?php $this->render_login_cache_notice( true ); ?>
		<?php $this->render_public_login_warning(); ?>
		<p><?php esc_html_e( 'Set the network-wide default login URL and the URL used as a decoy for blocked requests. Individual sites can override the login URL in their own settings.', 'playful-sparkle-hide-login' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Login URL rewriting', 'playful-sparkle-hide-login' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_ENABLED ); ?>" value="1"<?php checked( '1', (string) $this->get_network_setting_option( self::OPTION_ENABLED, $this->get_network_setting_option( self::OPTION_LOGIN_SLUG, false ) ? '1' : '0' ) ); ?>> <?php esc_html_e( 'Enable login URL rewriting for the network', 'playful-sparkle-hide-login' ); ?></label>
					<p class="description"><?php esc_html_e( 'When enabled, sites can disable rewriting individually. Disabling it here restores the standard login on every site. Bookmark the login URL before enabling it.', 'playful-sparkle-hide-login' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::HTML_LOGIN_SLUG_ID ); ?>"><?php esc_html_e( 'Network-wide login URL', 'playful-sparkle-hide-login' ); ?></label></th>
				<td>
					<div class="playful-sparkle-hide-login-login-url-field">
						<div class="playful-sparkle-hide-login-login-url-control">
							<input id="<?php echo esc_attr( self::HTML_LOGIN_SLUG_ID ); ?>" type="text" name="<?php echo esc_attr( self::OPTION_LOGIN_SLUG ); ?>" value="<?php echo esc_attr( $network_login_slug ); ?>" class="regular-text" autocomplete="off" spellcheck="false">
							<?php $this->render_login_slug_generator_controls(); ?>
						</div>
						<?php $this->render_login_slug_generator_notice(); ?>
						<?php $this->render_login_content_warning( $network_login_slug ); ?>
					</div>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::HTML_REDIRECT_SLUG_ID ); ?>"><?php esc_html_e( 'Redirection URL', 'playful-sparkle-hide-login' ); ?></label></th>
				<td>
					<fieldset class="playful-sparkle-hide-login-redirect-options" data-redirect-destination>
						<legend class="screen-reader-text"><?php esc_html_e( 'Redirection URL destination', 'playful-sparkle-hide-login' ); ?></legend>
						<label>
							<input id="<?php echo esc_attr( self::HTML_REDIRECT_DESTINATION_ID ); ?>" name="<?php echo esc_attr( self::OPTION_REDIRECT_DESTINATION ); ?>" type="radio" value="homepage"<?php checked( $network_destination, 'homepage' ); ?>>
							<span><?php esc_html_e( 'Homepage', 'playful-sparkle-hide-login' ); ?></span>
						</label>
						<br>
						<label>
							<input name="<?php echo esc_attr( self::OPTION_REDIRECT_DESTINATION ); ?>" type="radio" value="custom"<?php checked( $network_destination, 'custom' ); ?>>
							<span><?php esc_html_e( 'Custom:', 'playful-sparkle-hide-login' ); ?></span>
						</label>
						<label class="screen-reader-text" for="<?php echo esc_attr( self::HTML_REDIRECT_SLUG_ID ); ?>"><?php esc_html_e( 'Custom redirection URL slug', 'playful-sparkle-hide-login' ); ?></label>
						<code><?php echo esc_html( trailingslashit( home_url() ) . ( get_option( 'permalink_structure' ) ? '' : '?' ) ); ?></code>
						<input id="<?php echo esc_attr( self::HTML_REDIRECT_SLUG_ID ); ?>" type="text" name="<?php echo esc_attr( self::OPTION_REDIRECT_SLUG ); ?>" value="<?php echo esc_attr( $network_redirect_slug ); ?>" class="regular-text" data-redirect-custom-input<?php disabled( 'homepage', $network_destination ); ?>>
					</fieldset>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save submitted network-wide login routing settings.
	 *
	 * Hooked to the update_wpmu_options action. Requires network administration
	 * capability and the core siteoptions nonce, validates the complete slug pair,
	 * and preserves existing options when validation fails.
	 *
	 * @return void
	 */
	public function update_wpmu_options() {
		if ( ! is_super_admin() || ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		check_admin_referer( 'siteoptions' );

		$login_fallback    = $this->get_network_setting_option( self::OPTION_LOGIN_SLUG, $this->new_login_slug() );
		$redirect_fallback = $this->get_network_setting_option( self::OPTION_REDIRECT_SLUG, '404' );
		$login_slug        = $this->get_submitted_slug( self::OPTION_LOGIN_SLUG, $login_fallback );
		$redirect_slug     = $this->get_submitted_slug( self::OPTION_REDIRECT_SLUG, $redirect_fallback );
		$destination       = $this->get_submitted_redirect_destination();

		$valid_slug = 'homepage' === $destination
			? $this->is_valid_login_slug( $login_slug, '' )
			: $this->is_valid_settings_pair( $login_slug, $redirect_slug );

		if ( $valid_slug ) {
			update_site_option( self::OPTION_LOGIN_SLUG, $login_slug );
			update_site_option( self::OPTION_REDIRECT_SLUG, $redirect_slug );
			update_site_option( self::OPTION_REDIRECT_DESTINATION, $destination );
			update_site_option( self::OPTION_ENABLED, '1' === $this->get_post_parameter( self::OPTION_ENABLED ) ? '1' : '0' );
			delete_transient( 'pshl_network_error_' . get_current_user_id() );
			return;
		}

		if ( '1' !== $this->get_post_parameter( self::OPTION_ENABLED ) ) {
			update_site_option( self::OPTION_ENABLED, '0' );
		}
		set_transient( 'pshl_network_error_' . get_current_user_id(), true, 60 );
	}

	/**
	 * Return the normalized submitted network redirect destination.
	 *
	 * @return string homepage or custom.
	 */
	private function get_submitted_redirect_destination() {
		$submitted_destination = $this->get_post_parameter( self::OPTION_REDIRECT_DESTINATION );
		if ( null === $submitted_destination || false === $submitted_destination ) {
			return 'custom';
		}

		$destination = sanitize_key( $submitted_destination );
		return 'homepage' === $destination ? 'homepage' : 'custom';
	}

	/**
	 * Restore a network settings error after WordPress redirects back to the form.
	 *
	 * @return void
	 */
	private function restore_network_settings_error() {
		$key = 'pshl_network_error_' . get_current_user_id();
		if ( ! get_transient( $key ) ) {
			return;
		}
		delete_transient( $key );
		add_settings_error(
			self::SETTINGS_NETWORK_ERROR_ID,
			self::SETTINGS_ERROR_NETWORK_SLUGS,
			__( 'The network login URL and redirection URL must be valid, distinct path segments. Existing URLs were preserved.', 'playful-sparkle-hide-login' ),
			'error'
		);
	}

	/**
	 * Register plugin fields in WordPress General Settings.
	 *
	 * Hooked to admin_init. Fields and sanitizers operate on the general-settings
	 * options API and add settings errors for invalid login-route pairs.
	 *
	 * @return void
	 */
	public function admin_init() {

		add_settings_section(
				self::SETTINGS_SECTION_ID,
				esc_html__( 'Playful Sparkle Hide Login', 'playful-sparkle-hide-login' ),
				array( $this, 'settings_section_description' ),
				'general'
		);

		add_settings_field(
				self::OPTION_ENABLED,
				esc_html__( 'Login URL rewriting', 'playful-sparkle-hide-login' ),
				array( $this, 'enabled_input' ),
				'general',
				self::SETTINGS_SECTION_ID
		);

		add_settings_field(
				self::OPTION_LOGIN_SLUG,
				'<label for="' . esc_attr( self::HTML_LOGIN_SLUG_ID ) . '">' . esc_html__( 'Login URL', 'playful-sparkle-hide-login' ) . '</label>',
				array( $this, 'login_slug_input' ),
				'general',
				self::SETTINGS_SECTION_ID
		);

		add_settings_field(
				self::OPTION_REDIRECT_SLUG,
				'<label for="' . esc_attr( self::HTML_REDIRECT_SLUG_ID ) . '">' . esc_html__( 'Redirection URL', 'playful-sparkle-hide-login' ) . '</label>',
				array( $this, 'redirect_slug_input' ),
				'general',
				self::SETTINGS_SECTION_ID
		);

		register_setting( 'general', self::OPTION_LOGIN_SLUG, array( $this, 'sanitize_login_slug' ) );
		register_setting( 'general', self::OPTION_REDIRECT_SLUG, array( $this, 'sanitize_redirect_slug' ) );
		register_setting( 'general', self::OPTION_REDIRECT_DESTINATION, array( $this, 'sanitize_redirect_destination' ) );
		if ( ! $this->is_network_rewrite_disabled() ) {
			register_setting( 'general', self::OPTION_ENABLED, array( $this, 'sanitize_enabled' ) );
		}

	}

	/**
	 * Reject enabling with an invalid submitted login or redirection URL.
	 *
	 * @param mixed $value Submitted checkbox value.
	 * @return string
	 */
	public function sanitize_enabled( $value ) {
		if ( ! is_string( $value ) || '1' !== $value ) {
			return '0';
		}

		$login_slug = $this->get_submitted_slug( self::OPTION_LOGIN_SLUG, $this->get_effective_setting_slug( self::OPTION_LOGIN_SLUG, '' ) );
		$redirect_slug = $this->get_submitted_slug( self::OPTION_REDIRECT_SLUG, $this->get_effective_setting_slug( self::OPTION_REDIRECT_SLUG, '404' ) );
		$valid = $this->is_submitted_redirect_destination_homepage()
			? $this->is_valid_login_slug( $login_slug, '' )
			: $this->is_valid_settings_pair( $login_slug, $redirect_slug );
		if ( ! $valid ) {
			add_settings_error( self::OPTION_ENABLED, 'invalid_enable_settings', __( 'Login URL rewriting was not changed because the submitted URLs are invalid.', 'playful-sparkle-hide-login' ), 'error' );
			return $this->is_login_rewrite_enabled() ? '1' : '0';
		}
		return '1';
	}

	public function enabled_input() {
		?>
		<?php if ( ! $this->is_network_rewrite_disabled() ) : ?>
			<input type="hidden" name="<?php echo esc_attr( self::OPTION_ENABLED ); ?>" value="0">
		<?php endif; ?>
		<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_ENABLED ); ?>" value="1"<?php checked( $this->is_login_rewrite_enabled() ); ?><?php disabled( $this->is_network_rewrite_disabled() ); ?>> <?php esc_html_e( 'Enable login URL rewriting for this site', 'playful-sparkle-hide-login' ); ?></label>
		<p class="description"><?php esc_html_e( 'Bookmark the login URL before enabling it. Disabling restores the standard WordPress login URL.', 'playful-sparkle-hide-login' ); ?></p>
		<?php if ( $this->is_network_rewrite_disabled() ) : ?>
			<p class="description"><?php esc_html_e( 'Rewriting is disabled in Network Settings. Your saved site preference is retained.', 'playful-sparkle-hide-login' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render the description and contextual notices for the settings section.
	 *
	 * Hooked to add_settings_section for the general settings page.
	 *
	 * @return void
	 */
	public function settings_section_description() {
		?>
		<div id="playful-sparkle-hide-login-settings">
			<?php $this->render_recovery_notice(); ?>
			<?php $this->render_login_cache_notice(); ?>
			<?php $this->render_public_login_warning(); ?>
			<p><?php esc_html_e( 'Choose a private login URL and a separate destination for visitors who request the default WordPress login or admin endpoints while logged out. Keep the login URL bookmarked.', 'playful-sparkle-hide-login' ); ?></p>
		</div>
		<?php
	}

	private function render_public_login_warning() {
		?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Public login links, including those in blocks, widgets, themes, and plugins, can reveal the private login URL to visitors.', 'playful-sparkle-hide-login' ); ?></p></div>
		<?php
	}

	/**
	 * Warn when the configured login path overlaps content on the current site.
	 *
	 * @param string $slug Login path.
	 * @return void
	 */
	private function render_login_content_warning( $slug ) {
		$matches = get_posts(
			array(
				'name' => $slug,
				'post_type' => array( 'post', 'page' ),
				'post_status' => 'any',
				'posts_per_page' => 1,
				'fields' => 'ids',
			)
		);
		if ( $matches ) {
			echo '<p class="description">' . esc_html__( 'This login path matches an existing page or post on this site and may make it inaccessible.', 'playful-sparkle-hide-login' ) . '</p>';
		}
	}

	/**
	 * Render the secure login URL generator controls and WordPress-style feedback.
	 *
	 * @return void
	 */
	private function render_login_slug_generator_controls( $target_id = self::HTML_LOGIN_SLUG_ID ) {
		?>
		<button type="button" class="button playful-sparkle-hide-login-generate-slug" data-target="<?php echo esc_attr( $target_id ); ?>"><?php esc_html_e( 'Generate secure suffix', 'playful-sparkle-hide-login' ); ?></button>
		<span id="playful-sparkle-hide-login-spinner" class="spinner playful-sparkle-hide-login-spinner" style="float: none;" aria-hidden="true"></span>
		<?php
	}

	/**
	 * Render the generator's accessible inline status message.
	 *
	 * @return void
	 */
	private function render_login_slug_generator_notice() {
		?>
		<div class="playful-sparkle-hide-login-generator-message"><div role="status" aria-live="polite"><p></p></div></div>
		<?php
	}

	/**
	 * Display an actionable warning about page-cache exclusions for the private login URL.
	 *
	 * @param bool $network Whether the notice is rendered for network-wide settings.
	 * @return void
	 */
	public function render_login_cache_notice( $network = false ) {
		$login_url = $this->new_login_url();
		$url_parts = parse_url( $login_url );
		$cache_path = is_array( $url_parts ) && isset( $url_parts['path'] ) ? $url_parts['path'] : '/';

		if ( is_array( $url_parts ) && isset( $url_parts['query'] ) && '' !== $url_parts['query'] ) {
			$cache_path .= '?' . $url_parts['query'];
		}
		?>
		<div class="notice notice-warning inline playful-sparkle-hide-login-cache-notice<?php echo $network ? ' playful-sparkle-hide-login-cache-notice-network' : ''; ?>" role="note">
			<p>
				<strong><?php esc_html_e( 'Caching recommendation', 'playful-sparkle-hide-login' ); ?></strong>
				<?php
				if ( $network ) {
					esc_html_e( 'Exclude each site’s private login URL from page caching at every cache layer, including cache plugins, hosting or server caches, reverse proxies, and CDNs.', 'playful-sparkle-hide-login' );
				} else {
					esc_html_e( 'Exclude this private login URL from page caching at every cache layer, including cache plugins, hosting or server caches, reverse proxies, and CDNs.', 'playful-sparkle-hide-login' );
				}
				?>
			</p>
			<?php if ( ! $network ) : ?>
				<p>
					<?php esc_html_e( 'Login URL path to exclude:', 'playful-sparkle-hide-login' ); ?>
					<code><?php echo esc_html( $cache_path ); ?></code>
				</p>
			<?php endif; ?>
			<p>
				<?php
				esc_html_e( 'In WP Rocket, add the path under Cache → Never Cache URL(s). Custom login URLs are not excluded automatically.', 'playful-sparkle-hide-login' );
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the WP-CLI recovery notice and network settings guidance.
	 *
	 * The notice explains how to deactivate the plugin from the command line if the
	 * private login URL is lost.
	 *
	 * @return void
	 */
	public function render_recovery_notice() {
		?>
		<div class="notice notice-info inline playful-sparkle-hide-login-recovery-notice" role="note">
			<p>
			<?php
			printf(
				'%s',
				wp_kses(
					sprintf(
						/* translators: 1: WP-CLI recovery command, 2: --network command-line option. */
						__( 'Recovery: if you lose this URL, run the WP-CLI command %1$s to restore the standard WordPress login route. Use %2$s for a network-activated multisite installation.', 'playful-sparkle-hide-login' ),
						'<code>' . esc_html( 'wp plugin deactivate playful-sparkle-hide-login' ) . '</code>',
						'<code>' . esc_html( '--network' ) . '</code>'
					),
					array( 'code' => array() )
				)
			);
			?>
			</p>
		</div>
		<?php

		if ( is_multisite() && is_super_admin() && $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME ) ) {
			printf(
				'<p>%s</p>',
				wp_kses(
					sprintf(
						/* translators: %s: URL to the WordPress Network Settings page. */
						__( 'To set a network-wide default, go to <a href="%s">Network Settings</a>.', 'playful-sparkle-hide-login' ),
						esc_url( network_admin_url( 'settings.php#playful-sparkle-hide-login-settings' ) )
					),
					array( 'a' => array( 'href' => array() ) )
				)
			);
		}
	}

	/**
	 * Render the private login slug settings field.
	 *
	 * Hooked to the Settings API field registered for the login-slug option.
	 *
	 * @return void
	 */
	public function login_slug_input() {
		$login_slug = $this->new_login_slug();
		?>
		<div class="playful-sparkle-hide-login-login-url-field">
			<div class="playful-sparkle-hide-login-login-url-control">
				<code><?php echo esc_html( trailingslashit( site_url() ) . ( get_option( 'permalink_structure' ) ? '' : '?' ) ); ?></code>
				<input id="<?php echo esc_attr( self::HTML_LOGIN_SLUG_ID ); ?>" type="text" name="<?php echo esc_attr( self::OPTION_LOGIN_SLUG ); ?>" value="<?php echo esc_attr( $login_slug ); ?>" class="regular-text" autocomplete="off" spellcheck="false">
				<?php if ( get_option( 'permalink_structure' ) && $this->use_trailing_slashes() ) : ?>
					<code>/</code>
				<?php endif; ?>
				<?php $this->render_login_slug_generator_controls(); ?>
			</div>
			<?php $this->render_login_slug_generator_notice(); ?>
			<?php $this->render_login_content_warning( $login_slug ); ?>
		</div>
		<?php
		echo '<p class="description">' . esc_html__( 'A cryptographically random, URL-safe suffix is added to the login path automatically on new installations. Generate a new suffix at any time to preserve the current base path, then save the settings.', 'playful-sparkle-hide-login' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Protect your website by changing the login URL and preventing access to the wp-login.php page and the wp-admin directory to non-connected people.', 'playful-sparkle-hide-login' ) . '</p>';
	}

	/**
	 * Render the decoy destination and custom slug settings field.
	 *
	 * Hooked to the Settings API field registered for the redirect-slug option.
	 *
	 * @return void
	 */
	public function redirect_slug_input() {
		$destination = $this->new_redirect_destination();
		?>
		<fieldset class="playful-sparkle-hide-login-redirect-options" data-redirect-destination>
			<legend class="screen-reader-text"><?php esc_html_e( 'Redirection URL destination', 'playful-sparkle-hide-login' ); ?></legend>
			<label>
				<input id="<?php echo esc_attr( self::HTML_REDIRECT_DESTINATION_ID ); ?>" name="<?php echo esc_attr( self::OPTION_REDIRECT_DESTINATION ); ?>" type="radio" value="homepage"<?php checked( $destination, 'homepage' ); ?>>
				<span><?php esc_html_e( 'Homepage', 'playful-sparkle-hide-login' ); ?></span>
			</label>
			<br>
			<label>
				<input name="<?php echo esc_attr( self::OPTION_REDIRECT_DESTINATION ); ?>" type="radio" value="custom"<?php checked( $destination, 'custom' ); ?>>
				<span><?php esc_html_e( 'Custom:', 'playful-sparkle-hide-login' ); ?></span>
			</label>
			<label class="screen-reader-text" for="<?php echo esc_attr( self::HTML_REDIRECT_SLUG_ID ); ?>"><?php esc_html_e( 'Custom redirection URL slug', 'playful-sparkle-hide-login' ); ?></label>
			<code><?php echo esc_html( trailingslashit( home_url() ) . ( get_option( 'permalink_structure' ) ? '' : '?' ) ); ?></code>
			<input id="<?php echo esc_attr( self::HTML_REDIRECT_SLUG_ID ); ?>" type="text" name="<?php echo esc_attr( self::OPTION_REDIRECT_SLUG ); ?>" value="<?php echo esc_attr( $this->new_redirect_slug() ); ?>" data-redirect-custom-input<?php disabled( 'homepage', $destination ); ?>>
			<?php if ( get_option( 'permalink_structure' ) && $this->use_trailing_slashes() ) : ?>
				<code>/</code>
			<?php endif; ?>
		</fieldset>
		<?php

		echo '<p class="description">' . esc_html__( 'Redirect URL when someone tries to access the wp-login.php page and the wp-admin directory while not logged in.', 'playful-sparkle-hide-login' ) . '</p>';
	}

	/**
	 * Display the private-login success notice after settings are saved.
	 *
	 * Hooked to admin_notices. The notice is limited to General Settings and
	 * only appears after WordPress reports settings-updated.
	 *
	 * @return void
	 */
	public function admin_notices() {

		global $pagenow;

		if ( $this->is_login_rewrite_enabled()
			 && ! is_network_admin()
			 && $pagenow === 'options-general.php'
			 && null !== $this->get_get_parameter( 'settings-updated' )
			 && null === $this->get_get_parameter( 'page' ) ) {

			printf(
				'<div class="updated notice is-dismissible"><p>%s</p></div>',
				sprintf(
					wp_kses(
						/* translators: 1: Login URL; 2: Human-readable login URL. */
						__( 'Your login page is now here: <strong><a href="%1$s">%2$s</a></strong>. Bookmark this page!', 'playful-sparkle-hide-login' ),
						array( 'strong' => array(), 'a' => array( 'href' => array() ) )
					),
					esc_url( $this->new_login_url() ),
					esc_html( $this->new_login_url() )
				)
			);

		}

	}

	/**
	 * Add Settings and Diagnostics links to the plugin action list.
	 *
	 * Hooked to plugin_action_links_<basename> and the equivalent network action-link
	 * filter. Network installations receive Network Settings and Diagnostics URLs.
	 *
	 * @param string[] $links Existing plugin action-link HTML.
	 * @return string[] Filtered plugin action links.
	 */
	public function plugin_action_links( $links ) {

		if ( is_network_admin()
			 && $this->is_plugin_active_for_network_lightweight( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME ) ) {

			array_unshift( $links, '<a href="' . esc_url( network_admin_url( 'settings.php#playful-sparkle-hide-login-settings' ) ) . '">' . esc_html__( 'Settings', 'playful-sparkle-hide-login' ) . '</a>' );
			array_unshift( $links, '<a href="' . esc_url( network_admin_url( 'plugins.php?page=' . Diagnostics::PAGE_SLUG ) ) . '">' . esc_html__( 'Diagnostics', 'playful-sparkle-hide-login' ) . '</a>' );

		} elseif ( ! is_network_admin() ) {

			array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php#playful-sparkle-hide-login-settings' ) ) . '">' . esc_html__( 'Settings', 'playful-sparkle-hide-login' ) . '</a>' );
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'plugins.php?page=' . Diagnostics::PAGE_SLUG ) ) . '">' . esc_html__( 'Diagnostics', 'playful-sparkle-hide-login' ) . '</a>' );

		}

		return $links;

	}

	/**
	 * Redirect confirmed WordPress privacy export requests to the private login route.
	 *
	 * Hooked to template_redirect. It validates the public action, request ID and
	 * confirmation key before confirming the request through WordPress core.
	 *
	 * @return void
	 */
	public function redirect_export_data() {
		$action      = $this->get_get_parameter( 'action' );
		$request_raw = $this->get_get_parameter( 'request_id' );
		$key         = $this->get_get_parameter( 'confirm_key' );

		if ( null === $action || null === $request_raw || null === $key ) {
			return;
		}

		if ( 'confirmaction' !== sanitize_key( $action )
			|| strlen( $request_raw ) > 20
			|| ! preg_match( '/^[0-9]+$/D', $request_raw )
			|| strlen( $key ) > 255 ) {
			return;
		}

		$request_id = (int) $request_raw;

		if ( $request_id < 1 || '' === $key ) {
			return;
		}

		if ( ! function_exists( 'wp_validate_user_request_key' ) ) {
			return;
		}

		$result = wp_validate_user_request_key( $request_id, $key );
		if ( ! is_wp_error( $result ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'action'      => 'confirmaction',
						'request_id'  => $request_id,
						'confirm_key' => $key,
					),
					$this->new_login_url()
				)
			);
			exit;
		}
	}

	/**
	 * Detect login-script and custom-login requests at the plugins_loaded stage.
	 *
	 * Hooked to plugins_loaded at a late priority. It remaps $pagenow and
	 * REQUEST_URI for the private login route and default login/register endpoints.
	 *
	 * @return void
	 */
	public function plugins_loaded() {

		global $pagenow;

		$request      = $this->get_request_parts();
		$request_path = isset( $request['path'] ) && is_string( $request['path'] ) ? $request['path'] : '';
		$is_login_php = (bool) preg_match( '#(?:^|/)wp-login\.php(?:/|$)#i', $request_path );

		$custom_login_url  = $this->new_login_url();
		$custom_login_path = parse_url( $custom_login_url, PHP_URL_PATH );
		$custom_login_path = is_string( $custom_login_path ) ? rawurldecode( $custom_login_path ) : '';
		$is_custom_login   = '' !== $custom_login_path
			&& untrailingslashit( $request_path ) === untrailingslashit( $custom_login_path );

		if ( ! get_option( 'permalink_structure' ) ) {
			$is_custom_login = $is_custom_login && '' === $this->get_get_parameter( $this->new_login_slug() );
		}

		// WordPress normalizes $pagenow to lowercase. Match the script path itself,
		// not arbitrary query-string content that happens to contain wp-login.php.
		if ( ( $is_login_php
			   || 'wp-login.php' === $pagenow
			   || ( '' !== $request_path && untrailingslashit( $request_path ) === site_url( 'wp-login', 'relative' ) ) )
			 && ! is_admin() ) {

			$this->wp_login_php = true;

			$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );

			$pagenow = 'index.php';

		} elseif ( $is_custom_login ) {

			$_SERVER['SCRIPT_NAME'] = $this->new_login_slug();

			$pagenow = 'wp-login.php';

		} elseif ( ( preg_match( '#(?:^|/)wp-register\.php(?:/|$)#i', $request_path )
					 || ( '' !== $request_path && untrailingslashit( $request_path ) === site_url( 'wp-register', 'relative' ) ) )
				   && ! is_admin() ) {

			$this->wp_login_php = true;

			$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );

			$pagenow = 'index.php';
		}

	}

	/**
	 * Block the Customizer for logged-out users.
	 *
	 * Hooked to setup_theme. The Customizer may expose login links, so unauthenticated
	 * requests to customize.php terminate with a 403 response.
	 *
	 * @return void
	 */
	public function setup_theme() {
		global $pagenow;

		if ( ! is_user_logged_in() && 'customize.php' === $pagenow ) {
			wp_die( esc_html__( 'This has been disabled', 'playful-sparkle-hide-login' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Enforce login routing and administration access after WordPress finishes loading.
	 *
	 * Hooked to wp_loaded. This method redirects logged-out administration requests,
	 * preserves allowed post-password and multisite activation workflows, loads
	 * wp-login.php for private-route requests, and terminates execution on redirects.
	 *
	 * @return void
	 */
	public function wp_loaded() {
		global $pagenow;

		$request      = $this->get_request_parts();
		$request_path = isset( $request['path'] ) && is_string( $request['path'] ) ? $request['path'] : '';
		$options_path = untrailingslashit( site_url( 'wp-admin/options.php', 'relative' ) );

		do_action( 'playful_sparkle_hide_login_before_redirect', $request );

		$is_postpass = $this->is_post_password_request();

		if ( ! $is_postpass ) {

			if ( is_admin() && ! is_user_logged_in() && ! defined( 'WP_CLI' ) && ! defined( 'DOING_AJAX' ) && ! defined( 'DOING_CRON' ) && $pagenow !== 'admin-post.php' && $request_path !== $options_path ) {
				wp_safe_redirect( $this->new_redirect_url() );
				die();
			}

			if ( ! is_user_logged_in() && null !== $this->get_get_parameter( 'wc-ajax' ) && $pagenow === 'profile.php' ) {
				wp_safe_redirect( $this->new_redirect_url() );
				die();
			}

			if ( ! is_user_logged_in() && $request_path === $options_path ) {
				wp_safe_redirect( $this->new_redirect_url() );
				exit;
			}

			if ( $pagenow === 'wp-login.php' && '' !== $request_path && $request_path !== $this->user_trailingslashit( $request_path ) && get_option( 'permalink_structure' ) ) {
				wp_safe_redirect( $this->append_request_query_string( $this->user_trailingslashit( $this->new_login_url() ) ) );

				die;

			} elseif ( $this->wp_login_php ) {

				if ( is_multisite()
					 && ( $referer = wp_get_referer() )
					 && strpos( $referer, 'wp-activate.php' ) !== false
					 && ( $referer = parse_url( $referer ) )
					 && ! empty( $referer['query'] ) ) {

					parse_str( $referer['query'], $referer );

					@require_once WPINC . '/ms-functions.php';

					if ( ! empty( $referer['key'] )
						 && is_string( $referer['key'] )
						 && ( $result = wpmu_activate_signup( $referer['key'] ) )
						 && is_wp_error( $result )
						 && ( $result->get_error_code() === 'already_active'
							  || $result->get_error_code() === 'blog_taken' ) ) {

						wp_safe_redirect( $this->append_request_query_string( $this->new_login_url() ) );

						die;

					}

				}

				$this->wp_template_loader();

			} elseif ( $pagenow === 'wp-login.php' ) {
				global $error, $interim_login, $action, $user_login;

				$redirect_to = admin_url();

				$requested_redirect_to = '';
				$requested_redirect_to = $this->get_request_parameter( 'redirect_to' );
				if ( null === $requested_redirect_to ) {
					$requested_redirect_to = '';
				}

				if ( is_user_logged_in() ) {
					$user = wp_get_current_user();
					if ( $this->should_redirect_logged_in_login() ) {
						$logged_in_redirect = apply_filters( 'playful_sparkle_hide_login_logged_in_redirect', $redirect_to, $requested_redirect_to, $user );
						wp_safe_redirect( $logged_in_redirect );
						die();
					}
				}

				@require_once ABSPATH . 'wp-login.php';

				die;

			}

		}

	}

	/**
	 * Preserve WordPress reauthentication and interim-login requests.
	 *
	 * @return bool
	 */
	private function should_redirect_logged_in_login() {
		// These read-only flags select WordPress login behavior.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return null === $this->get_request_parameter( 'action' ) && empty( $_REQUEST['reauth'] ) && ! isset( $_REQUEST['interim-login'] );
	}

	/**
	 * Whether this is the password-protected post form submitting to wp-login.php.
	 *
	 * This is the only request allowed to reach wp-login.php directly, so it has to
	 * match core exactly: core compares the action case-sensitively, shows the login
	 * form for any action it does not recognize, and lets the "key" and "checkemail"
	 * query arguments override the action. The value must therefore never be sanitized
	 * before it is compared.
	 *
	 * @return bool
	 */
	private function is_post_password_request() {
		// WordPress core's postpass form has no nonce. These values are type-checked or compared only
		// against fixed action/query constants and are not used to mutate state or execute credentials.
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		return $this->wp_login_php
			&& isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD']
			&& isset( $_REQUEST['action'] ) && 'postpass' === $_REQUEST['action']
			&& isset( $_POST['post_password'] ) && is_string( $_POST['post_password'] )
			&& ! isset( $_GET['key'] )
			&& ! isset( $_GET['checkemail'] );
		// phpcs:enable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * Replace core login URLs generated by the site_url function.
	 *
	 * Hooked to the site_url filter.
	 *
	 * @param string      $url     The generated URL.
	 * @param string      $path    Requested relative path.
	 * @param string|null $scheme  URL scheme or null.
	 * @param int|null    $blog_id Optional multisite blog ID.
	 * @return string Filtered URL.
	 */
	public function site_url( $url, $path, $scheme, $blog_id ) {
		return $this->filter_wp_login_php( $url, $scheme, $blog_id, true );
	}

	/**
	 * Replace core login URLs generated by network_site_url.
	 *
	 * Hooked to the network_site_url filter.
	 *
	 * @param string      $url    The generated URL.
	 * @param string      $path   Requested relative path.
	 * @param string|null $scheme URL scheme or null.
	 * @return string Filtered URL.
	 */
	public function network_site_url( $url, $path, $scheme ) {
		$blog_id = null;
		if ( is_multisite() ) {
			if ( function_exists( 'get_main_site_id' ) ) {
				$blog_id = get_main_site_id();
			} elseif ( isset( $GLOBALS['current_site']->blog_id ) ) {
				$blog_id = $GLOBALS['current_site']->blog_id;
			}
		}
		return $this->filter_wp_login_php( $url, $scheme, $blog_id, true );
	}

	/**
	 * Rewrite login redirects while preserving external redirect destinations.
	 *
	 * Hooked to wp_redirect. The location is changed only for login-page contexts
	 * or redirects generated for logged-out visitors; external and unrelated locations
	 * remain unchanged.
	 *
	 * @param string $location Redirect destination.
	 * @param int    $status   HTTP redirect status.
	 * @return string Filtered redirect destination.
	 */
	public function wp_redirect( $location, $status ) {
		global $pagenow;

		if ( ! is_string( $location ) ) {
			return $location;
		}

		if ( strpos( $location, 'https://wordpress.com/wp-login.php' ) !== false ) {
			return $location;
		}

		// The location can come from the request, such as redirect_to in wp-comments-post.php. Outside
		// the login page itself, never turn it into the secret login URL for a logged-out visitor.
		if ( 'wp-login.php' !== $pagenow && ! is_user_logged_in() ) {
			return $location;
		}

		return $this->filter_wp_login_php( $location );
	}

	/**
	 * Replace only the wp-login.php path component while preserving the original
	 * WordPress URL origin, installation subdirectory, query arguments, and fragment.
	 *
	 * Preserving the source URL is important for domain-mapped multisite sites and
	 * integrations that derive the custom login path relative to site_url().
	 *
	 * @param string $url        Original WordPress login URL.
	 * @param string $login_slug Login path segment.
	 * @return string
	 */
	private function replace_login_endpoint( $url, $login_slug ) {
		$fragment = '';
		$hash_pos = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos + 1 );
			$url      = substr( $url, 0, $hash_pos );
		}

		$query = '';
		$query_pos = strpos( $url, '?' );
		if ( false !== $query_pos ) {
			$query = substr( $url, $query_pos + 1 );
			$url   = substr( $url, 0, $query_pos );
		}

		$url_parts = parse_url( $url );
		if ( ! is_array( $url_parts ) || empty( $url_parts['path'] ) ) {
			return $url;
		}

		$path = $url_parts['path'];
		if ( ! preg_match( '#(?:^|/)wp-login\.php$#i', $path ) ) {
			return $url;
		}

		$path_position = strrpos( $url, $path );
		$login_position = strripos( $path, 'wp-login.php' );
		if ( false === $path_position || false === $login_position ) {
			return $url;
		}

		$url_prefix  = substr( $url, 0, $path_position );
		$path_prefix = substr( $path, 0, $login_position );
		if ( '' === $path_prefix ) {
			$path_prefix = '/';
		}

		// WordPress can report HTTPS through a reverse proxy while an internal URL
		// still contains HTTP. Preserve the existing behavior of preferring HTTPS.
		if ( is_ssl() && isset( $url_parts['scheme'] ) && 'http' === strtolower( $url_parts['scheme'] ) ) {
			$url_prefix = preg_replace( '#^http:#i', 'https:', $url_prefix );
		}

		if ( get_option( 'permalink_structure' ) ) {
			$custom_path = $this->user_trailingslashit( $path_prefix . rawurlencode( $login_slug ) );
			$custom_url  = $url_prefix . $custom_path;

			if ( '' !== $query ) {
				$custom_url .= '?' . $query;
			}
		} else {
			$base_path = '' === $path_prefix ? '/' : trailingslashit( $path_prefix );
			$custom_url = $url_prefix . $base_path;

			$custom_url .= '?' . ( '' !== $query ? $query . '&' : '' ) . rawurlencode( $login_slug );
		}

		if ( '' !== $fragment ) {
			$custom_url .= '#' . $fragment;
		}

		return wp_sanitize_redirect( $custom_url );
	}

	/**
	 * Replace wp-login.php URLs from trusted WordPress URL sources.
	 *
	 * Hooked to site_url and network_site_url callbacks. The method validates the
	 * local origin, excludes post-password and Gravity Forms paths, and replaces only
	 * a wp-login.php path component while preserving query and fragment values.
	 *
	 * @param string      $url                   Original URL.
	 * @param string|null $scheme                Optional URL scheme.
	 * @param int|null    $blog_id               Optional multisite blog ID.
	 * @param bool        $trusted_wordpress_url Whether the URL came from core URL functions.
	 * @return string Filtered URL, or the original URL when it is external or excluded.
	 */
	public function filter_wp_login_php( $url, $scheme = null, $blog_id = null, $trusted_wordpress_url = false ) {
		global $pagenow;

		if ( ! $this->is_login_rewrite_enabled( $blog_id ) ) {
			return $url;
		}

		$origin_url = $url;

		if ( ! is_string( $url ) || ! $this->is_local_url( $url, $blog_id, $trusted_wordpress_url ) ) {
			return $url;
		}

		if ( strpos( $url, 'wp-login.php?action=postpass' ) !== false ) {
			return $url;
		}

		if ( is_multisite() && 'install.php' === $pagenow ) {
			return $url;
		}

		$url_parts = parse_url( $url );
		$url_path  = is_array( $url_parts ) && isset( $url_parts['path'] ) ? $url_parts['path'] : '';

		if ( preg_match( '#(?:^|/)wp-login\.php$#i', $url_path ) && ! $this->is_post_password_request() ) {
			$url = $this->replace_login_endpoint( $url, $this->new_login_slug( $blog_id ) );
		}

		$post_password = $this->get_post_parameter( 'post_password' );
		if ( is_string( $post_password ) ) {
			global $current_user;
			$current_login = isset( $current_user->user_login ) && is_string( $current_user->user_login )
				? $current_user->user_login
				: '';

			if ( ! is_user_logged_in() && '' !== $current_login && is_wp_error( wp_authenticate_username_password( null, $current_login, $post_password ) ) ) {
				return $origin_url;
			}
		}

		if ( ! is_user_logged_in() ) {
			if ( file_exists( WP_CONTENT_DIR . '/plugins/gravityforms/gravityforms.php' ) && null !== $this->get_get_parameter( 'gf_page' ) ) {
				return $origin_url;
			}
		}

		return $url;
	}

	/**
	 * Determine whether a logged-out visitor is requesting a protected admin page.
	 * Public AJAX, admin-post handlers, cron, and WP-CLI requests remain available.
	 *
	 * @return bool
	 */
	private function is_logged_out_admin_request() {
		global $pagenow;

		if (
			is_user_logged_in()
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| ( defined( 'DOING_CRON' ) && DOING_CRON )
			|| ( defined( 'DOING_AJAX' ) && DOING_AJAX )
			|| in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php' ), true )
		) {
			return false;
		}

		$is_admin_request = is_admin();

		$is_admin_request = apply_filters( 'playful_sparkle_hide_login_is_logged_out_admin_request', $is_admin_request );
		return (bool) $is_admin_request;
	}

	/**
	 * Replace the core login endpoint in the multisite welcome email.
	 *
	 * Hooked to the update_welcome_email filter after core expands BLOG_URL.
	 *
	 * @param mixed $value Welcome email content.
	 * @param int   $blog_id New site ID.
	 * @return mixed Original value when not a string, otherwise filtered text.
	 */
	public function welcome_email( $value, $blog_id ) {
		if ( ! is_string( $value ) || ! $this->is_login_rewrite_enabled( $blog_id ) ) {
			return $value;
		}

		$default_url = trailingslashit( get_blogaddress_by_id( $blog_id ) ) . 'wp-login.php';
		if ( false === strpos( $value, $default_url ) ) {
			return $value;
		}

		switch_to_blog( $blog_id );
		$login_url = $this->new_login_url();
		restore_current_blog();
		return str_replace( $default_url, $login_url, $value );
	}

	/**
	 * Return WordPress public and private query variables reserved for URL slugs.
	 *
	 * The list is cached on the plugin instance for request-local reuse.
	 *
	 * @return string[] Reserved query-variable names.
	 */
	public function forbidden_slugs() {
		if ( ! is_array( $this->cached_forbidden_slugs ) ) {
			$wp = new \WP;
			$this->cached_forbidden_slugs = array_merge( $wp->public_query_vars, $wp->private_query_vars );
		}
		return $this->cached_forbidden_slugs;
	}

	/**
	 * Register the plugin settings menu page.
	 *
	 * Hooked to admin_menu.
	 *
	 * @return void
	 */
	public function register_settings_menu_page() {
		$title = __( 'Playful Sparkle Hide Login', 'playful-sparkle-hide-login' );

		add_options_page(
			$title,
			$title,
			'manage_options',
			'playful-sparkle-hide-login-settings',
			array( $this, 'settings_page' )
		);
	}

	/**
	 * Render the plugin settings menu landing page.
	 *
	 * @return void
	 */
	public function settings_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Playful Sparkle Hide Login', 'playful-sparkle-hide-login' ); ?></h1>
			<p><?php esc_html_e( 'Configure your private login URL and decoy destination in the General Settings section.', 'playful-sparkle-hide-login' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-general.php#playful-sparkle-hide-login-settings' ) ); ?>"><?php esc_html_e( 'Open login settings', 'playful-sparkle-hide-login' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Filter login URLs and block forced reauthentication for logged-out admin requests.
	 *
	 * Hooked to the login_url filter. This preserves ordinary login URLs, blocks
	 * logged-out forced reauthentication through the decoy URL, and special-cases
	 * wp-admin/options.php redirects.
	 *
	 * @param string $login_url    Generated login URL.
	 * @param string $redirect     Redirect target.
	 * @param bool   $force_reauth Whether reauthentication is forced.
	 * @return string Filtered login URL.
	 */
	public function login_url( $login_url, $redirect, $force_reauth ) {
		if ( is_404() ) {
			return '#';
		}

		/*
		 * auth_redirect() for a logged-out visitor calls wp_login_url( $redirect, true ).
		 * Protected admin pages must not expose the private login slug through a direct
		 * wp-admin request. Public AJAX and admin-post handlers are intentionally excluded:
		 * they have their own nopriv actions and must not be blanket-blocked here. The
		 * wp_loaded() handler separately protects ordinary unauthenticated admin pages.
		 */
		if ( true === $force_reauth && $this->is_logged_out_admin_request() ) {
			wp_safe_redirect( $this->new_redirect_url() );
			die();
		}

		if ( $force_reauth === false ) {
			return $login_url;
		}

		if ( empty( $redirect ) || ! is_string( $redirect ) ) {
			return $login_url;
		}

		$redirect = explode( '?', $redirect );

		if ( $redirect[0] === admin_url( 'options.php' ) ) {
			$login_url = admin_url();
		}

		return $login_url;
	}

	/**
	 * Notices that can be dismissed through the dismiss_admin_notice AJAX action.
	 *
	 * @return string[]
	 */
	private static function dismissible_notices() {
		return array(
			self::DISMISSIBLE_NOTICE_WARNING_COMMENTS,
		);
	}

	/**
	 * Check the requested AJAX administration context and capability.
	 *
	 * @return bool
	 */
	public static function is_network_ajax_context() {
		// The nonce is verified by each caller before this context is used.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST['network'] ) && '1' === $_POST['network'];
	}

	public static function can_manage_ajax_context() {
		return self::is_network_ajax_context()
			? is_multisite() && current_user_can( 'manage_network_options' )
			: current_user_can( 'manage_options' );
	}

	/**
	 * Persist dismissal of an allowlisted plugin notice.
	 *
	 * Hooked to the wp_ajax_<action> action. Requires a valid nonce and
	 * manage_options capability, accepts only plugin-owned notice keys, and stores
	 * a site transient.
	 *
	 * @return void
	 */
	public function dismiss_admin_notice() {
		check_ajax_referer( self::NONCE_ACTION_DISMISS_ADMIN_NOTICE );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$option_name_input = $this->get_post_parameter( 'option_name' );
		if ( ! is_string( $option_name_input ) ) {
			wp_send_json_error( null, 400 );
		}

		$option_name = sanitize_key( $option_name_input );

		// Only the plugin's own notices can be dismissed: never let the request choose an arbitrary transient.
		if ( ! in_array( $option_name, self::dismissible_notices(), true ) ) {
			wp_send_json_error( null, 400 );
		}

		$dismissible_length_input = $this->get_post_parameter( 'dismissible_length' );
		if ( ! is_string( $dismissible_length_input ) ) {
			wp_send_json_error( null, 400 );
		}

		$dismissible_length = sanitize_key( $dismissible_length_input );
		$expiration         = 0;
		$stored_value       = 'forever';

		if ( 'forever' !== $dismissible_length ) {
			if ( ! preg_match( '/^[0-9]{1,4}$/D', $dismissible_length ) ) {
				wp_send_json_error( null, 400 );
			}

			$days = (int) $dismissible_length;
			if ( $days < 1 || $days > 3650 ) {
				wp_send_json_error( null, 400 );
			}

			$expiration   = $days * DAY_IN_SECONDS;
			$stored_value = time() + $expiration;
		}

		set_site_transient( $option_name, $stored_value, $expiration );
		wp_send_json_success();
	}

	/**
	 * Return a newly generated private login path to an authorized administrator.
	 *
	 * The generated value is not saved until the administrator submits the settings
	 * form, so an accidental click cannot silently change the live login URL.
	 *
	 * @return void
	 */
	public function ajax_generate_login_slug() {
		if ( ! check_ajax_referer( self::NONCE_ACTION_GENERATE_LOGIN_SLUG, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload this page and try again.', 'playful-sparkle-hide-login' ) ) );
		}

		if ( ! self::can_manage_ajax_context() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to generate a login URL.', 'playful-sparkle-hide-login' ) ) );
		}

		$redirect_slug = self::is_network_ajax_context()
			? $this->normalize_slug( $this->get_network_setting_option( self::OPTION_REDIRECT_SLUG, '404' ) )
			: $this->new_redirect_slug();
		$base_slug_input = $this->get_post_parameter( 'base_slug' );
		$base_slug       = is_string( $base_slug_input )
			? $this->normalize_slug( sanitize_text_field( $base_slug_input ) )
			: 'login';

		if ( '' === $redirect_slug ) {
			$redirect_slug = '404';
		}

		if ( '' === $base_slug || $this->is_reserved_slug( $base_slug ) || in_array( $base_slug, $this->forbidden_slugs(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid base path before generating a secure suffix.', 'playful-sparkle-hide-login' ) ) );
		}

		try {
			for ( $attempt = 0; $attempt < 5; $attempt++ ) {
				$generated_suffix = self::generate_secure_login_suffix();
				$generated_slug   = $base_slug . '-' . $generated_suffix;
				if ( $this->is_valid_login_slug( $generated_slug, $redirect_slug ) ) {
					wp_send_json_success( array( 'slug' => $generated_slug ) );
				}
			}
		} catch ( \Exception $exception ) {
			wp_send_json_error( array( 'message' => __( 'The secure random number generator is unavailable. No URL was generated.', 'playful-sparkle-hide-login' ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'A unique login URL could not be generated. Please try again.', 'playful-sparkle-hide-login' ) ) );
	}

	/**
	 * Enqueue the secure URL generator only on the relevant settings screens.
	 *
	 * @param string $hook Current admin screen hook.
	 * @return void
	 */
	public function admin_enqueue_scripts_settings( $hook ) {
		$is_network_settings = is_network_admin() && 'settings.php' === $hook;
		$is_site_settings    = ! is_network_admin() && 'options-general.php' === $hook;

		if ( ! $is_network_settings && ! $is_site_settings ) {
			return;
		}

		if ( $is_network_settings && ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		if ( $is_site_settings && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$script_path = PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'assets/js/settings.js';
		if ( ! file_exists( $script_path ) ) {
			return;
		}

		$style_path = PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'assets/css/settings.css';
		if ( file_exists( $style_path ) ) {
			wp_enqueue_style(
				'playful-sparkle-hide-login-settings',
				PLAYFUL_SPARKLE_HIDE_LOGIN_URL . 'assets/css/settings.css',
				array(),
				filemtime( $style_path )
			);
		}

		$handle = 'playful-sparkle-hide-login-settings';
		wp_enqueue_script(
			$handle,
			PLAYFUL_SPARKLE_HIDE_LOGIN_URL . 'assets/js/settings.js',
			array(),
			filemtime( $script_path ),
			true
		);

		wp_localize_script(
			$handle,
			'playfulSparkleHideLoginSettings',
			array(
				'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
				'network'             => $is_network_settings,
				'action'              => self::AJAX_ACTION_GENERATE_LOGIN_SLUG,
				'nonce'               => wp_create_nonce( self::NONCE_ACTION_GENERATE_LOGIN_SLUG ),
				'successText'         => __( 'New login suffix generated. Save the settings to apply it.', 'playful-sparkle-hide-login' ),
				'genericErrorText'    => __( 'The URL could not be generated. Please try again.', 'playful-sparkle-hide-login' ),
				'invalidResponseText' => __( 'The server returned an empty or invalid response. Reload this page and try again.', 'playful-sparkle-hide-login' ),
			)
		);
	}

	/**
	 * Enqueue dismissible-notice assets only on the Discussion settings screen.
	 *
	 * Hooked to admin_enqueue_scripts. The notice script and localized AJAX nonce
	 * are loaded only for users with manage_options when a dismissible notice is active.
	 *
	 * @param string $hook Current administration screen hook.
	 * @return void
	 */
	public function admin_enqueue_scripts_notifs( $hook ) {
		if ( 'options-discussion.php' !== $hook ) {
			return;
		}

		// The nonce is only useful to users who can dismiss the notice, and only while it is displayed.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$has_active_notice = false;
		foreach ( self::dismissible_notices() as $notice ) {
			if ( self::is_admin_notice_active( $notice ) ) {
				$has_active_notice = true;
				break;
			}
		}

		if ( ! $has_active_notice ) {
			return;
		}

		$script_path = PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'assets/js/functions.js';
		if ( ! file_exists( $script_path ) ) {
			return;
		}

		wp_enqueue_script(
			'playful-sparkle-hide-login-functions',
			PLAYFUL_SPARKLE_HIDE_LOGIN_URL . 'assets/js/functions.js',
			array(),
			filemtime( $script_path ),
			true
		);

		wp_localize_script(
			'playful-sparkle-hide-login-functions',
			'playfulSparkleHideLoginDismissibleNotice',
			array(
				'action'      => self::AJAX_ACTION_DISMISS_ADMIN_NOTICE,
				'nonce'       => wp_create_nonce( self::NONCE_ACTION_DISMISS_ADMIN_NOTICE ),
				'dismissText' => __( 'Dismiss this notice.', 'playful-sparkle-hide-login' ),
			)
		);
	}

	/**
	 * Render the warning for comment-login restrictions on the Discussion screen.
	 *
	 * Hooked to admin_notices. The warning is active unless its site transient
	 * has been dismissed by an administrator.
	 *
	 * @return void
	 */
	public function warning_options_discussion() {
		if ( ! self::is_admin_notice_active( self::DISMISSIBLE_NOTICE_WARNING_COMMENTS ) ) {
			return;
		}

		$current_screen = get_current_screen();
		if ( $current_screen && 'options-discussion' === $current_screen->id ) {
			?>
			<div class="playful-sparkle-hide-login-updates notice notice-warning is-dismissible" data-dismissible="<?php echo esc_attr( self::DISMISSIBLE_NOTICE_WARNING_COMMENTS . '_forever' ); ?>">
				<p><?php esc_html_e( 'Playful Sparkle Hide Login: if the “Users must be registered and logged in to comment” option is enabled, the login link in the comment form cannot be hidden.', 'playful-sparkle-hide-login' ); ?></p>
			</div>
			<?php
		}
	}

	/**
	 * Determine whether a dismissible administration notice should be shown.
	 *
	 * @param string $arg Notice transient key.
	 * @return bool
	 */
	public static function is_admin_notice_active( $arg ) {
		if ( ! is_string( $arg ) || '' === $arg ) {
			return false;
		}

		$db_record = get_site_transient( $arg );

		if ( 'forever' === $db_record ) {
			return false;
		}

		return ! is_numeric( $db_record ) || (int) $db_record < time();
	}

	/**
	 * Add a private-login Dashboard link to multisite site action links.
	 *
	 * Hooked to manage_sites_action_links.
	 *
	 * @param array<string, string> $actions  Existing action links.
	 * @param int                   $blog_id  Multisite blog ID.
	 * @param string                $blogname Blog name.
	 * @return array<string, string> Filtered action links.
	 */
	public function manage_sites_action_links( $actions, $blog_id, $blogname ) {
		if ( ! is_array( $actions ) || ! $this->is_login_rewrite_enabled( $blog_id ) ) {
			return $actions;
		}

		$actions['backend'] = sprintf(
				'<a href="%1$s" class="edit">%2$s</a>',
				esc_url( get_site_url( $blog_id, $this->new_login_slug( $blog_id ) ) ),
				esc_html__( 'Dashboard', 'playful-sparkle-hide-login' )
		);

		return $actions;
	}

	/**
	 * Block access to wp-signup.php and wp-activate.php on non-multisite installations.
	 * This runs on 'init' hook to ensure translations are loaded.
	 *
	 * The executing script is checked as well as the request path, because the path
	 * cannot be parsed for targets such as "///wp-signup.php" or very long query strings.
	 */
	public function init_block_access() {
		global $pagenow;

		$request      = $this->get_request_parts();
		$request_path = isset( $request['path'] ) && is_string( $request['path'] ) ? $request['path'] : '';
		$is_blocked   = in_array( $pagenow, array( 'wp-signup.php', 'wp-activate.php' ), true )
			|| (bool) preg_match( '#(?:^|/)wp-(?:signup|activate)\.php(?:/|$)#i', $request_path );

		$signup_enabled = apply_filters( 'playful_sparkle_hide_login_signup_enable', false );

		if ( ! is_multisite() && $is_blocked && false === $signup_enabled ) {
			wp_die( esc_html__( 'This feature is not enabled.', 'playful-sparkle-hide-login' ), '', array( 'response' => 403 ) );
		}

		// With "logged in users may register new sites", core's signup page prints a
		// login link to logged-out visitors, which would disclose the private URL.
		if ( is_multisite() && 'wp-signup.php' === $pagenow && 'blog' === get_site_option( 'registration' ) && ! is_user_logged_in() ) {
			wp_safe_redirect( $this->new_redirect_url() );
			exit;
		}
	}
}
