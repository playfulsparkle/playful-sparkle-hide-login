<?php
/** PHPUnit behavior tests for on-demand diagnostics. */

use PHPUnit\Framework\TestCase;
use PlayfulSparkle\HideLogin\Diagnostics;

/**
 * PHPUnit tests for login-route and cache diagnostics.
 *
 * @package PlayfulSparkle\HideLogin
 */
final class DiagnosticsTest extends TestCase
{
	public function test_health_check_reports_disabled_rewriting_without_probing_private_route()
	{
		$plugin_class = new ReflectionClass(\PlayfulSparkle\HideLogin\Plugin::class);

		$instance = $plugin_class->getProperty('instance');

		if (PHP_VERSION_ID < 80100) {
			$instance->setAccessible(true);
		}

		$instance->setValue(null, $plugin_class->newInstanceWithoutConstructor());

		$GLOBALS['pshl_test_options'] = array(\PlayfulSparkle\HideLogin\Plugin::OPTION_ENABLED => '0');

		$GLOBALS['pshl_test_capabilities'] = array('manage_options');

		$GLOBALS['pshl_test_http_requests'] = 0;

		$diagnostics = (new ReflectionClass(Diagnostics::class))->newInstanceWithoutConstructor();

		try {
			$diagnostics->ajax_health();

			$this->fail('Expected a JSON response.');
		} catch (PSHL_Test_Json_Response $response) {
			$this->assertCount(1, $response->data['results']);

			$health_result = $response->data['results'][0];

			$this->assertSame('Login URL rewriting', $health_result['check']);

			$this->assertSame('Warning', $health_result['status']);

			$this->assertStringContainsString('disabled', $health_result['result']);

			$this->assertStringContainsString('Enable it', $health_result['details']);

			$this->assertSame(
				0,
				$GLOBALS['pshl_test_http_requests'],
				'The health check must not probe any login endpoint while rewriting is disabled.'
			);
		}

		$instance->setValue(null, null);

		unset($GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_capabilities'], $GLOBALS['pshl_test_http_requests']);
	}

	/**
	 * Verify default and private login endpoint references are detected.
	 *
	 * @return void
	 */
	public function test_detects_default_and_private_login_references()
	{
		$found = Diagnostics::find_login_references(
			'<a href="/wp-login.php">Login</a>',
			'https://example.test/wp-login.php',
			'https://example.test/member-login-a1'
		);

		$this->assertContains('Default endpoint', $found);

		$found = Diagnostics::find_login_references(
			'<a href="/member-login-a1">Private</a>',
			'https://example.test/wp-login.php',
			'https://example.test/member-login-a1'
		);

		$this->assertContains('Private URL reference', $found);
	}

	public function test_detects_admin_redirects_to_the_private_login_route()
	{
		$base = 'https://example.test/wp-admin/';

		$this->assertTrue(Diagnostics::redirect_exposes_private_url('https://example.test/secret/?reauth=1', 'https://example.test/secret/', $base));
		$this->assertTrue(Diagnostics::redirect_exposes_private_url('/secret/', 'https://example.test/secret/', $base));
		$this->assertTrue(Diagnostics::redirect_exposes_private_url('/?secret&redirect_to=%2F', 'https://example.test/?secret', $base));
		$this->assertFalse(Diagnostics::redirect_exposes_private_url('/?other', 'https://example.test/?secret', $base));
		$this->assertFalse(Diagnostics::redirect_exposes_private_url('https://other.test/secret/', 'https://example.test/secret/', $base));
	}

	public function test_plain_permalink_reference_requires_private_query_slug()
	{
		$url = 'https://example.test/?secret';

		$this->assertNotContains('Private URL reference', Diagnostics::find_login_references('<a href="/elsewhere">Other</a>', '', $url));
		$this->assertContains('Private URL reference', Diagnostics::find_login_references('<a href="/?secret">Login</a>', '', $url));
		$this->assertContains('Private URL reference', Diagnostics::find_login_references('<a href="/sub/?secret">Login</a>', '', 'https://example.test/sub/?secret'));

		$method = (new ReflectionClass(Diagnostics::class))->getMethod('private_reference_term');

		if (PHP_VERSION_ID < 80100) {
			$method->setAccessible(true);
		}

		$this->assertSame('/?secret', $method->invoke(null, $url));
	}

	public function test_rendered_scan_resumes_when_last_batch_exceeds_time_budget()
	{
		$plugin_class = new ReflectionClass(\PlayfulSparkle\HideLogin\Plugin::class);

		$instance = $plugin_class->getProperty('instance');

		if (PHP_VERSION_ID < 80100) {
			$instance->setAccessible(true);
		}

		$instance->setValue(null, $plugin_class->newInstanceWithoutConstructor());

		$diagnostics = (new ReflectionClass(Diagnostics::class))->newInstanceWithoutConstructor();

		$GLOBALS['pshl_test_options'] = array(\PlayfulSparkle\HideLogin\Plugin::OPTION_LOGIN_SLUG => 'secret');

		$GLOBALS['pshl_test_capabilities'] = array('manage_options');

		$GLOBALS['pshl_test_posts'] = array((object) array('url' => 'https://example.test/page', 'post_password' => ''));

		$GLOBALS['pshl_test_clock'] = 0;

		$_POST = array('stage' => 'rendered', 'cursor' => '0', 'batch' => '25', 'rendered' => '1');

		try {
			$diagnostics->ajax_exposure();

			$this->fail('Expected a JSON response.');
		} catch (PSHL_Test_Json_Response $response) {
			$this->assertFalse($response->data['done']);

			$this->assertSame(1, $response->data['cursor']);
		}

		$_POST['cursor'] = '1';

		$GLOBALS['pshl_test_clock'] = 0;

		try {
			$diagnostics->ajax_exposure();

			$this->fail('Expected a JSON response.');
		} catch (PSHL_Test_Json_Response $response) {
			$this->assertTrue($response->data['done']);

			$this->assertSame(0, $response->data['cursor']);
		}

		$instance->setValue(null, null);

		unset($GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_capabilities'], $GLOBALS['pshl_test_posts'], $GLOBALS['pshl_test_clock']);

		$_POST = array();
	}

	public function test_hidden_diagnostic_pages_keep_separate_capabilities()
	{
		$diagnostics = (new ReflectionClass(Diagnostics::class))->newInstanceWithoutConstructor();

		$GLOBALS['pshl_test_menus'] = array();

		$diagnostics->register_dashboard_page();

		$diagnostics->register_network_dashboard_page();

		$this->assertSame(
			array(
				array('', 'manage_options', Diagnostics::PAGE_SLUG, 'Playful Sparkle Hide Login Diagnostics', 'Playful Sparkle Hide Login Diagnostics'),
				array('', 'manage_network_options', Diagnostics::PAGE_SLUG, 'Playful Sparkle Hide Login Diagnostics', 'Playful Sparkle Hide Login Diagnostics'),
			),
			$GLOBALS['pshl_test_menus']
		);

		unset($GLOBALS['pshl_test_menus']);
	}

	public function test_diagnostic_tabs_indicate_current_page_and_tables_have_captions()
	{
		$diagnostics = (new ReflectionClass(Diagnostics::class))->newInstanceWithoutConstructor();

		$GLOBALS['pshl_test_capabilities'] = array('manage_options');

		foreach (array(
			'health' => 'Login Route Health Check',
			'exposure' => 'Login URL Exposure Scanner',
			'cache' => 'Cache Diagnostics',
		) as $tab => $caption) {
			$_GET['tab'] = $tab;

			ob_start();

			$diagnostics->render_page();

			$html = ob_get_clean();

			$this->assertSame(1, substr_count($html, 'aria-current="page"'));
			$this->assertStringContainsString('<caption class="screen-reader-text">' . $caption . '</caption>', $html);
			$this->assertStringContainsString('id="pshl-' . $tab . '-status" class="pshl-live-status" role="status" aria-live="polite"', $html);
		}

		unset($_GET['tab'], $GLOBALS['pshl_test_capabilities']);
	}

	public function test_default_endpoint_check_tells_the_core_login_screen_from_a_theme_form()
	{
		$diagnostics = (new ReflectionClass(Diagnostics::class))->newInstanceWithoutConstructor();

		$method = (new ReflectionClass(Diagnostics::class))->getMethod('default_health_row');

		if (PHP_VERSION_ID < 80100) {
			$method->setAccessible(true);
		}

		$private_url = 'https://example.test/secret/';

		$theme_form = '<body class="error404"><form id="loginform" action="%s"><input name="log"><input name="wp-submit"></form></body>';

		$core_screen = '<body class="login no-js login-action-login wp-core-ui"><form id="loginform"><input name="log"></form></body>';

		$cases = array(
			array(404, sprintf($theme_form, '/wp-login.php'), 'Passed'),
			array(404, sprintf($theme_form, $private_url), 'Warning'),
			array(404, '<a href="' . $private_url . '">Log in</a>', 'Warning'),
			array(404, $core_screen, 'Failed'),
			array(200, $core_screen, 'Failed'),
			array(200, sprintf($theme_form, '/wp-login.php'), 'Failed'),
			array(404, '<body class="error404"></body>', 'Passed'),
		);

		foreach ($cases as $index => $case) {
			$row = $method->invoke($diagnostics, array('ok' => true, 'status' => $case[0], 'headers' => array(), 'body' => $case[1]), $private_url);

			$this->assertSame($case[2], $row['status'], 'Case ' . $index);
		}
	}

	/**
	 * Verify external, credential-bearing and same-origin URL rules.
	 *
	 * @return void
	 */
	public function test_rejects_external_and_credential_urls()
	{
		$this->assertFalse(Diagnostics::is_same_origin_url('https://external.test/wp-login.php'));
		$this->assertFalse(Diagnostics::is_same_origin_url('https://user@example.test/private-login'));
		$this->assertTrue(Diagnostics::is_same_origin_url('https://example.test/private-login'));
	}

	/**
	 * Verify diagnostics accept configured split home and core origins.
	 *
	 * @return void
	 */
	public function test_accepts_split_home_and_core_origins_but_rejects_external_hosts()
	{
		$GLOBALS['pshl_test_home_url'] = 'https://frontend.test';
		$this->assertTrue(Diagnostics::is_same_origin_url('https://frontend.test/public-page'));
		$this->assertTrue(Diagnostics::is_same_origin_url('https://example.test/wp-login.php'));
		$this->assertFalse(Diagnostics::is_same_origin_url('https://other.test/public-page'));
		unset($GLOBALS['pshl_test_home_url']);
	}

	/**
	 * Verify repeated route values are identified as redirect loops.
	 *
	 * @return void
	 */
	public function test_detects_redirect_repetition()
	{
		$loop = Diagnostics::detect_redirect_loop(
			array(
				'https://example.test/login',
				'https://example.test/404',
				'https://example.test/login',
			)
		);

		$this->assertTrue($loop['loop']);

		$this->assertSame('https://example.test/login', $loop['url']);

		$this->assertFalse(
			Diagnostics::detect_redirect_loop(
				array(
					'https://example.test/login',
					'https://example.test/404',
					'https://example.test/',
				)
			)['loop']
		);
	}

	/**
	 * Verify cache-header names are normalized case-insensitively.
	 *
	 * @return void
	 */
	public function test_normalizes_cache_headers_case_insensitively()
	{
		$headers = Diagnostics::normalize_cache_headers(
			array(
				'X-Cache' => 'MISS',
				'Cache-Control' => 'no-store',
			)
		);

		$this->assertSame('MISS', $headers['x-cache']);
		$this->assertSame('no-store', $headers['cache-control']);
	}

	/**
	 * Verify an already expired Expires header is treated as stale.
	 *
	 * @return void
	 */
	public function test_treats_past_expires_as_not_fresh()
	{
		$rows = Diagnostics::evaluate_cache_headers(
			array('expires' => 'Wed, 11 Jan 1984 05:00:00 GMT')
		);

		$expires_rows = array_values(
			array_filter(
				$rows,
				/**
				 * Select cache findings whose indicator is an Expires header.
				 *
				 * @param array<string, mixed> $row Cache finding.
				 * @return bool True for Expires findings.
				 */
				static function ($row) {
					return 0 === strpos($row['indicator'], 'Expires:');
				}
			)
		);

		$this->assertNotEmpty($expires_rows);
		$this->assertSame('Passed', $expires_rows[0]['status']);
	}

	/**
	 * Verify raw core URLs are built without private-URL filtering.
	 *
	 * @return void
	 */
	public function test_builds_raw_default_login_url_without_private_url_filtering()
	{
		$this->assertSame(
			'http://127.0.0.1/wp-login.php',
			Diagnostics::build_raw_core_url('http://127.0.0.1', '/wp-login.php')
		);
		$this->assertSame(
			'https://example.test/subdirectory/wp-login.php',
			Diagnostics::build_raw_core_url('https://example.test/subdirectory/', 'wp-login.php')
		);
	}

}
