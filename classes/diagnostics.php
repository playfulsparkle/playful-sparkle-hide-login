<?php

namespace PlayfulSparkle\HideLogin;

// Exit if accessed directly.
if (!defined('ABSPATH')) {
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
class Diagnostics
{

	use Singleton;

	const PAGE_SLUG = 'playful-sparkle-hide-login-diagnostics';

	const NONCE_HEALTH = 'playful_sparkle_hide_login_diagnostics_health';

	const NONCE_EXPOSURE = 'playful_sparkle_hide_login_diagnostics_exposure';

	const NONCE_CACHE = 'playful_sparkle_hide_login_diagnostics_cache';

	const ACTION_HEALTH = 'playful_sparkle_hide_login_diagnostics_health';

	const ACTION_EXPOSURE = 'playful_sparkle_hide_login_diagnostics_exposure';

	const ACTION_CACHE = 'playful_sparkle_hide_login_diagnostics_cache';

	const POSTS_PER_BATCH = 25;

	/**
	 * Register diagnostics hooks.
	 *
	 * @return void
	 */
	protected function init()
	{
		add_action('admin_menu', array($this, 'register_dashboard_page'));
		add_action('network_admin_menu', array($this, 'register_network_dashboard_page'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
		add_action('wp_ajax_' . self::ACTION_HEALTH, array($this, 'ajax_health'));
		add_action('wp_ajax_' . self::ACTION_EXPOSURE, array($this, 'ajax_exposure'));
		add_action('wp_ajax_' . self::ACTION_CACHE, array($this, 'ajax_cache'));
	}

	/**
	 * Register the separate Settings submenu.
	 *
	 * @return void
	 */
	public function register_dashboard_page()
	{
		add_submenu_page(
			'',
			__('Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login'),
			__('Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login'),
			'manage_options',
			self::PAGE_SLUG,
			array($this, 'render_page')
		);
	}

	/**
	 * Register the dashboard under Network Plugins.
	 *
	 * @return void
	 */
	public function register_network_dashboard_page()
	{
		add_submenu_page(
			'',
			__('Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login'),
			__('Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login'),
			'manage_network_options',
			self::PAGE_SLUG,
			array($this, 'render_page')
		);
	}

	/**
	 * Return the effective private login URL for the current site.
	 *
	 * @return string
	 */
	private function private_login_url()
	{
		return Plugin::get_instance()->new_login_url();
	}

	/**
	 * Return the effective custom or homepage redirect URL.
	 *
	 * @return string
	 */
	private function decoy_url()
	{
		return Plugin::get_instance()->new_redirect_url();
	}

	/**
	 * Construct a raw WordPress core URL without passing through login URL filters.
	 *
	 * @param string $path Core-relative path.
	 * @return string
	 */
	private function raw_core_url($path)
	{
		$siteurl = get_option('siteurl');

		if (!is_string($siteurl) || '' === $siteurl) {
			$siteurl = site_url();
		}

		return self::build_raw_core_url($siteurl, $path);
	}

	/**
	 * Build a raw core URL without a login URL filter.
	 *
	 * @param string $siteurl WordPress site URL.
	 * @param string $path Core-relative path.
	 * @return string
	 */
	public static function build_raw_core_url($siteurl, $path)
	{
		if (!is_string($siteurl) || '' === $siteurl) {
			return '';
		}

		$path = '/' === substr((string) $path, 0, 1) ? (string) $path : '/' . (string) $path;

		return rtrim($siteurl, '/') . $path;
	}

	/**
	 * Verify diagnostic administrator authorization.
	 *
	 * @param string $nonce_action Nonce action.
	 * @return void
	 */
	private function authorize_ajax($nonce_action)
	{
		if (!check_ajax_referer($nonce_action, 'nonce', false)) {
			wp_send_json_error(
				array('message' => __('Your session has expired. Reload this page and try again.', 'playful-sparkle-hide-login')),
				403
			);
		}

		if (!Plugin::can_manage_ajax_context()) {
			wp_send_json_error(
				array('message' => __('You are not allowed to run diagnostics.', 'playful-sparkle-hide-login')),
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
	public function enqueue_assets($hook)
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only dashboard asset detection.
		$is_diagnostics_page = isset($_GET['page'])
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only dashboard asset detection.
			&& is_string($_GET['page'])
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only dashboard asset detection.
			&& self::PAGE_SLUG === sanitize_key(wp_unslash($_GET['page']));

		$valid_hooks = array(
			'plugins_page_' . self::PAGE_SLUG,
			'toplevel_page_' . self::PAGE_SLUG,
			'admin_page_' . self::PAGE_SLUG,
		);

		if (!$is_diagnostics_page && !in_array($hook, $valid_hooks, true)) {
			return;
		}

		$allowed = is_network_admin()
			? current_user_can('manage_network_options')
			: current_user_can('manage_options');

		if (!$allowed) {
			return;
		}

		$script_path = PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'assets/js/diagnostics.js';
		$style_path = PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'assets/css/diagnostics.css';

		if (file_exists($style_path)) {
			wp_enqueue_style(
				'playful-sparkle-hide-login-diagnostics',
				PLAYFUL_SPARKLE_HIDE_LOGIN_URL . 'assets/css/diagnostics.css',
				array(),
				filemtime($style_path)
			);
		}

		if (!file_exists($script_path)) {
			return;
		}

		$handle = 'playful-sparkle-hide-login-diagnostics';

		wp_enqueue_script(
			$handle,
			PLAYFUL_SPARKLE_HIDE_LOGIN_URL . 'assets/js/diagnostics.js',
			array(),
			filemtime($script_path),
			true
		);

		wp_localize_script(
			$handle,
			'playfulSparkleHideLoginDiagnostics',
			array(
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'network' => is_network_admin(),
				'healthAction' => self::ACTION_HEALTH,
				'healthNonce' => wp_create_nonce(self::NONCE_HEALTH),
				'exposureAction' => self::ACTION_EXPOSURE,
				'exposureNonce' => wp_create_nonce(self::NONCE_EXPOSURE),
				'cacheAction' => self::ACTION_CACHE,
				'cacheNonce' => wp_create_nonce(self::NONCE_CACHE),
				'genericErrorText' => __('The diagnostic could not be completed. Try again.', 'playful-sparkle-hide-login'),
				'invalidText' => __('The server returned an invalid response.', 'playful-sparkle-hide-login'),
				'cancelText' => __('Scan cancelled.', 'playful-sparkle-hide-login'),
				'emptyText' => __('No references were found in the scanned content.', 'playful-sparkle-hide-login'),
				'inspectText' => __('Inspect', 'playful-sparkle-hide-login'),
				'healthCompleteText' => __('Health check complete.', 'playful-sparkle-hide-login'),
				'cacheCompleteText' => __('Cache diagnostic complete.', 'playful-sparkle-hide-login'),
				/* translators: %d: Number of potential references. */
				'findingCountText' => __('Potential references found: %d.', 'playful-sparkle-hide-login'),
				'statusPassedText' => __('Passed', 'playful-sparkle-hide-login'),
				'statusWarningText' => __('Warning', 'playful-sparkle-hide-login'),
				'statusFailedText' => __('Failed', 'playful-sparkle-hide-login'),
				'statusInconclusiveText' => __('Inconclusive', 'playful-sparkle-hide-login'),
				'typePageText' => __('Page', 'playful-sparkle-hide-login'),
				'typePostText' => __('Post', 'playful-sparkle-hide-login'),
				'typeMenuText' => __('Menu', 'playful-sparkle-hide-login'),
				'typeWidgetText' => __('Widget', 'playful-sparkle-hide-login'),
				'typeRenderedText' => __('Rendered HTML', 'playful-sparkle-hide-login'),
				'findingDefaultText' => __('Default endpoint', 'playful-sparkle-hide-login'),
				'findingPrivateText' => __('Private URL reference', 'playful-sparkle-hide-login'),
				'findingUncheckedText' => __('Not inspected', 'playful-sparkle-hide-login'),
				/* translators: %d: Number of pages that could not be inspected. */
				'uncheckedCountText' => __('Pages that could not be inspected: %d.', 'playful-sparkle-hide-login'),
			)
		);
	}

	/**
	 * Render the diagnostics dashboard.
	 *
	 * @return void
	 */
	public function render_page()
	{
		$allowed = is_network_admin()
			? current_user_can('manage_network_options')
			: current_user_can('manage_options');

		if (!$allowed) {
			wp_die(esc_html__('You do not have permission to access this page.', 'playful-sparkle-hide-login'));
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.
		$requested_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'health';

		$allowed_tabs = array('health', 'exposure', 'cache');

		$tab = in_array($requested_tab, $allowed_tabs, true) ? $requested_tab : 'health';

		$base_url = is_network_admin()
			? network_admin_url('plugins.php?page=' . self::PAGE_SLUG)
			: admin_url('plugins.php?page=' . self::PAGE_SLUG);
		?>
		<div class="wrap playful-sparkle-hide-login-diagnostics">
			<h1><?php esc_html_e('Playful Sparkle Hide Login Diagnostics', 'playful-sparkle-hide-login'); ?></h1>
			<p><?php esc_html_e('Run on-demand diagnostic tools for login routing, public login URL exposure and cache configuration.', 'playful-sparkle-hide-login'); ?></p>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Diagnostic categories', 'playful-sparkle-hide-login'); ?>">
				<a class="nav-tab<?php echo 'health' === $tab ? ' nav-tab-active' : ''; ?>"<?php echo 'health' === $tab ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg('tab', 'health', $base_url)); ?>"><?php esc_html_e('Login Route Health Check', 'playful-sparkle-hide-login'); ?></a>
				<a class="nav-tab<?php echo 'exposure' === $tab ? ' nav-tab-active' : ''; ?>"<?php echo 'exposure' === $tab ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg('tab', 'exposure', $base_url)); ?>"><?php esc_html_e('Login URL Exposure Scanner', 'playful-sparkle-hide-login'); ?></a>
				<a class="nav-tab<?php echo 'cache' === $tab ? ' nav-tab-active' : ''; ?>"<?php echo 'cache' === $tab ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg('tab', 'cache', $base_url)); ?>"><?php esc_html_e('Cache Diagnostics', 'playful-sparkle-hide-login'); ?></a>
			</nav>

		<?php if ('health' === $tab): ?>
			<section class="pshl-diagnostic-panel" aria-labelledby="pshl-health-heading">
				<h2 id="pshl-health-heading"><?php esc_html_e('Login Route Health Check', 'playful-sparkle-hide-login'); ?></h2>
				<p><?php esc_html_e('Checks the private login route, default login endpoint, administration endpoint, recovery URL, logout URL and route conflicts.', 'playful-sparkle-hide-login'); ?></p>
				<p>
					<button type="button" id="pshl-health-scan" class="button button-primary"><?php esc_html_e('Scan', 'playful-sparkle-hide-login'); ?></button>
					<span id="pshl-health-spinner" class="spinner" style="float: none;" aria-hidden="true"></span>
				</p>
				<div class="pshl-status-notice"><div id="pshl-health-status" class="pshl-live-status" role="status" aria-live="polite"><p></p></div></div>
				<table class="widefat striped" id="pshl-health-results">
					<caption class="screen-reader-text"><?php esc_html_e('Login Route Health Check', 'playful-sparkle-hide-login'); ?></caption>
					<thead><tr><th scope="col"><?php esc_html_e('Check', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Status', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Result', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Details', 'playful-sparkle-hide-login'); ?></th></tr></thead>
					<tbody><tr><td colspan="4"><?php esc_html_e('No scan has been run.', 'playful-sparkle-hide-login'); ?></td></tr></tbody>
				</table>
			</section>
		<?php endif; ?>

		<?php if ('exposure' === $tab): ?>
			<section class="pshl-diagnostic-panel" aria-labelledby="pshl-exposure-heading">
				<h2 id="pshl-exposure-heading"><?php esc_html_e('Login URL Exposure Scanner', 'playful-sparkle-hide-login'); ?></h2>
				<p><?php esc_html_e('Searches public content, menus and active widgets for default or configured private login URL references.', 'playful-sparkle-hide-login'); ?></p>
				<p>
					<label><input type="checkbox" id="pshl-exposure-rendered"> <?php esc_html_e('Inspect rendered homepage and a bounded sample of public URLs', 'playful-sparkle-hide-login'); ?></label>
				</p>
				<p>
					<button type="button" id="pshl-exposure-scan" class="button button-primary"><?php esc_html_e('Scan', 'playful-sparkle-hide-login'); ?></button>
					<button type="button" id="pshl-exposure-cancel" class="button button-secondary" hidden><?php esc_html_e('Cancel', 'playful-sparkle-hide-login'); ?></button>
					<span id="pshl-exposure-spinner" class="spinner" style="float: none;" aria-hidden="true"></span>
				</p>
				<div class="pshl-status-notice"><div id="pshl-exposure-status" class="pshl-live-status" role="status" aria-live="polite"><p></p></div></div>
				<table class="widefat striped" id="pshl-exposure-results">
					<caption class="screen-reader-text"><?php esc_html_e('Login URL Exposure Scanner', 'playful-sparkle-hide-login'); ?></caption>
					<thead><tr><th scope="col"><?php esc_html_e('Location', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Type', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Finding', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Details', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Action', 'playful-sparkle-hide-login'); ?></th></tr></thead>
					<tbody><tr><td colspan="5"><?php esc_html_e('No scan has been run.', 'playful-sparkle-hide-login'); ?></td></tr></tbody>
				</table>
			</section>
		<?php endif; ?>

		<?php if ('cache' === $tab): ?>
			<section class="pshl-diagnostic-panel" aria-labelledby="pshl-cache-heading">
				<h2 id="pshl-cache-heading"><?php esc_html_e('Cache Diagnostics', 'playful-sparkle-hide-login'); ?></h2>
				<p><?php esc_html_e('Makes two bounded, unauthenticated requests to the private login endpoint and compares recognizable cache headers.', 'playful-sparkle-hide-login'); ?></p>
				<p>
					<button type="button" id="pshl-cache-scan" class="button button-primary"><?php esc_html_e('Scan', 'playful-sparkle-hide-login'); ?></button>
					<span id="pshl-cache-spinner" class="spinner" style="float: none;" aria-hidden="true"></span>
				</p>
				<div class="pshl-status-notice"><div id="pshl-cache-status" class="pshl-live-status" role="status" aria-live="polite"><p></p></div></div>
				<table class="widefat striped" id="pshl-cache-results">
					<caption class="screen-reader-text"><?php esc_html_e('Cache Diagnostics', 'playful-sparkle-hide-login'); ?></caption>
					<thead><tr><th scope="col"><?php esc_html_e('Endpoint', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Indicator', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Status', 'playful-sparkle-hide-login'); ?></th><th scope="col"><?php esc_html_e('Recommendation', 'playful-sparkle-hide-login'); ?></th></tr></thead>
					<tbody><tr><td colspan="4"><?php esc_html_e('No scan has been run.', 'playful-sparkle-hide-login'); ?></td></tr></tbody>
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
	public static function is_same_origin_url($url)
	{
		if (!is_string($url) || '' === $url) {
			return false;
		}

		$target = parse_url($url);

		if (!is_array($target)) {
			return false;
		}

		if (isset($target['user']) || isset($target['pass']) || isset($target['fragment'])) {
			return false;
		}

		$scheme = isset($target['scheme']) ? strtolower($target['scheme']) : '';

		$host = isset($target['host']) ? strtolower($target['host']) : '';

		$port = isset($target['port']) ? (int) $target['port'] : ('https' === $scheme ? 443 : 80);

		if ('' === $host || '' === $scheme || !in_array($scheme, array('http', 'https'), true)) {
			return false;
		}

		if ($port < 1 || $port > 65535) {
			return false;
		}

		$configured_urls = array(
			site_url(),
			home_url(),
			get_option('siteurl'),
			get_option('home'),
		);

		foreach ($configured_urls as $configured_url) {
			if (!is_string($configured_url) || '' === $configured_url) {
				continue;
			}

			$origin = parse_url($configured_url);

			if (!is_array($origin) || isset($origin['user']) || isset($origin['pass'])) {
				continue;
			}

			$origin_scheme = isset($origin['scheme']) ? strtolower($origin['scheme']) : '';

			$origin_host = isset($origin['host']) ? strtolower(rtrim($origin['host'], '.')) : '';

			$origin_port = isset($origin['port'])
				? (int) $origin['port']
				: ('https' === $origin_scheme ? 443 : 80);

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
	private function request_url($url)
	{
		if (!self::is_same_origin_url($url)) {
			return new \WP_Error('pshl_external_redirect', __('External redirects are not followed by diagnostics.', 'playful-sparkle-hide-login'));
		}

		return wp_remote_get(
			$url,
			array(
				'timeout' => 5,
				'redirection' => 0,
				'limit_response_size' => 1024 * 1024,
				'cookies' => array(),
				'user-agent' => 'Playful Sparkle Hide Login Diagnostics',
			)
		);
	}

	/**
	 * Get response status, headers and body from a request.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function inspect_request($url)
	{
		$response = $this->request_url($url);

		if (is_wp_error($response)) {
			return array(
				'ok' => false,
				'status' => null,
				'headers' => array(),
				'body' => '',
				'error' => __('The local HTTP request could not be completed.', 'playful-sparkle-hide-login'),
			);
		}

		$status = (int) wp_remote_retrieve_response_code($response);

		return array(
			'ok' => true,
			'status' => $status,
			'headers' => wp_remote_retrieve_headers($response),
			'body' => (string) wp_remote_retrieve_body($response),
			'error' => '',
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
	private function inspect_request_with_budget($url, $started, $budget)
	{
		if (microtime(true) - $started >= $budget) {
			return array(
				'ok' => false,
				'status' => null,
				'headers' => array(),
				'body' => '',
				'error' => __('The diagnostic request time budget was exhausted.', 'playful-sparkle-hide-login'),
			);
		}

		return $this->inspect_request($url);
	}

	/**
	 * Detect login form markup conservatively.
	 *
	 * @param string $body Response body.
	 * @return bool
	 */
	private function has_login_form($body)
	{
		$body = strtolower((string) $body);

		return false !== strpos($body, 'id="loginform"')
			|| false !== strpos($body, 'name="log"')
			|| false !== strpos($body, 'wp-submit');
	}

	/**
	 * Return a response redirect target as an absolute URL.
	 *
	 * @param array  $response Inspected response.
	 * @param string $request_url URL that was requested.
	 * @return string Absolute URL, or empty when there is no redirect.
	 */
	private function redirect_location($response, $request_url)
	{
		$location = isset($response['headers']['location']) ? (string) $response['headers']['location'] : '';

		return '' === $location ? '' : \WP_Http::make_absolute_url($location, $request_url);
	}

	/**
	 * Whether a URL points at wp-login.php.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_core_login_path($url)
	{
		return 'wp-login.php' === basename((string) parse_url($url, PHP_URL_PATH));
	}

	/**
	 * Detect the WordPress core login screen by its body class.
	 *
	 * @param string $body Response body.
	 * @return bool
	 */
	private function is_core_login_screen($body)
	{
		return 1 === preg_match('/<body\b[^>]*\sclass=(["\'])(?:(?!\1).)*\blogin-action-/is', (string) $body);
	}

	/**
	 * Run the login route health check.
	 *
	 * @return void
	 */
	public function ajax_health()
	{
		$this->authorize_ajax(self::NONCE_HEALTH);

		if (!Plugin::get_instance()->is_login_rewrite_enabled()) {
			wp_send_json_success(array(
				'results' => array(
					$this->health_row(
						__('Login URL rewriting', 'playful-sparkle-hide-login'),
						'Warning',
						__('Login URL rewriting is disabled for this site.', 'playful-sparkle-hide-login'),
						__('Enable it in the login settings to check the private login route.', 'playful-sparkle-hide-login')
					),
				),
			));
			return;
		}

		$request_budget_start = microtime(true);

		$private_url = $this->private_login_url();

		$private = $this->inspect_request_with_budget($private_url, $request_budget_start, 16);

		$default_url = $this->raw_core_url('/wp-login.php');

		$default = $this->inspect_request_with_budget($default_url, $request_budget_start, 16);

		$admin_url = admin_url();

		$admin = $this->inspect_request_with_budget($admin_url, $request_budget_start, 16);

		$recover = wp_lostpassword_url();

		$recover = is_string($recover) ? $recover : site_url('/wp-login.php?action=lostpassword');

		$recovery = $this->inspect_request_with_budget($recover, $request_budget_start, 16);

		$logout_url = wp_logout_url(home_url('/'));

		$results = array(
			$this->private_health_row($private),
			$this->default_health_row($default, $private_url, $default_url),
			$this->admin_health_row($admin, $private_url, $admin_url),
			$this->recovery_health_row($recovery),
			$this->logout_health_row($logout_url),
			$this->route_conflict_health_row($private_url, $default_url),
		);

		wp_send_json_success(array('results' => $results));
	}

	/**
	 * Build the private-login endpoint health finding.
	 *
	 * @param array $response Inspected response.
	 * @return array
	 */
	private function private_health_row($response)
	{
		$location = isset($response['headers']['location']) ? (string) $response['headers']['location'] : '';

		if (!$response['ok']) {
			return $this->health_row(__('Private login endpoint', 'playful-sparkle-hide-login'), 'Inconclusive', __('The local request could not be completed.', 'playful-sparkle-hide-login'), __('Local HTTP restrictions or hosting firewalls can prevent loopback requests.', 'playful-sparkle-hide-login'));
		}

		if ($response['status'] >= 400) {
			/* translators: %d: HTTP status code returned by the private login endpoint. */
			return $this->health_row(__('Private login endpoint', 'playful-sparkle-hide-login'), 'Failed', __('The private endpoint returned an error response.', 'playful-sparkle-hide-login'), sprintf(__('HTTP status: %d', 'playful-sparkle-hide-login'), $response['status']));
		}

		if ('' !== $location) {
			return $this->health_row(__('Private login endpoint', 'playful-sparkle-hide-login'), 'Warning', __('The private endpoint redirects before serving a login form.', 'playful-sparkle-hide-login'), __('Unexpected redirects may indicate routing or security-rule conflicts.', 'playful-sparkle-hide-login'));
		}

		if ($this->has_login_form($response['body'])) {
			/* translators: %d: HTTP status code returned by the private login endpoint. */
			return $this->health_row(__('Private login endpoint', 'playful-sparkle-hide-login'), 'Passed', __('The private endpoint serves a login form.', 'playful-sparkle-hide-login'), sprintf(__('HTTP status: %d', 'playful-sparkle-hide-login'), $response['status']));
		}

		/* translators: %d: HTTP status code returned by the private login endpoint. */
		return $this->health_row(__('Private login endpoint', 'playful-sparkle-hide-login'), 'Warning', __('The response did not contain recognizable login-form markup.', 'playful-sparkle-hide-login'), sprintf(__('HTTP status: %d', 'playful-sparkle-hide-login'), $response['status']));
	}

	/**
	 * Build the default-login endpoint health finding.
	 *
	 * @param array  $response Inspected response.
	 * @param string $private_url Private login URL.
	 * @param string $default_url Default login URL.
	 * @return array
	 */
	private function default_health_row($response, $private_url, $default_url)
	{
		$check = __('Default login endpoint', 'playful-sparkle-hide-login');

		if (!$response['ok']) {
			return $this->health_row($check, 'Inconclusive', __('The loopback request was unavailable.', 'playful-sparkle-hide-login'), __('No conclusion was drawn from a request failure.', 'playful-sparkle-hide-login'));
		}

		$location = $this->redirect_location($response, $default_url);

		// A blocked request renders the theme's 404 page, which may contain its own login form.
		$is_blocked = '' !== $location || 404 === $response['status'] || 403 === $response['status'];

		if ($this->is_core_login_screen($response['body']) || (!$is_blocked && $this->has_login_form($response['body']))) {
			$status = 'Failed';
			$result = __('The default endpoint served a normal login form.', 'playful-sparkle-hide-login');
		} elseif ('' !== $location && self::redirect_exposes_private_url($location, $private_url, $default_url)) {
			$status = 'Failed';
			$result = __('The default endpoint redirected to the private login URL.', 'playful-sparkle-hide-login');
		} elseif (in_array('Private URL reference', self::find_login_references($response['body'], $private_url), true)) {
			$status = 'Warning';
			$result = __('The response from the default endpoint contains the private login URL. Check the login links and forms in your theme and plugins.', 'playful-sparkle-hide-login');
		} elseif ($this->is_core_login_path($location)) {
			$status = 'Warning';
			$result = __('The endpoint redirected to another wp-login.php address, so blocking was not confirmed.', 'playful-sparkle-hide-login');
		} elseif ($is_blocked) {
			$status = 'Passed';
			$result = __('The default endpoint was blocked or redirected according to the configured route.', 'playful-sparkle-hide-login');
		} else {
			$status = 'Warning';
			$result = __('The default endpoint did not expose a login form, but its final routing was not conclusive.', 'playful-sparkle-hide-login');
		}

		/* translators: %d: HTTP status code returned by the default login endpoint. */
		return $this->health_row($check, $status, $result, sprintf(__('HTTP status: %d', 'playful-sparkle-hide-login'), $response['status']));
	}

	/**
	 * Build the administration endpoint health finding.
	 *
	 * @param array  $response Inspected response.
	 * @param string $private_url Private login URL.
	 * @param string $admin_url Administration URL.
	 * @return array
	 */
	private function admin_health_row($response, $private_url, $admin_url)
	{
		$check = __('Administration endpoint', 'playful-sparkle-hide-login');

		if (!$response['ok']) {
			return $this->health_row($check, 'Inconclusive', __('The loopback request was unavailable.', 'playful-sparkle-hide-login'), __('No conclusion was drawn from a request failure.', 'playful-sparkle-hide-login'));
		}

		$location = $this->redirect_location($response, $admin_url);

		if ('' !== $location && self::redirect_exposes_private_url($location, $private_url, $admin_url)) {
			$status = 'Failed';
			$result = __('The administration endpoint redirected to the private login URL.', 'playful-sparkle-hide-login');
		} elseif ($this->is_core_login_path($location)) {
			$status = 'Warning';
			$result = __('The administration endpoint redirected to wp-login.php instead of the configured destination.', 'playful-sparkle-hide-login');
		} elseif ('' !== $location && self::is_same_origin_url(strtok($location, '#'))) {
			$status = 'Passed';
			$result = __('The administration endpoint redirected to a same-origin destination.', 'playful-sparkle-hide-login');
		} elseif ('' !== $location) {
			$status = 'Failed';
			$result = __('The administration endpoint redirected outside the configured origin.', 'playful-sparkle-hide-login');
		} elseif (in_array($response['status'], array(401, 403, 404), true)) {
			$status = 'Passed';
			$result = __('The unauthenticated administration request was blocked.', 'playful-sparkle-hide-login');
		} else {
			$status = 'Warning';
			$result = __('No redirect was observed for the unauthenticated administration request.', 'playful-sparkle-hide-login');
		}

		/* translators: %d: HTTP status code returned by the administration endpoint. */
		return $this->health_row($check, $status, $result, sprintf(__('HTTP status: %d', 'playful-sparkle-hide-login'), $response['status']));
	}

	/**
	 * Build the password-recovery health finding.
	 *
	 * @param array $response Inspected response.
	 * @return array
	 */
	private function recovery_health_row($response)
	{
		$check = __('Password recovery', 'playful-sparkle-hide-login');

		if (!$response['ok']) {
			return $this->health_row($check, 'Inconclusive', __('The recovery endpoint could not be requested.', 'playful-sparkle-hide-login'), __('No password recovery action was submitted.', 'playful-sparkle-hide-login'));
		}

		// Core and replacement recovery forms both post a "user_login" field.
		if (200 === $response['status'] && false !== stripos($response['body'], 'name="user_login"')) {
			$status = 'Passed';
			$result = __('The password recovery form is available.', 'playful-sparkle-hide-login');
		} elseif ($response['status'] >= 400) {
			$status = 'Failed';
			$result = __('The password recovery endpoint returned an error response.', 'playful-sparkle-hide-login');
		} else {
			$status = 'Warning';
			$result = __('No password recovery form was recognized. Open the recovery link while logged out to verify it.', 'playful-sparkle-hide-login');
		}

		/* translators: %d: HTTP status code returned by the password-recovery endpoint. */
		return $this->health_row($check, $status, $result, sprintf(__('HTTP status: %d', 'playful-sparkle-hide-login'), $response['status']));
	}

	/**
	 * Build the logout integration health finding.
	 *
	 * @param string $logout_url Generated logout URL.
	 * @return array
	 */
	private function logout_health_row($logout_url)
	{
		if (self::is_same_origin_url($logout_url)) {
			return $this->health_row(__('Logout integration', 'playful-sparkle-hide-login'), 'Passed', __('A logout URL was generated without executing logout.', 'playful-sparkle-hide-login'), __('The current administrator session was not invalidated.', 'playful-sparkle-hide-login'));
		}

		return $this->health_row(__('Logout integration', 'playful-sparkle-hide-login'), 'Failed', __('The generated logout URL was outside the current site origin.', 'playful-sparkle-hide-login'), __('External logout destinations are rejected.', 'playful-sparkle-hide-login'));
	}

	/**
	 * Check that the login, decoy and default routes are different addresses.
	 *
	 * @param string $private_url Private login URL.
	 * @param string $default_url Default login URL.
	 * @return array
	 */
	private function route_conflict_health_row($private_url, $default_url)
	{
		$routes = array_map('untrailingslashit', array($private_url, $default_url, $this->decoy_url()));

		$conflict = count(array_unique($routes)) < count($routes);

		return $this->health_row(
			__('Route conflicts', 'playful-sparkle-hide-login'),
			$conflict ? 'Failed' : 'Passed',
			$conflict ? __('Two configured routes use the same address.', 'playful-sparkle-hide-login') : __('The private, decoy and default addresses are different.', 'playful-sparkle-hide-login'),
			__('This compares configured addresses and does not follow redirects.', 'playful-sparkle-hide-login')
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
	public static function redirect_exposes_private_url($location, $private_url, $request_url)
	{
		$target = parse_url(\WP_Http::make_absolute_url($location, $request_url));
		$private = parse_url($private_url);

		if (!is_array($target) || !is_array($private) || empty($target['host']) || empty($private['host']) || empty($target['scheme']) || empty($private['scheme'])) {
			return false;
		}

		$target_scheme = strtolower($target['scheme']);

		$private_scheme = strtolower($private['scheme']);

		$target_port = isset($target['port']) ? $target['port'] : ('https' === $target_scheme ? 443 : 80);

		$private_port = isset($private['port']) ? $private['port'] : ('https' === $private_scheme ? 443 : 80);


		if ($target_scheme !== $private_scheme || strtolower($target['host']) !== strtolower($private['host']) || $target_port !== $private_port) {
			return false;
		}

		$target_path = isset($target['path']) ? rtrim(rawurldecode($target['path']), '/') : '';

		$private_path = isset($private['path']) ? rtrim(rawurldecode($private['path']), '/') : '';

		if ($target_path !== $private_path) {
			return false;
		}

		if (empty($private['query'])) {
			return true;
		}

		$private_key = rawurldecode(explode('=', $private['query'], 2)[0]);

		$arguments = isset($target['query']) ? explode('&', $target['query']) : array();

		foreach ($arguments as $argument) {
			if (rawurldecode(explode('=', $argument, 2)[0]) === $private_key) {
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
	private function health_row($check, $status, $result, $details)
	{
		return array(
			'check' => $check,
			'status' => $status,
			'result' => $result,
			'details' => $details,
		);
	}

	/**
	 * Detect login URL references in text.
	 *
	 * @param string $text Text.
	 * @param string $private_url Private URL.
	 * @return array
	 */
	public static function find_login_references($text, $private_url = '')
	{
		$found = array();

		foreach (self::login_reference_patterns($private_url) as $label => $pattern) {
			if (1 === preg_match('#' . $pattern . '#i', self::searchable_text($text))) {
				$found[] = $label;
			}
		}

		return $found;
	}

	/**
	 * Regular expressions for each reference type.
	 *
	 * @param string $private_url Private login URL.
	 * @return array
	 */
	private static function login_reference_patterns($private_url)
	{
		// The post-password form legitimately posts to wp-login.php.
		$patterns = array('Default endpoint' => 'wp-login\.php(?!\?action=postpass)');

		$term = self::private_reference_term($private_url);

		if ('' !== $term) {
			// Match with or without a trailing slash, but not a longer slug.
			$patterns['Private URL reference'] = preg_quote($term, '#') . '(?![\w-])';
		}

		return $patterns;
	}

	/**
	 * Undo JSON slash escaping so URLs in scripts and attributes can be matched.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function searchable_text($text)
	{
		return str_replace('\/', '/', (string) $text);
	}

	/**
	 * Return the part of the private URL that identifies it in content.
	 *
	 * @param string $url Private login URL.
	 * @return string Path and query without a trailing slash, or empty.
	 */
	private static function private_reference_term($url)
	{
		$parts = parse_url($url);

		$path = is_array($parts) && isset($parts['path']) ? (string) $parts['path'] : '';

		if ('' !== $path && !empty($parts['query'])) {
			$path .= '?' . $parts['query'];
		}

		return rtrim($path, '/');
	}

	/**
	 * Build findings for one scanned item.
	 *
	 * @param string $text Scanned text.
	 * @param string $private_url Private login URL.
	 * @param string $location Human-readable location.
	 * @param string $type Location type.
	 * @param string $action Link for inspecting the location.
	 * @return array
	 */
	private function reference_findings($text, $private_url, $location, $type, $action)
	{
		$text = self::searchable_text($text);

		$patterns = self::login_reference_patterns($private_url);

		$findings = array();

		foreach (self::find_login_references($text, $private_url) as $label) {
			// A short excerpt around the match, markup included so link targets stay visible.
			preg_match('#.{0,40}' . $patterns[$label] . '.{0,80}#isu', $text, $excerpt);

			$findings[] = array(
				'location' => sanitize_text_field($location),
				'type' => $type,
				'finding' => $label,
				'details' => isset($excerpt[0]) ? trim(preg_replace('/\s+/', ' ', $excerpt[0])) : '',
				'action' => esc_url_raw((string) $action),
			);
		}

		return $findings;
	}

	/**
	 * Run one exposure scanner stage.
	 *
	 * Posts and rendered pages are batched by cursor; menus and widgets are small
	 * enough to scan in one request each.
	 *
	 * @return void
	 */
	public function ajax_exposure()
	{
		$this->authorize_ajax(self::NONCE_EXPOSURE);

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is verified by authorize_ajax() above.
		$stage = isset($_POST['stage']) ? sanitize_key(wp_unslash($_POST['stage'])) : 'posts';

		$cursor = isset($_POST['cursor']) ? absint(wp_unslash($_POST['cursor'])) : 0;

		$rendered = isset($_POST['rendered']) && '1' === sanitize_key(wp_unslash($_POST['rendered']));
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$private_url = $this->private_login_url();

		$data = array(
			'done' => false,
			'stage' => $stage,
			'cursor' => 0,
			'findings' => array(),
			'inconclusive' => array(),
		);

		if ('posts' === $stage) {
			$data['cursor'] = $this->scan_exposure_posts($cursor, $private_url, $data['findings']);

			if (0 === $data['cursor']) {
				$data['stage'] = 'menus';
			}
		} elseif ('menus' === $stage) {
			$this->scan_exposure_menus($private_url, $data['findings']);

			$data['stage'] = 'widgets';
		} elseif ('widgets' === $stage) {
			$this->scan_exposure_widgets($private_url, $data['findings']);

			$data['stage'] = 'rendered';

			$data['done'] = !$rendered;
		} elseif ('rendered' === $stage) {
			$data['cursor'] = $this->scan_exposure_rendered($cursor, $private_url, $data['findings'], $data['inconclusive']);

			$data['done'] = 0 === $data['cursor'];
		} else {
			wp_send_json_error(
				array('message' => __('Unsupported diagnostic stage.', 'playful-sparkle-hide-login')),
				400
			);
		}

		wp_send_json_success($data);
	}

	/**
	 * Scan published content, including templates, reusable blocks and theme content blocks.
	 *
	 * Queries the database directly so that search and language plugins cannot hide rows.
	 *
	 * @param int    $cursor Last scanned post ID.
	 * @param string $private_url Private login URL.
	 * @param array  $findings Findings accumulator.
	 * @return int Next cursor, or 0 when finished.
	 */
	private function scan_exposure_posts($cursor, $private_url, &$findings)
	{
		global $wpdb;

		$types = array_merge(
			array_values(get_post_types(array('public' => true))),
			array_values(get_post_types(array('show_ui' => true))),
			array('wp_template', 'wp_template_part')
		);

		$types = array_values(array_unique(array_diff($types, array('attachment'))));

		$values = array_merge($types, array($cursor));

		$likes = array();

		foreach (array_filter(array('wp-login.php', self::private_reference_term($private_url))) as $term) {
			$likes[] = 'post_content LIKE %s OR post_excerpt LIKE %s';

			$like = '%' . $wpdb->esc_like($term) . '%';

			array_push($values, $like, $like);
		}

		$values[] = self::POSTS_PER_BATCH;

		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery -- Only placeholders are interpolated.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_type, post_content, post_excerpt FROM {$wpdb->posts}"
				. " WHERE post_status = 'publish' AND post_type IN (" . implode(',', array_fill(0, count($types), '%s')) . ')'
				. ' AND ID > %d AND (' . implode(' OR ', $likes) . ') ORDER BY ID ASC LIMIT %d',
				$values
			)
		);
		// phpcs:enable

		$last_id = 0;

		foreach ($rows as $post) {
			$last_id = (int) $post->ID;

			$findings = array_merge($findings, $this->reference_findings(
				$post->post_content . ' ' . $post->post_excerpt,
				$private_url,
				'' !== $post->post_title ? $post->post_title : $post->post_type . ' #' . $last_id,
				'page' === $post->post_type ? 'Page' : 'Post',
				get_edit_post_link($last_id, 'raw')
			));
		}

		return count($rows) < self::POSTS_PER_BATCH ? 0 : $last_id;
	}

	/**
	 * Scan navigation menu item URLs.
	 *
	 * @param string $private_url Private login URL.
	 * @param array  $findings Findings accumulator.
	 * @return void
	 */
	private function scan_exposure_menus($private_url, &$findings)
	{
		foreach ((array) wp_get_nav_menus() as $menu) {
			$items = wp_get_nav_menu_items((int) $menu->term_id);

			foreach ($items ? $items : array() as $item) {
				$findings = array_merge($findings, $this->reference_findings(
					$item->url,
					$private_url,
					$menu->name . ' — ' . $item->title,
					'Menu',
					admin_url('nav-menus.php?action=edit&menu=' . (int) $menu->term_id)
				));
			}
		}
	}

	/**
	 * Scan the settings of every active widget.
	 *
	 * @param string $private_url Private login URL.
	 * @param array  $findings Findings accumulator.
	 * @return void
	 */
	private function scan_exposure_widgets($private_url, &$findings)
	{
		foreach ((array) get_option('sidebars_widgets', array()) as $sidebar_id => $widget_ids) {
			if ('wp_inactive_widgets' === $sidebar_id || !is_array($widget_ids)) {
				continue;
			}

			foreach ($widget_ids as $widget_id) {
				// Widget IDs are "{type}-{number}", stored in the "widget_{type}" option.
				if (!preg_match('/^(.+)-(\d+)$/', $widget_id, $matches)) {
					continue;
				}

				$instances = get_option('widget_' . $matches[1], array());

				if (!isset($instances[(int) $matches[2]])) {
					continue;
				}

				$findings = array_merge($findings, $this->reference_findings(
					wp_json_encode($instances[(int) $matches[2]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
					$private_url,
					$sidebar_id . ' — ' . $widget_id,
					'Widget',
					admin_url('widgets.php')
				));
			}
		}
	}

	/**
	 * Inspect the rendered homepage and recently modified public URLs.
	 *
	 * @param int    $cursor URL offset.
	 * @param string $private_url Private login URL.
	 * @param array  $findings Findings accumulator.
	 * @param array  $inconclusive Pages that could not be inspected.
	 * @return int Next offset, or 0 when finished.
	 */
	private function scan_exposure_rendered($cursor, $private_url, &$findings, &$inconclusive)
	{
		$urls = array(home_url('/'));

		$posts = get_posts(
			array(
				'post_type' => get_post_types(array('public' => true), 'names'),
				'post_status' => 'publish',
				'has_password' => false,
				'posts_per_page' => 24,
				'orderby' => 'modified',
				'order' => 'DESC',
				// Include every Polylang language.
				'lang' => '',
			)
		);

		foreach ($posts as $post) {
			$url = get_permalink($post);

			if (is_string($url)) {
				$urls[] = $url;
			}
		}

		$urls = array_values(array_unique($urls));

		$started = microtime(true);

		$offset = $cursor;

		foreach (array_slice($urls, $cursor, 4) as $url) {
			if (microtime(true) - $started >= 12) {
				break;
			}

			$offset++;

			$response = $this->inspect_request($url);

			$location = $response['ok'] ? $this->redirect_location($response, $url) : '';

			// Follow one same-origin redirect, such as a language or canonical redirect.
			if ('' !== $location && self::is_same_origin_url($location)) {
				$response = $this->inspect_request($location);
			}

			$found = $this->reference_findings($location . ' ' . $response['body'], $private_url, $url, 'Rendered HTML', $url);

			$findings = array_merge($findings, $found);

			if (empty($found) && 200 !== $response['status']) {
				$inconclusive[] = array(
					'location' => sanitize_text_field($url),
					'details' => $response['ok']
						/* translators: %d: HTTP status code returned by a public page. */
						? sprintf(__('HTTP status: %d', 'playful-sparkle-hide-login'), $response['status'])
						: $response['error'],
				);
			}
		}

		return $offset >= count($urls) ? 0 : $offset;
	}

	/**
	 * Return recognizable active cache plugin names.
	 *
	 * @return array
	 */
	public function detected_cache_plugins()
	{
		$active = (array) get_option('active_plugins', array());

		if (is_multisite()) {
			$active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', array())));
		}

		$plugins = array();

		$map = array(
			'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
			'wp-rocket/wp-rocket.php' => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php' => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
		);

		foreach ($map as $file => $name) {
			if (in_array($file, $active, true)) {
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
	public static function normalize_cache_headers($headers)
	{
		$normalized = array();

		if (is_object($headers) && method_exists($headers, 'getAll')) {
			$headers = $headers->getAll();
		}

		foreach ((array) $headers as $name => $value) {
			$normalized[strtolower((string) $name)] = is_array($value) ? implode(', ', $value) : (string) $value;
		}

		return $normalized;
	}

	/**
	 * Evaluate the cache headers of two responses, keeping the worst result.
	 *
	 * @param array $first First response headers.
	 * @param array $second Second response headers.
	 * @return array
	 */
	public static function evaluate_cache_headers($first, $second = array())
	{
		$responses = array(self::normalize_cache_headers($first), self::normalize_cache_headers($second));

		$rows = array();

		foreach (array('x-cache', 'x-cache-status', 'x-proxy-cache', 'x-litespeed-cache', 'cf-cache-status') as $header) {
			$value = implode(', ', array_unique(array_filter(array_column($responses, $header), 'strlen')));

			if ('' === $value) {
				continue;
			}

			if (preg_match('/\bhit\b/i', $value)) {
				$status = 'Failed';
				$recommendation = __('The private login endpoint appears to return cache HIT data. Exclude this endpoint from page caching and CDNs.', 'playful-sparkle-hide-login');
			} elseif (preg_match('/\b(bypass|dynamic|no-cache)\b/i', $value) && !preg_match('/\bmiss\b/i', $value)) {
				$status = 'Passed';
				$recommendation = __('The cache layer reports that it did not cache this response.', 'playful-sparkle-hide-login');
			} else {
				$status = 'Warning';
				$recommendation = __('Verify that this cache status does not allow public caching of authentication responses.', 'playful-sparkle-hide-login');
			}

			$rows[] = array(
				'indicator' => strtoupper($header) . ': ' . sanitize_text_field($value),
				'status' => $status,
				'recommendation' => $recommendation,
			);
		}

		$ages = array_map('intval', array_column($responses, 'age'));

		if (!empty($ages) && max($ages) > 0) {
			$rows[] = array(
				'indicator' => 'Age: ' . max($ages),
				'status' => 'Warning',
				'recommendation' => __('A positive Age header suggests cached content; compare this result with the cache plugin and hosting configuration.', 'playful-sparkle-hide-login'),
			);
		}

		$controls = array();

		foreach ($responses as $headers) {
			$control = isset($headers['cache-control']) ? strtolower($headers['cache-control']) : '';

			if (preg_match('/\b(no-store|private)\b/', $control)) {
				$controls['Passed'] = $control;
			} elseif (preg_match('/\bpublic\b|\b(s-maxage|max-age)\s*=\s*[1-9]/', $control)) {
				$controls['Failed'] = $control;
			} else {
				$controls['Warning'] = $control;
			}
		}

		$messages = array(
			'Failed' => __('Publicly cacheable directives may permit authentication responses to be cached. Exclude the private login endpoint.', 'playful-sparkle-hide-login'),
			'Warning' => __('The response does not clearly forbid caching. Send a no-store policy for the private login route and review cache rules.', 'playful-sparkle-hide-login'),
			'Passed' => __('The response requests no shared storage. Keep the private login route excluded as a defense in depth.', 'playful-sparkle-hide-login'),
		);

		// Messages are ordered worst first.
		foreach ($messages as $status => $message) {
			if (isset($controls[$status])) {
				$rows[] = array(
					'indicator' => '' === $controls[$status]
						? __('Cache-Control is missing', 'playful-sparkle-hide-login')
						: 'Cache-Control: ' . sanitize_text_field($controls[$status]),
					'status' => $status,
					'recommendation' => $message,
				);

				break;
			}
		}

		return $rows;
	}

	/**
	 * Run cache diagnostics.
	 *
	 * @return void
	 */
	public function ajax_cache()
	{
		$this->authorize_ajax(self::NONCE_CACHE);

		$private_url = $this->private_login_url();

		$row = static function ($indicator, $status, $recommendation) use ($private_url) {
			return array(
				'endpoint' => esc_url_raw($private_url),
				'indicator' => $indicator,
				'status' => $status,
				'recommendation' => $recommendation,
			);
		};

		if (!Plugin::get_instance()->is_login_rewrite_enabled()) {
			wp_send_json_success(array('results' => array(
				$row(__('Login URL rewriting', 'playful-sparkle-hide-login'), 'Warning', __('Enable it in the login settings to check the private login route.', 'playful-sparkle-hide-login')),
			)));
		}

		$request_budget_start = microtime(true);

		$first = $this->inspect_request_with_budget($private_url, $request_budget_start, 10);

		$second = $this->inspect_request_with_budget($private_url, $request_budget_start, 10);

		if (!$first['ok'] || !$second['ok']) {
			wp_send_json_success(array('results' => array(
				$row(__('Loopback request unavailable', 'playful-sparkle-hide-login'), 'Inconclusive', __('The local HTTP request could not be completed. Hosting firewalls or WordPress HTTP restrictions may block loopback tests.', 'playful-sparkle-hide-login')),
			)));
		}

		// Headers of a redirect or error page say nothing about how the login form is cached.
		$bad_status = 200 !== $first['status'] ? $first['status'] : $second['status'];

		if (200 !== $bad_status) {
			wp_send_json_success(array('results' => array(
				/* translators: %d: HTTP status code returned by the private login endpoint. */
				$row(sprintf(__('HTTP status: %d', 'playful-sparkle-hide-login'), $bad_status), 'Inconclusive', __('The private login endpoint did not serve a page directly. Run the Login Route Health Check.', 'playful-sparkle-hide-login')),
			)));
		}

		$results = array();

		foreach (self::evaluate_cache_headers($first['headers'], $second['headers']) as $evaluated) {
			$results[] = $row($evaluated['indicator'], $evaluated['status'], $evaluated['recommendation']);
		}

		$plugins = $this->detected_cache_plugins();

		// Informational only: detection says nothing about whether this endpoint is cached.
		$results[] = empty($plugins)
			? $row(
				__('No recognized active cache plugin detected', 'playful-sparkle-hide-login'),
				'Inconclusive',
				__('No recognized WordPress cache plugin is active. This result does not indicate caching; it only means server, reverse-proxy or CDN settings must be checked separately.', 'playful-sparkle-hide-login')
			)
			: $row(
				__('Detected cache software: ', 'playful-sparkle-hide-login') . implode(', ', $plugins),
				'Inconclusive',
				__('Detection does not prove that the private endpoint is cached. Exclude its exact path and POST authentication requests in the cache plugin, CDN and reverse proxy.', 'playful-sparkle-hide-login')
			);

		wp_send_json_success(array('results' => $results));
	}
}
