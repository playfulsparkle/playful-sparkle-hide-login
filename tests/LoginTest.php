<?php
/** PHPUnit behavior tests for login path validation and secure URL generation. */

use PHPUnit\Framework\TestCase;
use PlayfulSparkle\HideLogin\Plugin;

/**
 * PHPUnit tests for private-login slug validation and secure suffix generation.
 *
 * @package PlayfulSparkle\HideLogin
 */
final class LoginTest extends TestCase {
	/**
	 * Invoke a non-public plugin method without bootstrapping WordPress.
	 *
	 * @param string $method_name Method name.
	 * @param array  $arguments   Method arguments.
	 * @return mixed
	 */
	private function invoke_plugin_method( $method_name, $arguments = array() ) {
		$reflection = new ReflectionClass( Plugin::class );
		$plugin     = $reflection->newInstanceWithoutConstructor();
		$method     = $reflection->getMethod( $method_name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invokeArgs( $plugin, $arguments );
	}

	/**
	 * Invoke a private static plugin method.
	 *
	 * @param string $method_name Method name.
	 * @return mixed
	 */
	private function invoke_plugin_static_method( $method_name ) {
		$reflection = new ReflectionClass( Plugin::class );
		$method     = $reflection->getMethod( $method_name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( null );
	}

	/**
	 * Verify unsafe and reserved login slugs are normalized or rejected.
	 *
	 * @return void
	 */
	public function test_normalizes_and_rejects_unsafe_login_paths() {
		$this->assertSame( 'member-login', $this->invoke_plugin_method( 'normalize_slug', array( 'Member Login' ) ) );
		$this->assertSame( '', $this->invoke_plugin_method( 'normalize_slug', array( 'login/path' ) ) );
		$this->assertSame( '', $this->invoke_plugin_method( 'normalize_slug', array( 'login?redirect=1' ) ) );
		$this->assertSame( '', $this->invoke_plugin_method( 'normalize_slug', array( 'wp-login' ) ) );
		$this->assertSame( '', $this->invoke_plugin_method( 'normalize_slug', array( 'wp-admin' ) ) );
	}

	/**
	 * Verify login and decoy settings must form a distinct valid pair.
	 *
	 * @return void
	 */
	public function test_validates_login_and_decoy_paths_as_a_pair() {
		$login_slug = 'member-login-' . bin2hex( random_bytes( 16 ) );

		$this->assertTrue( $this->invoke_plugin_method( 'is_valid_settings_pair', array( $login_slug, 'not-found' ) ) );
		$this->assertFalse( $this->invoke_plugin_method( 'is_valid_settings_pair', array( 'same-path', 'same-path' ) ) );
		$this->assertFalse( $this->invoke_plugin_method( 'is_valid_settings_pair', array( 'wp-login', 'not-found' ) ) );
		$this->assertFalse( $this->invoke_plugin_method( 'is_valid_settings_pair', array( 'member-login', 'wp-admin' ) ) );
	}

	/**
	 * Verify secure suffixes contain 128 bits of hex-encoded randomness.
	 *
	 * @return void
	 */
	public function test_generates_url_safe_128_bit_suffix_and_login_path() {
		$suffix = $this->invoke_plugin_static_method( 'generate_secure_login_suffix' );
		$slug   = $this->invoke_plugin_static_method( 'generate_secure_login_slug' );

		$this->assertSame( 32, strlen( $suffix ) );
		$this->assertSame( 1, preg_match( '/^[a-f0-9]{32}$/D', $suffix ) );
		$this->assertSame( 1, preg_match( '/^login-[a-f0-9]{32}$/D', $slug ) );
	}

	/**
	 * Verify homepage redirect selection is detected from POST data.
	 *
	 * @return void
	 */
	public function test_detects_homepage_destination_from_submission() {
		$_POST[ Plugin::OPTION_REDIRECT_DESTINATION ] = 'homepage';
		$this->assertTrue(
			$this->invoke_plugin_method(
				'is_submitted_redirect_destination_homepage',
				array()
			)
		);

		$_POST[ Plugin::OPTION_REDIRECT_DESTINATION ] = 'custom';
		$this->assertFalse(
			$this->invoke_plugin_method(
				'is_submitted_redirect_destination_homepage',
				array()
			)
		);

		unset( $_POST[ Plugin::OPTION_REDIRECT_DESTINATION ] );
	}

}
