<?php
/** PHPUnit behavior tests for on-demand diagnostics. */

use PHPUnit\Framework\TestCase;
use PlayfulSparkle\HideLogin\Diagnostics;

/**
 * PHPUnit tests for login-route and cache diagnostics.
 *
 * @package PlayfulSparkle\HideLogin
 */
final class DiagnosticsTest extends TestCase {
	/**
	 * Verify default and private login endpoint references are detected.
	 *
	 * @return void
	 */
	public function test_detects_default_and_private_login_references() {
		$found = Diagnostics::find_login_references(
			'<a href="/wp-login.php">Login</a>',
			'https://example.test/wp-login.php',
			'https://example.test/member-login-a1'
		);
		$this->assertContains( 'Default endpoint', $found );
		$this->assertSame( 'Default endpoint', $found[0] );

		$found = Diagnostics::find_login_references(
			'<a href="/member-login-a1">Private</a>',
			'https://example.test/wp-login.php',
			'https://example.test/member-login-a1'
		);
		$this->assertContains( 'Private URL reference', $found );
	}

	/**
	 * Verify external, credential-bearing and same-origin URL rules.
	 *
	 * @return void
	 */
	public function test_rejects_external_and_credential_urls() {
		$this->assertFalse( Diagnostics::is_same_origin_url( 'https://external.test/wp-login.php' ) );
		$this->assertFalse( Diagnostics::is_same_origin_url( 'https://user@example.test/private-login' ) );
		$this->assertTrue( Diagnostics::is_same_origin_url( 'https://example.test/private-login' ) );
	}

	/**
	 * Verify diagnostics accept configured split home and core origins.
	 *
	 * @return void
	 */
	public function test_accepts_split_home_and_core_origins_but_rejects_external_hosts() {
		$GLOBALS['pshl_test_home_url'] = 'https://frontend.test';
		$this->assertTrue( Diagnostics::is_same_origin_url( 'https://frontend.test/public-page' ) );
		$this->assertTrue( Diagnostics::is_same_origin_url( 'https://example.test/wp-login.php' ) );
		$this->assertFalse( Diagnostics::is_same_origin_url( 'https://other.test/public-page' ) );
		unset( $GLOBALS['pshl_test_home_url'] );
	}

	/**
	 * Verify repeated route values are identified as redirect loops.
	 *
	 * @return void
	 */
	public function test_detects_redirect_repetition() {
		$loop = Diagnostics::detect_redirect_loop(
			array(
				'https://example.test/login',
				'https://example.test/404',
				'https://example.test/login',
			)
		);
		$this->assertTrue( $loop['loop'] );
		$this->assertSame( 'https://example.test/login', $loop['url'] );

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
	public function test_normalizes_cache_headers_case_insensitively() {
		$headers = Diagnostics::normalize_cache_headers(
			array(
				'X-Cache'       => 'MISS',
				'Cache-Control' => 'no-store',
			)
		);
		$this->assertSame( 'MISS', $headers['x-cache'] );
		$this->assertSame( 'no-store', $headers['cache-control'] );
	}

	/**
	 * Verify an already expired Expires header is treated as stale.
	 *
	 * @return void
	 */
	public function test_treats_past_expires_as_not_fresh() {
		$rows = Diagnostics::evaluate_cache_headers(
			array( 'expires' => 'Wed, 11 Jan 1984 05:00:00 GMT' )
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
				static function ( $row ) {
					return 0 === strpos( $row['indicator'], 'Expires:' );
				}
			)
		);
		$this->assertNotEmpty( $expires_rows );
		$this->assertSame( 'Passed', $expires_rows[0]['status'] );
	}

	/**
	 * Verify raw core URLs are built without private-URL filtering.
	 *
	 * @return void
	 */
	public function test_builds_raw_default_login_url_without_private_url_filtering() {
		$this->assertSame(
			'http://127.0.0.1/wp-login.php',
			Diagnostics::build_raw_core_url( 'http://127.0.0.1', '/wp-login.php' )
		);
		$this->assertSame(
			'https://example.test/subdirectory/wp-login.php',
			Diagnostics::build_raw_core_url( 'https://example.test/subdirectory/', 'wp-login.php' )
		);
	}

	/**
	 * Verify uninstall cleanup uses the plugin-owned dismissal transient key.
	 *
	 * @return void
	 */
	public function test_uninstall_uses_the_plugin_dismissal_transient_key() {
		$uninstall = file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );
		$this->assertIsString( $uninstall );
		$this->assertStringContainsString(
			"delete_site_transient( 'playful_sparkle_hide_login_disable_notice_warning_comments' );",
			$uninstall
		);
		$this->assertStringNotContainsString(
			"delete_site_transient( 'disable-notice-warning-comments' );",
			$uninstall
		);
	}
}
