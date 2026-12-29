<?php
/** PHPUnit behavior tests for on-demand diagnostics. */

use PHPUnit\Framework\TestCase;
use PlayfulSparkle\HideLogin\Diagnostics;

final class DiagnosticsTest extends TestCase {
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

	public function test_rejects_external_and_credential_urls() {
		$this->assertFalse( Diagnostics::is_same_origin_url( 'https://external.test/wp-login.php' ) );
		$this->assertFalse( Diagnostics::is_same_origin_url( 'https://user@example.test/private-login' ) );
		$this->assertTrue( Diagnostics::is_same_origin_url( 'https://example.test/private-login' ) );
	}

	public function test_accepts_split_home_and_core_origins_but_rejects_external_hosts() {
		$GLOBALS['pshl_test_home_url'] = 'https://frontend.test';
		$this->assertTrue( Diagnostics::is_same_origin_url( 'https://frontend.test/public-page' ) );
		$this->assertTrue( Diagnostics::is_same_origin_url( 'https://example.test/wp-login.php' ) );
		$this->assertFalse( Diagnostics::is_same_origin_url( 'https://other.test/public-page' ) );
		unset( $GLOBALS['pshl_test_home_url'] );
	}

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

	public function test_evaluates_cache_hit_and_missing_cache_headers() {
		$hit = Diagnostics::evaluate_cache_headers(
			array( 'x-cache' => 'HIT', 'cache-control' => 'public, max-age=3600' )
		);
		$this->assertTrue( 1 <= count( $hit ) );
		$this->assertSame( 'Failed', $hit[0]['status'] );

		$missing = Diagnostics::evaluate_cache_headers( array() );
		$statuses = array_column( $missing, 'status' );
		$this->assertContains( 'Warning', $statuses );
	}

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

	public function test_treats_past_expires_as_not_fresh() {
		$rows = Diagnostics::evaluate_cache_headers(
			array( 'expires' => 'Wed, 11 Jan 1984 05:00:00 GMT' )
		);
		$expires_rows = array_values(
			array_filter(
				$rows,
				static function ( $row ) {
					return 0 === strpos( $row['indicator'], 'Expires:' );
				}
			)
		);
		$this->assertNotEmpty( $expires_rows );
		$this->assertSame( 'Passed', $expires_rows[0]['status'] );
	}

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
