<?php

namespace PlayfulSparkle\HideLogin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On-demand administration diagnostics.
 *
 * Provides nonce-protected health, exposure and cache checks in both site and
 * network administration areas. The class uses the Plugin singleton for private
 * routes and performs bounded same-origin loopback requests rather than database
 * mutations or redirects.
 *
 * @package PlayfulSparkle\HideLogin
 */
class Diagnostics {

	use Singleton;

	const PAGE_SLUG = 'playful-sparkle-hide-login-diagnostics';
	const NONCE_HEALTH = 'playful_sparkle_hide_login_diagnostics_health';
	const NONCE_EXPOSURE = 'playful_sparkle_hide_login_diagnostics_exposure';
	const NONCE_CACHE = 'playful_sparkle_hide_login_diagnostics_cache';
	const ACTION_HEALTH = 'playful_sparkle_hide_login_diagnostics_health';
	const ACTION_EXPOSURE = 'playful_sparkle_hide_login_diagnostics_exposure';
	const ACTION_CACHE = 'playful_sparkle_hide_login_diagnostics_cache';

	/**
	 * Register diagnostics hooks.
	 *
	 * @return void
	 */
	protected function init() {
		add_action( 'admin_menu', array( $this, 'register_dashboard_page' ) );
		add_action( 'network_admin_menu', array( $this, 'register_network_dashboard_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_' . self::ACTION_HEALTH, array( $this, 'ajax_health' ) );
		add_action( 'wp_ajax_' . self::ACTION_EXPOSURE, array( $this, 'ajax_exposure' ) );
		add_action( 'wp_ajax_' . self::ACTION_CACHE, array( $this, 'ajax_cache' ) );
	}

	/**
	 * Register the separate Settings submenu.
	 *
	 * @return void
	 */
	public function register_dashboard_page() {
		add_submenu_page(
			'',
			__( 'Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login' ),
			__( 'Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the dashboard under Network Plugins.
	 *
	 * @return void
	 */
	public function register_network_dashboard_page() {
		add_submenu_page(
			'',
			__( 'Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login' ),
			__( 'Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login' ),
			'manage_network_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Return the effective private login URL for the current site.
	 *
	 * @return string
	 */
	private function private_login_url() {
		return Plugin::get_instance()->new_login_url();
	}

	/**
	 * Return the effective custom or homepage redirect URL.
	 *
	 * @return string
	 */
	private function decoy_url() {
		return Plugin::get_instance()->new_redirect_url();
	}

	/**
	 * Construct a raw WordPress core URL without passing through login URL filters.
	 *
	 * @param string $path Core-relative path.
	 * @return string
	 */
	private function raw_core_url( $path ) {
		$siteurl = get_option( 'siteurl' );
		if ( ! is_string( $siteurl ) || '' === $siteurl ) {
			$siteurl = site_url();
		}
		return self::build_raw_core_url( $siteurl, $path );
	}

	/**
	 * Build a raw core URL without a login URL filter.
	 *
	 * @param string $siteurl WordPress site URL.
	 * @param string $path Core-relative path.
	 * @return string
	 */
	public static function build_raw_core_url( $siteurl, $path ) {
		if ( ! is_string( $siteurl ) || '' === $siteurl ) {
			return '';
		}
		$path = '/' === substr( (string) $path, 0, 1 ) ? (string) $path : '/' . (string) $path;
		return rtrim( $siteurl, '/' ) . $path;
	}

	/**
	 * Verify diagnostic administrator authorization.
	 *
	 * @param string $nonce_action Nonce action.
	 * @return void
	 */
	private function authorize_ajax( $nonce_action ) {
		if ( ! check_ajax_referer( $nonce_action, 'nonce', false ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Your session has expired. Reload this page and try again.', 'playful-sparkle-hide-login' ) ),
				403
			);
		}

		if ( ! Plugin::can_manage_ajax_context() ) {
			wp_send_json_error(
				array( 'message' => __( 'You are not allowed to run diagnostics.', 'playful-sparkle-hide-login' ) ),
				403
			);
		}
	}

	/**
	 * Enqueue assets only on this dashboard.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only dashboard asset detection.
		$is_diagnostics_page = isset( $_GET['page'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only dashboard asset detection.
			&& is_string( $_GET['page'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only dashboard asset detection.
			&& self::PAGE_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) );
		$valid_hooks = array(
			'plugins_page_' . self::PAGE_SLUG,
			'toplevel_page_' . self::PAGE_SLUG,
			'admin_page_' . self::PAGE_SLUG,
		);
		if ( ! $is_diagnostics_page && ! in_array( $hook, $valid_hooks, true ) ) {
			return;
		}

		$allowed = is_network_admin()
			? current_user_can( 'manage_network_options' )
			: current_user_can( 'manage_options' );
		if ( ! $allowed ) {
			return;
		}

		$script_path = PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'assets/js/diagnostics.js';
		$style_path  = PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'assets/css/diagnostics.css';

		if ( file_exists( $style_path ) ) {
			wp_enqueue_style(
				'playful-sparkle-hide-login-diagnostics',
				PLAYFUL_SPARKLE_HIDE_LOGIN_URL . 'assets/css/diagnostics.css',
				array(),
				filemtime( $style_path )
			);
		}

		if ( ! file_exists( $script_path ) ) {
			return;
		}

		$handle = 'playful-sparkle-hide-login-diagnostics';
		wp_enqueue_script(
			$handle,
			PLAYFUL_SPARKLE_HIDE_LOGIN_URL . 'assets/js/diagnostics.js',
			array(),
			filemtime( $script_path ),
			true
		);

		wp_localize_script(
			$handle,
			'playfulSparkleHideLoginDiagnostics',
			array(
				'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
				'network'          => is_network_admin(),
				'healthAction'     => self::ACTION_HEALTH,
				'healthNonce'      => wp_create_nonce( self::NONCE_HEALTH ),
				'exposureAction'   => self::ACTION_EXPOSURE,
				'exposureNonce'    => wp_create_nonce( self::NONCE_EXPOSURE ),
				'cacheAction'      => self::ACTION_CACHE,
				'cacheNonce'       => wp_create_nonce( self::NONCE_CACHE ),
				'genericErrorText' => __( 'The diagnostic could not be completed. Try again.', 'playful-sparkle-hide-login' ),
				'invalidText'      => __( 'The server returned an invalid response.', 'playful-sparkle-hide-login' ),
				'cancelText'       => __( 'Scan cancelled.', 'playful-sparkle-hide-login' ),
				'emptyText'        => __( 'No references were found in the scanned content.', 'playful-sparkle-hide-login' ),
				'emptyTableText'   => __( 'No scan has been run.', 'playful-sparkle-hide-login' ),
				'inspectText'      => __( 'Inspect', 'playful-sparkle-hide-login' ),
				'healthCompleteText' => __( 'Health check complete.', 'playful-sparkle-hide-login' ),
				'cacheCompleteText' => __( 'Cache diagnostic complete.', 'playful-sparkle-hide-login' ),
				/* translators: %d: Number of potential references. */
				'findingCountText' => __( 'Potential references found: %d.', 'playful-sparkle-hide-login' ),
				'statusPassedText' => __( 'Passed', 'playful-sparkle-hide-login' ),
				'statusWarningText' => __( 'Warning', 'playful-sparkle-hide-login' ),
				'statusFailedText' => __( 'Failed', 'playful-sparkle-hide-login' ),
				'statusInconclusiveText' => __( 'Inconclusive', 'playful-sparkle-hide-login' ),
				'typePageText' => __( 'Page', 'playful-sparkle-hide-login' ),
				'typePostText' => __( 'Post', 'playful-sparkle-hide-login' ),
				'typeMenuText' => __( 'Menu', 'playful-sparkle-hide-login' ),
				'typeWidgetText' => __( 'Widget', 'playful-sparkle-hide-login' ),
				'typeRenderedText' => __( 'Rendered HTML', 'playful-sparkle-hide-login' ),
				'findingDefaultText' => __( 'Default endpoint', 'playful-sparkle-hide-login' ),
				'findingPrivateText' => __( 'Private URL reference', 'playful-sparkle-hide-login' ),
			)
		);
	}

	/**
	 * Render the diagnostics dashboard.
	 *
	 * @return void
	 */
	public function render_page() {
		$allowed = is_network_admin()
			? current_user_can( 'manage_network_options' )
			: current_user_can( 'manage_options' );
		if ( ! $allowed ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'playful-sparkle-hide-login' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.
		$requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'health';
		$allowed_tabs  = array( 'health', 'exposure', 'cache' );
		$tab           = in_array( $requested_tab, $allowed_tabs, true ) ? $requested_tab : 'health';
		$base_url      = is_network_admin()
			? network_admin_url( 'plugins.php?page=' . self::PAGE_SLUG )
			: admin_url( 'plugins.php?page=' . self::PAGE_SLUG );
		?>
		<div class="wrap playful-sparkle-hide-login-diagnostics">
			<h1><?php esc_html_e( 'Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login' ); ?></h1>
			<p><?php esc_html_e( 'Run on-demand diagnostic tools for login routing, public login URL exposure and cache configuration.', 'playful-sparkle-hide-login' ); ?></p>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Diagnostic categories', 'playful-sparkle-hide-login' ); ?>">
				<a class="nav-tab<?php echo 'health' === $tab ? ' nav-tab-active' : ''; ?>"<?php echo 'health' === $tab ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'tab', 'health', $base_url ) ); ?>"><?php esc_html_e( 'Login Route Health Check', 'playful-sparkle-hide-login' ); ?></a>
				<a class="nav-tab<?php echo 'exposure' === $tab ? ' nav-tab-active' : ''; ?>"<?php echo 'exposure' === $tab ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'tab', 'exposure', $base_url ) ); ?>"><?php esc_html_e( 'Login URL Exposure Scanner', 'playful-sparkle-hide-login' ); ?></a>
				<a class="nav-tab<?php echo 'cache' === $tab ? ' nav-tab-active' : ''; ?>"<?php echo 'cache' === $tab ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'tab', 'cache', $base_url ) ); ?>"><?php esc_html_e( 'Cache Diagnostics', 'playful-sparkle-hide-login' ); ?></a>
			</nav>

			<?php if ( 'health' === $tab ) : ?>
				<section class="pshl-diagnostic-panel" aria-labelledby="pshl-health-heading">
					<h2 id="pshl-health-heading"><?php esc_html_e( 'Login Route Health Check', 'playful-sparkle-hide-login' ); ?></h2>
					<p><?php esc_html_e( 'Checks the private login route, default login endpoint, administration endpoint, recovery URL, logout URL and redirect-loop safety.', 'playful-sparkle-hide-login' ); ?></p>
					<p>
						<button type="button" id="pshl-health-scan" class="button button-primary"><?php esc_html_e( 'Scan', 'playful-sparkle-hide-login' ); ?></button>
						<span id="pshl-health-spinner" class="spinner" style="float: none;" aria-hidden="true"></span>
					</p>
					<div class="pshl-status-notice"><div id="pshl-health-status" class="pshl-live-status" role="status" aria-live="polite"><p></p></div></div>
					<table class="widefat striped" id="pshl-health-results">
						<caption class="screen-reader-text"><?php esc_html_e( 'Login Route Health Check', 'playful-sparkle-hide-login' ); ?></caption>
						<thead><tr><th scope="col"><?php esc_html_e( 'Check', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Result', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Details', 'playful-sparkle-hide-login' ); ?></th></tr></thead>
						<tbody><tr><td colspan="4"><?php esc_html_e( 'No scan has been run.', 'playful-sparkle-hide-login' ); ?></td></tr></tbody>
					</table>
				</section>
			<?php endif; ?>

			<?php if ( 'exposure' === $tab ) : ?>
				<section class="pshl-diagnostic-panel" aria-labelledby="pshl-exposure-heading">
					<h2 id="pshl-exposure-heading"><?php esc_html_e( 'Login URL Exposure Scanner', 'playful-sparkle-hide-login' ); ?></h2>
					<p><?php esc_html_e( 'Searches public content, menus and active widgets for default or configured private login URL references.', 'playful-sparkle-hide-login' ); ?></p>
					<p>
						<label><input type="checkbox" id="pshl-exposure-rendered"> <?php esc_html_e( 'Inspect rendered homepage and a bounded sample of public URLs', 'playful-sparkle-hide-login' ); ?></label>
					</p>
					<p>
						<button type="button" id="pshl-exposure-scan" class="button button-primary"><?php esc_html_e( 'Scan', 'playful-sparkle-hide-login' ); ?></button>
						<button type="button" id="pshl-exposure-cancel" class="button button-secondary" hidden><?php esc_html_e( 'Cancel', 'playful-sparkle-hide-login' ); ?></button>
						<span id="pshl-exposure-spinner" class="spinner" style="float: none;" aria-hidden="true"></span>
					</p>
					<div class="pshl-status-notice"><div id="pshl-exposure-status" class="pshl-live-status" role="status" aria-live="polite"><p></p></div></div>
					<table class="widefat striped" id="pshl-exposure-results">
						<caption class="screen-reader-text"><?php esc_html_e( 'Login URL Exposure Scanner', 'playful-sparkle-hide-login' ); ?></caption>
						<thead><tr><th scope="col"><?php esc_html_e( 'Location', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Type', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Finding', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Details', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Action', 'playful-sparkle-hide-login' ); ?></th></tr></thead>
						<tbody><tr><td colspan="5"><?php esc_html_e( 'No scan has been run.', 'playful-sparkle-hide-login' ); ?></td></tr></tbody>
					</table>
				</section>
			<?php endif; ?>

			<?php if ( 'cache' === $tab ) : ?>
				<section class="pshl-diagnostic-panel" aria-labelledby="pshl-cache-heading">
					<h2 id="pshl-cache-heading"><?php esc_html_e( 'Cache Diagnostics', 'playful-sparkle-hide-login' ); ?></h2>
					<p><?php esc_html_e( 'Makes two bounded, unauthenticated requests to the private login endpoint and compares recognizable cache headers.', 'playful-sparkle-hide-login' ); ?></p>
					<p>
						<button type="button" id="pshl-cache-scan" class="button button-primary"><?php esc_html_e( 'Scan', 'playful-sparkle-hide-login' ); ?></button>
						<span id="pshl-cache-spinner" class="spinner" style="float: none;" aria-hidden="true"></span>
					</p>
					<div class="pshl-status-notice"><div id="pshl-cache-status" class="pshl-live-status" role="status" aria-live="polite"><p></p></div></div>
					<table class="widefat striped" id="pshl-cache-results">
						<caption class="screen-reader-text"><?php esc_html_e( 'Cache Diagnostics', 'playful-sparkle-hide-login' ); ?></caption>
						<thead><tr><th scope="col"><?php esc_html_e( 'Endpoint', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Indicator', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'playful-sparkle-hide-login' ); ?></th><th scope="col"><?php esc_html_e( 'Recommendation', 'playful-sparkle-hide-login' ); ?></th></tr></thead>
						<tbody><tr><td colspan="4"><?php esc_html_e( 'No scan has been run.', 'playful-sparkle-hide-login' ); ?></td></tr></tbody>
					</table>
				</section>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Validate a same-origin URL and reject credentials, fragments and external hosts.
	 *
	 * @param string $url URL to validate.
	 * @return bool
	 */
	public static function is_same_origin_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		$target = parse_url( $url );
		if ( ! is_array( $target ) ) {
			return false;
		}
		if ( isset( $target['user'] ) || isset( $target['pass'] ) || isset( $target['fragment'] ) ) {
			return false;
		}

		$scheme = isset( $target['scheme'] ) ? strtolower( $target['scheme'] ) : '';
		$host   = isset( $target['host'] ) ? strtolower( $target['host'] ) : '';
		$port   = isset( $target['port'] ) ? (int) $target['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( '' === $host || '' === $scheme || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( $port < 1 || $port > 65535 ) {
			return false;
		}

		$configured_urls = array(
			site_url(),
			home_url(),
			get_option( 'siteurl' ),
			get_option( 'home' ),
		);
		foreach ( $configured_urls as $configured_url ) {
			if ( ! is_string( $configured_url ) || '' === $configured_url ) {
				continue;
			}
			$origin = parse_url( $configured_url );
			if ( ! is_array( $origin ) || isset( $origin['user'] ) || isset( $origin['pass'] ) ) {
				continue;
			}
			$origin_scheme = isset( $origin['scheme'] ) ? strtolower( $origin['scheme'] ) : '';
			$origin_host = isset( $origin['host'] ) ? strtolower( rtrim( $origin['host'], '.' ) ) : '';
			$origin_port = isset( $origin['port'] )
				? (int) $origin['port']
				: ( 'https' === $origin_scheme ? 443 : 80 );
			if (
				$scheme === $origin_scheme
				&& $host === $origin_host
				&& $port === $origin_port
			) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Make a bounded same-origin HTTP request without redirects or cookies.
	 *
	 * @param string $url URL.
	 * @return array|\WP_Error
	 */
	private function request_url( $url ) {
		if ( ! self::is_same_origin_url( $url ) ) {
			return new \WP_Error( 'pshl_external_redirect', __( 'External redirects are not followed by diagnostics.', 'playful-sparkle-hide-login' ) );
		}

		return wp_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 1024 * 1024,
				'cookies'             => array(),
				'user-agent'          => 'Playful Sparkle Hide Login Diagnostics',
			)
		);
	}

	/**
	 * Get response status, headers and body from a request.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function inspect_request( $url ) {
		$response = $this->request_url( $url );
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'status'  => null,
				'headers' => array(),
				'body'    => '',
				'error'   => __( 'The local HTTP request could not be completed.', 'playful-sparkle-hide-login' ),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		return array(
			'ok'      => true,
			'status'  => $status,
			'headers' => wp_remote_retrieve_headers( $response ),
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'error'   => '',
		);
	}

	/**
	 * Return an inconclusive result when an aggregate diagnostic budget is exhausted.
	 *
	 * @param string $url URL.
	 * @param float  $started Request budget start timestamp.
	 * @param float  $budget Maximum seconds.
	 * @return array
	 */
	private function inspect_request_with_budget( $url, $started, $budget ) {
		if ( microtime( true ) - $started >= $budget ) {
			return array(
				'ok'      => false,
				'status'  => null,
				'headers' => array(),
				'body'    => '',
				'error'   => __( 'The diagnostic request time budget was exhausted.', 'playful-sparkle-hide-login' ),
			);
		}
		return $this->inspect_request( $url );
	}

	/**
	 * Detect login form markup conservatively.
	 *
	 * @param string $body Response body.
	 * @return bool
	 */
	private function has_login_form( $body ) {
		$body = strtolower( (string) $body );
		return false !== strpos( $body, 'id="loginform"' )
			|| false !== strpos( $body, 'name="log"' )
			|| false !== strpos( $body, 'wp-submit' );
	}

	/**
	 * Detect a redirect loop without following redirects.
	 *
	 * @param array $urls Ordered URLs.
	 * @return array
	 */
	public static function detect_redirect_loop( $urls ) {
		if ( ! is_array( $urls ) || count( $urls ) < 2 ) {
			return array( 'loop' => false, 'url' => '' );
		}

		/**
		 * Normalize a URL for redirect-loop comparison.
		 *
		 * @param mixed $url URL to normalize.
		 * @return string Normalized scheme, host, port, path and query, or empty.
		 */
		$normalize = static function ( $url ) {
			if ( ! is_string( $url ) ) {
				return '';
			}
			$url = parse_url( $url );
			if ( ! is_array( $url ) ) {
				return '';
			}
			unset( $url['fragment'] );
			$scheme = isset( $url['scheme'] ) ? strtolower( $url['scheme'] ) : '';
			$host   = isset( $url['host'] ) ? strtolower( $url['host'] ) : '';
			$port   = isset( $url['port'] ) ? ':' . (int) $url['port'] : '';
			$path   = isset( $url['path'] ) ? untrailingslashit( $url['path'] ) : '';
			$query  = isset( $url['query'] ) ? '?' . $url['query'] : '';
			return $scheme . '://' . $host . $port . $path . $query;
		};

		$private = isset( $urls[0] ) ? $normalize( $urls[0] ) : '';
		$default = isset( $urls[1] ) ? $normalize( $urls[1] ) : '';
		$decoy   = isset( $urls[2] ) ? $normalize( $urls[2] ) : '';

		if ( '' !== $private && '' !== $decoy && $private === $decoy ) {
			return array( 'loop' => true, 'url' => $private );
		}
		if ( '' !== $private && '' !== $default && $private === $default ) {
			return array( 'loop' => true, 'url' => $private );
		}
		if ( '' !== $default && '' !== $decoy && $default === $decoy ) {
			return array( 'loop' => true, 'url' => $default );
		}
		return array( 'loop' => false, 'url' => '' );
	}

	/**
	 * Run the login route health check.
	 *
	 * @return void
	 */
	public function ajax_health() {
		$this->authorize_ajax( self::NONCE_HEALTH );

		if ( ! Plugin::get_instance()->is_login_rewrite_enabled() ) {
			wp_send_json_success( array(
				'results' => array(
					$this->health_row(
						__( 'Login URL rewriting', 'playful-sparkle-hide-login' ),
						'Warning',
						__( 'Login URL rewriting is disabled for this site.', 'playful-sparkle-hide-login' ),
						__( 'Enable it in the login settings to check the private login route.', 'playful-sparkle-hide-login' )
					),
				),
			) );
			return;
		}

		$request_budget_start = microtime( true );
		$private_url = $this->private_login_url();
		$private     = $this->inspect_request_with_budget( $private_url, $request_budget_start, 16 );
		$default_url = $this->raw_core_url( '/wp-login.php' );
		$default     = $this->inspect_request_with_budget( $default_url, $request_budget_start, 16 );
		$admin_url   = admin_url();
		$admin       = $this->inspect_request_with_budget( $admin_url, $request_budget_start, 16 );
		$recover     = wp_lostpassword_url();
		$recover     = is_string( $recover ) ? $recover : site_url( '/wp-login.php?action=lostpassword' );
		$recovery    = $this->inspect_request_with_budget( $recover, $request_budget_start, 16 );
		$logout_url  = wp_logout_url( home_url( '/' ) );
		$results = array(
			$this->private_health_row( $private ),
			$this->default_health_row( $default ),
			$this->admin_health_row( $admin, $private_url, $admin_url ),
			$this->recovery_health_row( $recovery ),
			$this->logout_health_row( $logout_url ),
			$this->redirect_loop_health_row( $private_url, $default_url, $admin_url ),
		);

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Build the private-login endpoint health finding.
	 *
	 * @param array $response Inspected response.
	 * @return array
	 */
	private function private_health_row( $response ) {
		$location = isset( $response['headers']['location'] ) ? (string) $response['headers']['location'] : '';
		if ( ! $response['ok'] ) {
			return $this->health_row( __( 'Private login endpoint', 'playful-sparkle-hide-login' ), 'Inconclusive', __( 'The local request could not be completed.', 'playful-sparkle-hide-login' ), __( 'Local HTTP restrictions or hosting firewalls can prevent loopback requests.', 'playful-sparkle-hide-login' ) );
		}
		if ( $response['status'] >= 400 ) {
			/* translators: %d: HTTP status code returned by the private login endpoint. */
			return $this->health_row( __( 'Private login endpoint', 'playful-sparkle-hide-login' ), 'Failed', __( 'The private endpoint returned an error response.', 'playful-sparkle-hide-login' ), sprintf( __( 'HTTP status: %d', 'playful-sparkle-hide-login' ), $response['status'] ) );
		}
		if ( '' !== $location ) {
			return $this->health_row( __( 'Private login endpoint', 'playful-sparkle-hide-login' ), 'Warning', __( 'The private endpoint redirects before serving a login form.', 'playful-sparkle-hide-login' ), __( 'Unexpected redirects may indicate routing or security-rule conflicts.', 'playful-sparkle-hide-login' ) );
		}
		if ( $this->has_login_form( $response['body'] ) ) {
			/* translators: %d: HTTP status code returned by the private login endpoint. */
			return $this->health_row( __( 'Private login endpoint', 'playful-sparkle-hide-login' ), 'Passed', __( 'The private endpoint serves a login form.', 'playful-sparkle-hide-login' ), sprintf( __( 'HTTP status: %d', 'playful-sparkle-hide-login' ), $response['status'] ) );
		}
		/* translators: %d: HTTP status code returned by the private login endpoint. */
		return $this->health_row( __( 'Private login endpoint', 'playful-sparkle-hide-login' ), 'Warning', __( 'The response did not contain recognizable login-form markup.', 'playful-sparkle-hide-login' ), sprintf( __( 'HTTP status: %d', 'playful-sparkle-hide-login' ), $response['status'] ) );
	}

	/**
	 * Build the default-login endpoint health finding.
	 *
	 * @param array $response Inspected response.
	 * @return array
	 */
	private function default_health_row( $response ) {
		if ( ! $response['ok'] ) {
			return $this->health_row( __( 'Default login endpoint', 'playful-sparkle-hide-login' ), 'Inconclusive', __( 'The loopback request was unavailable.', 'playful-sparkle-hide-login' ), __( 'No conclusion was drawn from a request failure.', 'playful-sparkle-hide-login' ) );
		}

		$location = isset( $response['headers']['location'] ) ? (string) $response['headers']['location'] : '';
		if ( $this->has_login_form( $response['body'] ) ) {
			$status = 'Failed';
			$result = __( 'The default endpoint served a normal login form.', 'playful-sparkle-hide-login' );
		} elseif ( '' !== $location || 404 === $response['status'] || 403 === $response['status'] ) {
			$status = 'Passed';
			$result = __( 'The default endpoint was blocked or redirected according to the configured route.', 'playful-sparkle-hide-login' );
		} else {
			$status = 'Warning';
			$result = __( 'The default endpoint did not expose a login form, but its final routing was not conclusive.', 'playful-sparkle-hide-login' );
		}
		/* translators: %d: HTTP status code returned by the default login endpoint. */
		return $this->health_row( __( 'Default login endpoint', 'playful-sparkle-hide-login' ), $status, $result, sprintf( __( 'HTTP status: %d', 'playful-sparkle-hide-login' ), $response['status'] ) );
	}

	/**
	 * Build the administration endpoint health finding.
	 *
	 * @param array  $response Inspected response.
	 * @param string $private_url Private login URL.
	 * @param string $admin_url Administration URL.
	 * @return array
	 */
	private function admin_health_row( $response, $private_url, $admin_url ) {
		if ( ! $response['ok'] ) {
			return $this->health_row( __( 'Administration endpoint', 'playful-sparkle-hide-login' ), 'Inconclusive', __( 'The loopback request was unavailable.', 'playful-sparkle-hide-login' ), __( 'No conclusion was drawn from a request failure.', 'playful-sparkle-hide-login' ) );
		}

		$location = isset( $response['headers']['location'] ) ? (string) $response['headers']['location'] : '';
		if ( '' !== $location && self::redirect_exposes_private_url( $location, $private_url, $admin_url ) ) {
			$status = 'Failed';
			$result = __( 'The administration endpoint redirected to the private login URL.', 'playful-sparkle-hide-login' );
		} elseif ( '' !== $location && self::is_same_origin_url( $location ) ) {
			$status = 'Passed';
			$result = __( 'The administration endpoint redirected to a same-origin destination.', 'playful-sparkle-hide-login' );
		} elseif ( '' !== $location ) {
			$status = 'Failed';
			$result = __( 'The administration endpoint redirected outside the configured origin.', 'playful-sparkle-hide-login' );
		} else {
			$status = 'Warning';
			$result = __( 'No redirect was observed for the unauthenticated administration request.', 'playful-sparkle-hide-login' );
		}
		/* translators: %d: HTTP status code returned by the administration endpoint. */
		return $this->health_row( __( 'Administration endpoint', 'playful-sparkle-hide-login' ), $status, $result, sprintf( __( 'HTTP status: %d', 'playful-sparkle-hide-login' ), $response['status'] ) );
	}

	/**
	 * Build the password-recovery health finding.
	 *
	 * @param array $response Inspected response.
	 * @return array
	 */
	private function recovery_health_row( $response ) {
		if ( ! $response['ok'] ) {
			return $this->health_row( __( 'Password recovery', 'playful-sparkle-hide-login' ), 'Inconclusive', __( 'The recovery endpoint could not be requested.', 'playful-sparkle-hide-login' ), __( 'No password recovery action was submitted.', 'playful-sparkle-hide-login' ) );
		}
		$status = $response['status'] >= 400 ? 'Warning' : 'Passed';
		/* translators: %d: HTTP status code returned by the password-recovery endpoint. */
		return $this->health_row( __( 'Password recovery', 'playful-sparkle-hide-login' ), $status, __( 'The generated recovery GET endpoint was accessible or returned a site-level response.', 'playful-sparkle-hide-login' ), sprintf( __( 'HTTP status: %d', 'playful-sparkle-hide-login' ), $response['status'] ) );
	}

	/**
	 * Build the logout integration health finding.
	 *
	 * @param string $logout_url Generated logout URL.
	 * @return array
	 */
	private function logout_health_row( $logout_url ) {
		if ( self::is_same_origin_url( $logout_url ) ) {
			return $this->health_row( __( 'Logout integration', 'playful-sparkle-hide-login' ), 'Passed', __( 'A logout URL was generated without executing logout.', 'playful-sparkle-hide-login' ), __( 'The current administrator session was not invalidated.', 'playful-sparkle-hide-login' ) );
		}
		return $this->health_row( __( 'Logout integration', 'playful-sparkle-hide-login' ), 'Failed', __( 'The generated logout URL was outside the current site origin.', 'playful-sparkle-hide-login' ), __( 'External logout destinations are rejected.', 'playful-sparkle-hide-login' ) );
	}

	/**
	 * Build the redirect-loop health finding.
	 *
	 * @param string $private_url Private login URL.
	 * @param string $default_url Default login URL.
	 * @param string $admin_url Administration URL.
	 * @return array
	 */
	private function redirect_loop_health_row( $private_url, $default_url, $admin_url ) {
		$loop = self::detect_redirect_loop( array( $private_url, $default_url, $this->decoy_url(), $admin_url, home_url( '/' ) ) );
		if ( $loop['loop'] ) {
			/* translators: %s: URL that repeated during redirect-loop detection. */
			$route_detail = sprintf( __( 'Repeated route: %s', 'playful-sparkle-hide-login' ), esc_url_raw( $loop['url'] ) );
		} else {
			$route_detail = __( 'Intentional homepage or decoy repetitions are not treated as loops. Redirect depth is limited and external hosts are not followed.', 'playful-sparkle-hide-login' );
		}
		return $this->health_row(
			__( 'Redirect-loop check', 'playful-sparkle-hide-login' ),
			$loop['loop'] ? 'Failed' : 'Passed',
			$loop['loop'] ? __( 'Repeated route values were detected.', 'playful-sparkle-hide-login' ) : __( 'No repeated private, decoy or login route was detected.', 'playful-sparkle-hide-login' ),
			$route_detail
		);
	}

	/**
	 * Check whether a redirect exposes the private login route.
	 *
	 * @param string $location Redirect location.
	 * @param string $private_url Private login URL.
	 * @param string $request_url URL that returned the redirect.
	 * @return bool
	 */
	public static function redirect_exposes_private_url( $location, $private_url, $request_url ) {
		$target = parse_url( \WP_Http::make_absolute_url( $location, $request_url ) );
		$private = parse_url( $private_url );
		if ( ! is_array( $target ) || ! is_array( $private ) || empty( $target['host'] ) || empty( $private['host'] ) || empty( $target['scheme'] ) || empty( $private['scheme'] ) ) {
			return false;
		}
		$target_scheme = strtolower( $target['scheme'] );
		$private_scheme = strtolower( $private['scheme'] );
		$target_port = isset( $target['port'] ) ? $target['port'] : ( 'https' === $target_scheme ? 443 : 80 );
		$private_port = isset( $private['port'] ) ? $private['port'] : ( 'https' === $private_scheme ? 443 : 80 );
		if ( $target_scheme !== $private_scheme || strtolower( $target['host'] ) !== strtolower( $private['host'] ) || $target_port !== $private_port ) {
			return false;
		}
		$target_path = isset( $target['path'] ) ? rtrim( rawurldecode( $target['path'] ), '/' ) : '';
		$private_path = isset( $private['path'] ) ? rtrim( rawurldecode( $private['path'] ), '/' ) : '';
		if ( $target_path !== $private_path ) {
			return false;
		}
		if ( empty( $private['query'] ) ) {
			return true;
		}
		$private_key = rawurldecode( explode( '=', $private['query'], 2 )[0] );
		$arguments = isset( $target['query'] ) ? explode( '&', $target['query'] ) : array();
		foreach ( $arguments as $argument ) {
			if ( rawurldecode( explode( '=', $argument, 2 )[0] ) === $private_key ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build a health result row.
	 *
	 * @param string $check Check name.
	 * @param string $status Status.
	 * @param string $result Result.
	 * @param string $details Details.
	 * @return array
	 */
	private function health_row( $check, $status, $result, $details ) {
		return array(
			'check'   => $check,
			'status'  => $status,
			'result'  => $result,
			'details' => $details,
		);
	}

	/**
	 * Detect login URL references in text.
	 *
	 * @param string $text Text.
	 * @param string $default_url Default URL.
	 * @param string $private_url Private URL.
	 * @return array
	 */
	public static function find_login_references( $text, $default_url = '', $private_url = '' ) {
		$text = (string) $text;
		$found = array();
		if ( false !== stripos( $text, 'wp-login.php' ) ) {
			$found[] = 'Default endpoint';
		}
		if ( '' !== $private_url ) {
			$term = self::private_reference_term( $private_url );
			if ( '' !== $term && false !== stripos( $text, $term ) ) {
				$found[] = 'Private URL reference';
			}
		}
		return array_unique( $found );
	}

	private static function private_reference_term( $url ) {
		$parts = parse_url( $url );
		$path = is_array( $parts ) && isset( $parts['path'] ) ? (string) $parts['path'] : '';
		if ( '' !== $path && ! empty( $parts['query'] ) ) {
			$path .= '?' . $parts['query'];
		}
		return $path;
	}

	/**
	 * Create a sanitized, short excerpt.
	 *
	 * @param string $text Text.
	 * @param string $needle Needle.
	 * @return string
	 */
	private function content_excerpt( $text, $needle ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = trim( (string) $text );
		$pos = '' !== $needle ? stripos( $text, $needle ) : false;
		if ( false === $pos ) {
			$pos = 0;
		}
		$start = max( 0, (int) $pos - 40 );
		$excerpt = substr( $text, $start, 160 );
		if ( $start > 0 ) {
			$excerpt = '…' . $excerpt;
		}
		if ( strlen( $text ) > $start + 160 ) {
			$excerpt .= '…';
		}
		return sanitize_text_field( $excerpt );
	}

	/**
	 * Run one batched exposure scanner stage.
	 *
	 * @return void
	 */
	public function ajax_exposure() {
		$this->authorize_ajax( self::NONCE_EXPOSURE );

		$request = $this->parse_exposure_request();
		$private_url = $this->private_login_url();
		$private_path = self::private_reference_term( $private_url );
		$findings = array();
		$inconclusive = array();
		$next_cursor = $request['cursor'];
		$stage = $request['stage'];
		$done = false;

		if ( 'posts' === $stage ) {
			$this->scan_exposure_posts( $request['cursor'], $request['batch'], $private_url, $private_path, $findings, $stage, $next_cursor );
		}
		if ( 'menus' === $stage ) {
			$this->scan_exposure_menus( $request['cursor'], $request['batch'], $private_url, $findings, $stage, $next_cursor );
		}
		if ( 'widgets' === $stage ) {
			$this->scan_exposure_widgets( $request['cursor'], $request['batch'], $private_url, $request['rendered'], $findings, $stage, $next_cursor );
		}
		if ( 'rendered' === $stage ) {
			$this->scan_exposure_rendered( $request['cursor'], $request['batch'], $private_url, $private_path, $findings, $inconclusive, $next_cursor, $done );
		}
		if ( 'complete' === $stage ) {
			$done = true;
		}

		wp_send_json_success(
			array(
				'done' => $done,
				'stage' => $stage,
				'cursor' => $done ? 0 : $next_cursor,
				'findings' => $findings,
				'inconclusive' => $inconclusive,
				'inspected' => $done ? count( $findings ) : null,
			)
		);
	}

	/**
	 * Parse and validate one exposure-scanner AJAX request.
	 *
	 * @return array<string, mixed>
	 */
	private function parse_exposure_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is verified by authorize_ajax() immediately before this block.
		$stage = isset( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : 'posts';
		$supported_stages = array( 'posts', 'menus', 'widgets', 'rendered', 'complete' );
		if ( ! in_array( $stage, $supported_stages, true ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Unsupported diagnostic stage.', 'playful-sparkle-hide-login' ) ),
				400
			);
		}
		// Cursor and batch values are read only after authorize_ajax() has verified the nonce and capability.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cursor_raw = isset( $_POST['cursor'] )
			? sanitize_text_field( wp_unslash( $_POST['cursor'] ) )
			: '0';
		if ( ! is_string( $cursor_raw ) || ! preg_match( '/^\d{1,10}$/', $cursor_raw ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid diagnostic cursor.', 'playful-sparkle-hide-login' ) ),
				400
			);
		}
		$cursor = (int) $cursor_raw;
		if ( $cursor > 2147483647 ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid diagnostic cursor.', 'playful-sparkle-hide-login' ) ),
				400
			);
		}
		$batch_raw = isset( $_POST['batch'] )
			? sanitize_text_field( wp_unslash( $_POST['batch'] ) )
			: '25';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_string( $batch_raw ) || ! preg_match( '/^\d{1,2}$/', $batch_raw ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid diagnostic batch size.', 'playful-sparkle-hide-login' ) ),
				400
			);
		}
		$batch = (int) $batch_raw;
		if ( $batch < 25 || $batch > 50 ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid diagnostic batch size.', 'playful-sparkle-hide-login' ) ),
				400
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is verified by authorize_ajax() immediately before this block.
		$rendered = isset( $_POST['rendered'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['rendered'] ) );
		return array(
			'stage' => $stage,
			'cursor' => $cursor,
			'batch' => $batch,
			'rendered' => $rendered,
		);
	}

	/**
	 * Scan published posts and pages for login endpoint references.
	 *
	 * @param int    $cursor Post-ID cursor.
	 * @param int    $batch Batch size.
	 * @param string $private_url Private login URL.
	 * @param string $private_path Private login path term.
	 * @param array  $findings Findings accumulator.
	 * @param string $stage Stage accumulator.
	 * @param int    $next_cursor Next cursor accumulator.
	 * @return void
	 */
	private function scan_exposure_posts( $cursor, $batch, $private_url, $private_path, &$findings, &$stage, &$next_cursor ) {
		$post_types = get_post_types( array( 'public' => true, 'exclude_from_search' => false ), 'names' );
		$post_types = array_values( array_diff( $post_types, array( 'attachment' ) ) );
		if ( empty( $post_types ) ) {
			$post_types = array( 'post', 'page' );
		}

		$search_terms = array( 'wp-login.php' );
		if ( '' !== $private_path ) {
			$search_terms[] = $private_path;
		}

		$matched_ids = array();
		foreach ( array_unique( $search_terms ) as $search_term ) {
			global $wpdb;
			$where_cursor = static function ( $where ) use ( $wpdb, $cursor ) {
				return $where . $wpdb->prepare(
					" AND {$wpdb->posts}.ID > %d",
					$cursor
				);
			};
			add_filter( 'posts_where', $where_cursor, 10, 1 );
			$ids = get_posts(
				array(
					'post_type' => $post_types,
					'post_status' => 'publish',
					'posts_per_page' => $batch,
					'paged' => 1,
					'orderby' => 'ID',
					'order' => 'ASC',
					's' => $search_term,
					'suppress_filters' => false,
					'no_found_rows' => true,
					'fields' => 'ids',
					'cache_results' => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			remove_filter( 'posts_where', $where_cursor, 10 );
			foreach ( (array) $ids as $post_id ) {
				$matched_ids[ (int) $post_id ] = (int) $post_id;
			}
		}

		ksort( $matched_ids, SORT_NUMERIC );
		$matched_ids = array_slice( array_values( $matched_ids ), 0, $batch );
		$rows = empty( $matched_ids ) ? array() : get_posts(
			array(
				'post_type' => $post_types,
				'post_status' => 'publish',
				'post__in' => $matched_ids,
				'posts_per_page' => $batch,
				'orderby' => 'ID',
				'order' => 'ASC',
				'no_found_rows' => true,
				'cache_results' => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( (array) $rows as $post ) {
			$next_cursor = max( $next_cursor, (int) $post->ID );
			$found = self::find_login_references( $post->post_content, site_url( '/wp-login.php' ), $private_url );
			foreach ( $found as $finding ) {
				$edit_link = get_edit_post_link( (int) $post->ID, 'raw' );
				$findings[] = array(
					'location' => sanitize_text_field( $post->post_title ),
					'type' => 'page' === $post->post_type ? 'Page' : 'Post',
					'finding' => $finding,
					'details' => $this->content_excerpt( $post->post_content, 'wp-login.php' === $finding ? 'wp-login.php' : $private_path ),
					'action' => is_string( $edit_link ) ? esc_url_raw( $edit_link ) : '',
				);
			}
		}

		if ( count( (array) $rows ) < $batch ) {
			$stage = 'menus';
			$next_cursor = 0;
		}
	}

	/**
	 * Scan navigation menu items for login endpoint references.
	 *
	 * @param int    $cursor Menu-term cursor.
	 * @param int    $batch Batch size.
	 * @param string $private_url Private login URL.
	 * @param array  $findings Findings accumulator.
	 * @param string $stage Stage accumulator.
	 * @param int    $next_cursor Next cursor accumulator.
	 * @return void
	 */
	private function scan_exposure_menus( $cursor, $batch, $private_url, &$findings, &$stage, &$next_cursor ) {
		$menus = wp_get_nav_menus( array( 'orderby' => 'term_id', 'hide_empty' => false ) );
		$menu_count = 0;
		foreach ( (array) $menus as $menu ) {
			if ( (int) $menu->term_id <= $cursor ) {
				continue;
			}
			if ( $menu_count >= $batch ) {
				break;
			}
			$menu_count++;
			$next_cursor = (int) $menu->term_id;
			$items = wp_get_nav_menu_items( (int) $menu->term_id );
			foreach ( (array) $items as $item ) {
				$found = self::find_login_references( $item->url, site_url( '/wp-login.php' ), $private_url );
				foreach ( $found as $finding ) {
					$edit_link = get_edit_term_link( (int) $menu->term_id, 'nav_menu' );
					$findings[] = array(
						'location' => sanitize_text_field( $menu->name . ' — ' . $item->title ),
						'type' => 'Menu',
						'finding' => $finding,
						'details' => __( 'A navigation menu item URL contains a login endpoint reference.', 'playful-sparkle-hide-login' ),
						'action' => is_string( $edit_link ) ? esc_url_raw( $edit_link ) : '',
					);
				}
			}
		}
		if ( $menu_count < $batch ) {
			$stage = 'widgets';
			$next_cursor = 0;
		}
	}

	/**
	 * Scan active widget configurations for login endpoint references.
	 *
	 * @param int    $cursor Widget offset.
	 * @param int    $batch Batch size.
	 * @param string $private_url Private login URL.
	 * @param bool   $rendered Whether rendered-page scanning was requested.
	 * @param array  $findings Findings accumulator.
	 * @param string $stage Stage accumulator.
	 * @param int    $next_cursor Next cursor accumulator.
	 * @return void
	 */
	private function scan_exposure_widgets( $cursor, $batch, $private_url, $rendered, &$findings, &$stage, &$next_cursor ) {
		$sidebars = get_option( 'sidebars_widgets', array() );
		$rows = array();
		foreach ( (array) $sidebars as $sidebar_id => $widget_ids ) {
			if ( 'wp_inactive_widgets' === $sidebar_id || ! is_array( $widget_ids ) ) {
				continue;
			}
			foreach ( $widget_ids as $widget_id ) {
				$rows[] = array( 'sidebar' => $sidebar_id, 'id' => $widget_id );
			}
		}

		$widget_offset = $cursor;
		$slice = array_slice( $rows, $widget_offset, $batch );
		foreach ( $slice as $row ) {
			$next_cursor++;
			$instance_text = $this->get_widget_exposure_text( $row['id'] );
			$found = self::find_login_references( $instance_text, site_url( '/wp-login.php' ), $private_url );
			foreach ( $found as $finding ) {
				$findings[] = array(
					'location' => sanitize_text_field( $row['sidebar'] . ' — ' . $row['id'] ),
					'type' => 'Widget',
					'finding' => $finding,
					'details' => __( 'An active widget configuration contains a login endpoint reference.', 'playful-sparkle-hide-login' ),
					'action' => esc_url_raw( admin_url( 'widgets.php' ) ),
				);
			}
		}
		if ( $widget_offset + count( $slice ) >= count( $rows ) ) {
			$stage = $rendered ? 'rendered' : 'complete';
			$next_cursor = 0;
		}
	}

	/**
	 * Return searchable text from a supported active widget.
	 *
	 * @param string $widget_id Widget identifier.
	 * @return string
	 */
	private function get_widget_exposure_text( $widget_id ) {
		$instance_text = '';
		if ( preg_match( '/^text-(\d+)$/', $widget_id, $matches ) ) {
			$instances = get_option( 'widget_text', array() );
			if ( isset( $instances[ (int) $matches[1] ]['text'] ) ) {
				$instance_text = (string) $instances[ (int) $matches[1] ]['text'];
			}
		} elseif ( preg_match( '/^custom_html-(\d+)$/', $widget_id, $matches ) ) {
			$instances = get_option( 'widget_custom_html', array() );
			if ( isset( $instances[ (int) $matches[1] ]['content'] ) ) {
				$instance_text = (string) $instances[ (int) $matches[1] ]['content'];
			}
		} elseif ( preg_match( '/^nav_menu-(\d+)$/', $widget_id, $matches ) ) {
			$instances = get_option( 'widget_nav_menu', array() );
			if ( isset( $instances[ (int) $matches[1] ] ) ) {
				$instance_text = isset( $instances[ (int) $matches[1] ]['title'] ) ? (string) $instances[ (int) $matches[1] ]['title'] : '';
				if ( isset( $instances[ (int) $matches[1] ]['nav_menu'] ) ) {
					$instance_text .= ' ' . (string) $instances[ (int) $matches[1] ]['nav_menu'];
				}
			}
		} elseif ( preg_match( '/^block-(\d+)$/', $widget_id, $matches ) ) {
			$instances = get_option( 'widget_block', array() );
			if ( isset( $instances[ (int) $matches[1] ] ) ) {
				$instance_text = is_array( $instances[ (int) $matches[1] ] )
					? wp_json_encode( $instances[ (int) $matches[1] ] )
					: (string) $instances[ (int) $matches[1] ];
			}
		}
		return $instance_text;
	}

	/**
	 * Inspect a bounded sample of rendered public pages.
	 *
	 * @param int    $cursor Rendered-page offset.
	 * @param int    $batch Batch size.
	 * @param string $private_url Private login URL.
	 * @param string $private_path Private login path term.
	 * @param array  $findings Findings accumulator.
	 * @param array  $inconclusive Inconclusive findings accumulator.
	 * @param int    $next_cursor Next cursor accumulator.
	 * @param bool   $done Completion accumulator.
	 * @return void
	 */
	private function scan_exposure_rendered( $cursor, $batch, $private_url, $private_path, &$findings, &$inconclusive, &$next_cursor, &$done ) {
		$urls = array( home_url( '/' ) );
		$post_urls = get_posts(
			array(
				'post_type' => get_post_types( array( 'public' => true ), 'names' ),
				'post_status' => 'publish',
				'posts_per_page' => 24,
				'orderby' => 'ID',
				'order' => 'ASC',
				'no_found_rows' => true,
				'cache_results' => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $post_urls as $post ) {
			if ( ! empty( $post->post_password ) ) {
				continue;
			}
			$url = get_permalink( $post );
			if ( is_string( $url ) ) {
				$urls[] = $url;
			}
		}
		$urls = array_slice( array_unique( $urls ), 0, 25 );
		$offset = $cursor;
		$render_batch = min( 4, $batch );
		$sample = array_slice( $urls, $offset, $render_batch );
		$elapsed_start = microtime( true );
		$processed_urls = 0;

		foreach ( $sample as $url ) {
			if ( microtime( true ) - $elapsed_start >= 12 ) {
				$next_cursor = $offset + $processed_urls;
				$inconclusive[] = array(
					'location' => sanitize_text_field( $url ),
					'details' => __( 'The aggregate diagnostic request time budget was reached.', 'playful-sparkle-hide-login' ),
				);
				break;
			}
			if ( ! self::is_same_origin_url( $url ) ) {
				$processed_urls++;
				$next_cursor = $offset + $processed_urls;
				continue;
			}
			$response = $this->inspect_request( $url );
			if ( ! $response['ok'] ) {
				$inconclusive[] = array(
					'location' => sanitize_text_field( $url ),
					'details' => __( 'The local rendered page request timed out or could not be completed.', 'playful-sparkle-hide-login' ),
				);
				$processed_urls++;
				$next_cursor = $offset + $processed_urls;
				continue;
			}
			$found = self::find_login_references( $response['body'], site_url( '/wp-login.php' ), $private_url );
			foreach ( $found as $finding ) {
				$findings[] = array(
					'location' => sanitize_text_field( $url ),
					'type' => 'Rendered HTML',
					'finding' => $finding,
					'details' => $this->content_excerpt( $response['body'], 'wp-login.php' === $finding ? 'wp-login.php' : $private_path ),
					'action' => esc_url_raw( $url ),
				);
			}
			$processed_urls++;
			$next_cursor = $offset + $processed_urls;
		}
		if ( $offset + $processed_urls >= count( $urls ) ) {
			$done = true;
		}
	}

	/**
	 * Return recognizable active cache plugin names.
	 *
	 * @return array
	 */
	public function detected_cache_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$plugins = array();
		$map = array(
			'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
			'wp-rocket/wp-rocket.php'             => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'   => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'         => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
		);
		foreach ( $map as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$plugins[] = $name;
			}
		}
		return $plugins;
	}

	/**
	 * Normalize a WordPress header list for comparisons.
	 *
	 * @param mixed $headers Headers.
	 * @return array
	 */
	public static function normalize_cache_headers( $headers ) {
		$normalized = array();
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		}
		foreach ( (array) $headers as $name => $value ) {
			$normalized[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
		return $normalized;
	}

	/**
	 * Evaluate cache headers for obvious risks and HIT indicators.
	 *
	 * @param array $first First response headers.
	 * @param array $second Second response headers.
	 * @return array
	 */
	public static function evaluate_cache_headers( $first, $second = array() ) {
		$first = self::normalize_cache_headers( $first );
		$second = self::normalize_cache_headers( $second );
		$rows = array();

		foreach ( array( 'x-cache', 'x-litespeed-cache', 'cf-cache-status', 'server-timing' ) as $header ) {
			$value = isset( $first[ $header ] ) ? $first[ $header ] : '';
			if ( '' === $value && isset( $second[ $header ] ) ) {
				$value = $second[ $header ];
			}
			if ( '' === $value ) {
				continue;
			}
			$lower = strtolower( $value );
			if ( false !== strpos( $lower, 'hit' ) ) {
				$rows[] = array(
					'indicator' => strtoupper( $header ) . ': ' . $value,
					'status'    => 'Failed',
					'recommendation' => __( 'The private login endpoint appears to return cache HIT data. Exclude this endpoint from page caching and CDNs.', 'playful-sparkle-hide-login' ),
				);
			} else {
				$rows[] = array(
					'indicator' => strtoupper( $header ) . ': ' . $value,
					'status'    => 'Warning',
					'recommendation' => __( 'Verify that this cache status does not allow public caching of authentication responses.', 'playful-sparkle-hide-login' ),
				);
			}
		}

		$age = isset( $first['age'] ) ? (int) $first['age'] : ( isset( $second['age'] ) ? (int) $second['age'] : 0 );
		if ( $age > 0 ) {
			$rows[] = array(
				'indicator' => 'Age: ' . (string) $age,
				'status' => 'Warning',
				'recommendation' => __( 'A positive Age header suggests cached content; compare this result with the cache plugin and hosting configuration.', 'playful-sparkle-hide-login' ),
			);
		}

		$cache_control = isset( $first['cache-control'] ) ? $first['cache-control'] : '';
		$second_control = isset( $second['cache-control'] ) ? $second['cache-control'] : '';
		if ( '' === $cache_control && '' === $second_control ) {
			$rows[] = array(
				'indicator' => __( 'Cache-Control is missing', 'playful-sparkle-hide-login' ),
				'status' => 'Warning',
				'recommendation' => __( 'Missing cache headers do not prove uncached behaviour. Add a no-store policy for the private login route if supported by your cache layer.', 'playful-sparkle-hide-login' ),
			);
		} else {
			$control = strtolower( $cache_control . ' ' . $second_control );
			if ( false !== strpos( $control, 'public' ) || false !== strpos( $control, 's-maxage' ) ) {
				$rows[] = array(
					'indicator' => 'Cache-Control: ' . sanitize_text_field( $cache_control ),
					'status' => 'Failed',
					'recommendation' => __( 'Publicly cacheable directives may permit authentication responses to be cached. Exclude the private login endpoint.', 'playful-sparkle-hide-login' ),
				);
			} elseif ( false !== strpos( $control, 'no-store' ) ) {
				$rows[] = array(
					'indicator' => 'Cache-Control: ' . sanitize_text_field( $cache_control ),
					'status' => 'Passed',
					'recommendation' => __( 'The response requests no storage. Keep the private login route excluded as a defense in depth.', 'playful-sparkle-hide-login' ),
				);
			} else {
				$rows[] = array(
					'indicator' => 'Cache-Control: ' . sanitize_text_field( $cache_control ),
					'status' => 'Warning',
					'recommendation' => __( 'The directives do not clearly allow or forbid caching. Review the cache plugin, proxy and CDN rules.', 'playful-sparkle-hide-login' ),
				);
			}
		}

		$vary = isset( $first['vary'] ) ? $first['vary'] : '';
		if ( '' !== $vary ) {
			$rows[] = array(
				'indicator' => 'Vary: ' . sanitize_text_field( $vary ),
				'status' => 'Warning',
				'recommendation' => __( 'Vary varies cached variants, but it does not by itself prevent caching of authentication responses.', 'playful-sparkle-hide-login' ),
			);
		}

		if ( isset( $first['pragma'] ) && false !== stripos( $first['pragma'], 'no-cache' ) ) {
			$rows[] = array(
				'indicator' => 'Pragma: ' . sanitize_text_field( $first['pragma'] ),
				'status' => 'Passed',
				'recommendation' => __( 'A no-cache pragma was observed. Verify it is also enforced by intermediaries.', 'playful-sparkle-hide-login' ),
			);
		}

		if ( isset( $first['etag'] ) ) {
			$rows[] = array(
				'indicator' => 'ETag: present',
				'status' => 'Warning',
				'recommendation' => __( 'Entity tags indicate cache validation may occur. Exclude login routes from public caches.', 'playful-sparkle-hide-login' ),
			);
		}

		if ( isset( $first['expires'] ) && '' !== $first['expires'] ) {
			$expires = sanitize_text_field( $first['expires'] );
			$expires_timestamp = strtotime( $expires );
			if ( false !== $expires_timestamp && $expires_timestamp <= time() ) {
				$rows[] = array(
					'indicator' => 'Expires: ' . $expires,
					'status' => 'Passed',
					'recommendation' => __( 'The Expires date is already in the past, which normally marks the response as stale rather than fresh.', 'playful-sparkle-hide-login' ),
				);
			} elseif ( false !== $expires_timestamp ) {
				$rows[] = array(
					'indicator' => 'Expires: ' . $expires,
					'status' => 'Warning',
					'recommendation' => __( 'The Expires date is in the future. Verify that this authentication endpoint is excluded from cache freshness rules.', 'playful-sparkle-hide-login' ),
				);
			} else {
				$rows[] = array(
					'indicator' => 'Expires: ' . $expires,
					'status' => 'Inconclusive',
					'recommendation' => __( 'The Expires value could not be parsed as a valid HTTP date.', 'playful-sparkle-hide-login' ),
				);
			}
		}

		if ( $cache_control !== $second_control && '' !== $second_control ) {
			$rows[] = array(
				'indicator' => __( 'Inconsistent Cache-Control between requests', 'playful-sparkle-hide-login' ),
				'status' => 'Warning',
				'recommendation' => __( 'Two bounded requests produced different cache-control values. Investigate proxy or cache-layer behavior.', 'playful-sparkle-hide-login' ),
			);
		}

		return $rows;
	}

	/**
	 * Run cache diagnostics.
	 *
	 * @return void
	 */
	public function ajax_cache() {
		$this->authorize_ajax( self::NONCE_CACHE );

		$private_url = $this->private_login_url();
		$request_budget_start = microtime( true );
		$first = $this->inspect_request_with_budget( $private_url, $request_budget_start, 10 );
		$second = $this->inspect_request_with_budget( $private_url, $request_budget_start, 10 );

		if ( ! $first['ok'] || ! $second['ok'] ) {
			wp_send_json_success(
				array(
					'results' => array(
						array(
							'endpoint' => esc_url_raw( $private_url ),
							'indicator' => __( 'Loopback request unavailable', 'playful-sparkle-hide-login' ),
							'status' => 'Inconclusive',
							'recommendation' => __( 'The local HTTP request could not be completed. Hosting firewalls or WordPress HTTP restrictions may block loopback tests.', 'playful-sparkle-hide-login' ),
						),
					),
				)
			);
		}

		$rows = self::evaluate_cache_headers( $first['headers'], $second['headers'] );
		$plugins = $this->detected_cache_plugins();
		if ( ! empty( $plugins ) ) {
			$rows[] = array(
				'indicator' => __( 'Detected cache software: ', 'playful-sparkle-hide-login' ) . implode( ', ', $plugins ),
				'status' => 'Warning',
				'recommendation' => __( 'Detection does not prove that the private endpoint is cached. Exclude its exact path and POST authentication requests in the cache plugin, CDN and reverse proxy.', 'playful-sparkle-hide-login' ),
			);
		} else {
			$rows[] = array(
				'indicator' => __( 'No recognized active cache plugin detected', 'playful-sparkle-hide-login' ),
				'status' => 'Inconclusive',
				'recommendation' => __( 'No recognized WordPress cache plugin is active. This result does not indicate caching; it only means server, reverse-proxy or CDN settings must be checked separately.', 'playful-sparkle-hide-login' ),
			);
		}

		$results = array();
		foreach ( $rows as $row ) {
			$results[] = array(
				'endpoint' => esc_url_raw( $private_url ),
				'indicator' => $row['indicator'],
				'status' => $row['status'],
				'recommendation' => $row['recommendation'],
			);
		}
		wp_send_json_success( array( 'results' => $results ) );
	}
}
