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

	public function test_single_site_blog_setting_uses_regular_site_options() {
		$GLOBALS['pshl_test_multisite'] = false;
		$GLOBALS['pshl_test_options'] = array( Plugin::OPTION_ENABLED => '1' );
		$this->assertSame( '1', $this->invoke_plugin_method( 'get_blog_setting_option', array( 1, Plugin::OPTION_ENABLED, null ) ) );
		$this->assertTrue( $this->invoke_plugin_method( 'is_login_rewrite_enabled', array( 1 ) ) );
		unset( $GLOBALS['pshl_test_multisite'], $GLOBALS['pshl_test_options'] );
	}

	public function test_activation_and_reactivation_disable_rewriting() {
		$GLOBALS['pshl_test_options'] = array();
		Plugin::activate();
		$this->assertSame( '0', $GLOBALS['pshl_test_options'][ Plugin::OPTION_ENABLED ] );
		$this->assertNotEmpty( $GLOBALS['pshl_test_options'][ Plugin::OPTION_LOGIN_SLUG ] );
		$this->assertFalse( $this->invoke_plugin_method( 'is_login_rewrite_enabled' ) );
		$GLOBALS['pshl_test_options'][ Plugin::OPTION_ENABLED ] = '1';
		Plugin::activate();
		$this->assertSame( '0', $GLOBALS['pshl_test_options'][ Plugin::OPTION_ENABLED ] );
		unset( $GLOBALS['pshl_test_options'] );
	}

	public function test_network_defaults_and_site_overrides_and_legacy_installations() {
		$GLOBALS['pshl_test_multisite'] = true;
		$GLOBALS['pshl_test_options'] = array();
		$GLOBALS['pshl_test_network_options'] = array(
			'active_sitewide_plugins' => array( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME => 1 ),
		);
		Plugin::activate( true );
		$this->assertSame( '0', $GLOBALS['pshl_test_network_options'][ Plugin::OPTION_ENABLED ] );
		$this->assertFalse( $this->invoke_plugin_method( 'is_login_rewrite_enabled' ) );
		$GLOBALS['pshl_test_network_options'][ Plugin::OPTION_ENABLED ] = '1';
		$this->assertTrue( $this->invoke_plugin_method( 'is_login_rewrite_enabled' ) );
		$GLOBALS['pshl_test_options'][ Plugin::OPTION_ENABLED ] = '0';
		$this->assertFalse( $this->invoke_plugin_method( 'is_login_rewrite_enabled' ) );
		$GLOBALS['pshl_test_blogs'][2]['options'][ Plugin::OPTION_ENABLED ] = '1';
		$this->assertTrue( $this->invoke_plugin_method( 'is_login_rewrite_enabled', array( 2 ) ) );
		$GLOBALS['pshl_test_network_options'][ Plugin::OPTION_ENABLED ] = '0';
		$this->assertFalse( $this->invoke_plugin_method( 'is_login_rewrite_enabled', array( 2 ) ) );
		$GLOBALS['pshl_test_network_options'][ Plugin::OPTION_ENABLED ] = '1';
		Plugin::activate( true );
		$this->assertFalse( $this->invoke_plugin_method( 'is_login_rewrite_enabled', array( 2 ) ) );
		$this->assertSame( '1', $GLOBALS['pshl_test_blogs'][2]['options'][ Plugin::OPTION_ENABLED ] );
		unset( $GLOBALS['pshl_test_network_options'][ Plugin::OPTION_ENABLED ], $GLOBALS['pshl_test_options'][ Plugin::OPTION_ENABLED ] );
		$this->assertTrue( $this->invoke_plugin_method( 'is_login_rewrite_enabled' ) );
		unset( $GLOBALS['pshl_test_multisite'], $GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_network_options'], $GLOBALS['pshl_test_blogs'] );
	}

	public function test_disabled_routing_hooks_and_url_rewrites() {
		$GLOBALS['pshl_test_options'] = array(
			Plugin::OPTION_ENABLED => '0',
			Plugin::OPTION_LOGIN_SLUG => 'secret',
			'permalink_structure' => '/%postname%/',
		);
		$GLOBALS['pshl_test_hooks'] = array();
		$this->invoke_plugin_method( 'register_core_hooks' );
		$this->assertArrayNotHasKey( 'wp_loaded', $GLOBALS['pshl_test_hooks'] );
		$this->assertArrayNotHasKey( 'plugins_loaded', $GLOBALS['pshl_test_hooks'] );
		$url = 'https://example.test/wp-login.php';
		$this->assertSame( $url, $this->invoke_plugin_method( 'filter_wp_login_php', array( $url, null, null, true ) ) );
		$GLOBALS['pshl_test_options'][ Plugin::OPTION_ENABLED ] = '1';
		$this->invoke_plugin_method( 'register_core_hooks' );
		$this->assertArrayHasKey( 'wp_loaded', $GLOBALS['pshl_test_hooks'] );
		$this->assertSame( 'https://example.test/secret/', $this->invoke_plugin_method( 'filter_wp_login_php', array( $url, null, null, true ) ) );
		unset( $GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_hooks'], $GLOBALS['pshl_test_removed_hooks'] );
	}

	public function test_disabled_network_prevents_site_rewrite_and_preserves_choice_in_form() {
		$GLOBALS['pshl_test_multisite'] = true;
		$GLOBALS['pshl_test_options'] = array( Plugin::OPTION_ENABLED => '1' );
		$GLOBALS['pshl_test_network_options'] = array(
			'active_sitewide_plugins' => array( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME => 1 ),
			Plugin::OPTION_ENABLED => '0',
		);
		ob_start();
		$this->invoke_plugin_method( 'enabled_input' );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'disabled="disabled"', $html );
		$this->assertStringNotContainsString( 'type="hidden"', $html );
		$this->assertStringContainsString( 'saved site preference is retained', $html );
		$this->assertFalse( $this->invoke_plugin_method( 'is_login_rewrite_enabled' ) );
		unset( $GLOBALS['pshl_test_multisite'], $GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_network_options'] );
	}

	public function test_cross_site_urls_and_welcome_emails_respect_disabled_site() {
		$GLOBALS['pshl_test_multisite'] = true;
		$GLOBALS['pshl_test_options'] = array( Plugin::OPTION_ENABLED => '1', Plugin::OPTION_LOGIN_SLUG => 'current-secret' );
		$GLOBALS['pshl_test_network_options'] = array(
			'active_sitewide_plugins' => array( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME => 1 ),
			Plugin::OPTION_ENABLED => '1',
		);
		$GLOBALS['pshl_test_blogs'][2] = array(
			'siteurl' => 'https://example.test/new-site',
			'options' => array( Plugin::OPTION_ENABLED => '0', Plugin::OPTION_LOGIN_SLUG => 'new-secret' ),
		);
		$url = 'https://example.test/new-site/wp-login.php';
		$this->assertSame( $url, $this->invoke_plugin_method( 'site_url', array( $url, 'wp-login.php', null, 2 ) ) );
		$this->assertSame( 'Login: ' . $url, $this->invoke_plugin_method( 'welcome_email', array( 'Login: ' . $url, 2 ) ) );
		$this->assertSame( array( 'backend' => 'original' ), $this->invoke_plugin_method( 'manage_sites_action_links', array( array( 'backend' => 'original' ), 2, 'new-site' ) ) );
		unset( $GLOBALS['pshl_test_multisite'], $GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_network_options'], $GLOBALS['pshl_test_blogs'] );
	}

	public function test_enabling_requires_valid_submitted_slugs_but_disabling_is_always_allowed() {
		$GLOBALS['pshl_test_options'] = array( Plugin::OPTION_ENABLED => '0', Plugin::OPTION_LOGIN_SLUG => 'secret' );
		$_POST[ Plugin::OPTION_LOGIN_SLUG ] = 'same';
		$_POST[ Plugin::OPTION_REDIRECT_SLUG ] = 'same';
		$this->assertSame( '0', $this->invoke_plugin_method( 'sanitize_enabled', array( '1' ) ) );
		$this->assertNotEmpty( $GLOBALS['pshl_test_settings_errors'] );
		$_POST[ Plugin::OPTION_REDIRECT_SLUG ] = 'not-found';
		$this->assertSame( '1', $this->invoke_plugin_method( 'sanitize_enabled', array( '1' ) ) );
		$this->assertSame( '0', $this->invoke_plugin_method( 'sanitize_enabled', array( '0' ) ) );
		unset( $_POST[ Plugin::OPTION_LOGIN_SLUG ], $_POST[ Plugin::OPTION_REDIRECT_SLUG ], $GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_settings_errors'] );
	}

	public function test_network_enable_save_and_invalid_submission() {
		$GLOBALS['pshl_test_capabilities'] = array( 'manage_network_options' );
		$GLOBALS['pshl_test_options'] = array( Plugin::OPTION_LOGIN_SLUG => 'secret' );
		$GLOBALS['pshl_test_network_options'] = array( Plugin::OPTION_LOGIN_SLUG => 'secret', Plugin::OPTION_ENABLED => '0' );
		$_POST[ Plugin::OPTION_LOGIN_SLUG ] = 'same';
		$_POST[ Plugin::OPTION_REDIRECT_SLUG ] = 'same';
		$_POST[ Plugin::OPTION_ENABLED ] = '1';
		$this->invoke_plugin_method( 'update_wpmu_options' );
		$this->assertSame( '0', $GLOBALS['pshl_test_network_options'][ Plugin::OPTION_ENABLED ] );
		$_POST[ Plugin::OPTION_REDIRECT_SLUG ] = 'not-found';
		$this->invoke_plugin_method( 'update_wpmu_options' );
		$this->assertSame( '1', $GLOBALS['pshl_test_network_options'][ Plugin::OPTION_ENABLED ] );
		$_POST[ Plugin::OPTION_REDIRECT_SLUG ] = 'same';
		unset( $_POST[ Plugin::OPTION_ENABLED ] );
		$this->invoke_plugin_method( 'update_wpmu_options' );
		$this->assertSame( '0', $GLOBALS['pshl_test_network_options'][ Plugin::OPTION_ENABLED ] );
		unset( $_POST[ Plugin::OPTION_LOGIN_SLUG ], $_POST[ Plugin::OPTION_REDIRECT_SLUG ], $GLOBALS['pshl_test_capabilities'], $GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_network_options'], $GLOBALS['pshl_test_transients'] );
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
		$login_slug = 'member-login-1234567890abcdef1234567890abcdef';

		$this->assertTrue( $this->invoke_plugin_method( 'is_valid_settings_pair', array( $login_slug, 'not-found' ) ) );
		$this->assertFalse( $this->invoke_plugin_method( 'is_valid_settings_pair', array( 'same-path', 'same-path' ) ) );
		$this->assertFalse( $this->invoke_plugin_method( 'is_valid_settings_pair', array( 'wp-login', 'not-found' ) ) );
		$this->assertFalse( $this->invoke_plugin_method( 'is_valid_settings_pair', array( 'member-login', 'wp-admin' ) ) );
	}

	/**
	 * Verify generated suffixes and login paths have the expected format.
	 *
	 * @return void
	 */
	public function test_generates_url_safe_suffix_and_login_path() {
		$suffix = $this->invoke_plugin_static_method( 'generate_secure_login_suffix' );
		$slug   = $this->invoke_plugin_static_method( 'generate_secure_login_slug' );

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

	public function test_privacy_confirmation_email_uses_public_endpoint_for_all_permalink_styles() {
		$GLOBALS['pshl_test_options'] = array(
			Plugin::OPTION_LOGIN_SLUG => 'secret-login',
			'siteurl' => 'https://example.test/subdirectory',
		);
		$reflection = new ReflectionClass( Plugin::class );
		$plugin = $reflection->newInstanceWithoutConstructor();
		$query = 'action=confirmaction&request_id=42&confirm_key=a%2Bb';

		foreach ( array(
			'https://example.test/subdirectory/secret-login/?' . $query,
			'https://example.test/subdirectory/secret-login?' . $query,
			'https://example.test/subdirectory/?secret-login&' . $query,
			'https://example.test/subdirectory/?' . $query . '&secret-login=',
		) as $url ) {
			$this->assertSame(
				'https://example.test/subdirectory/wp-login.php?' . $query,
				$plugin->user_request_action_email_content( '###CONFIRM_URL###', array( 'confirm_url' => $url ) )
			);
		}
		unset( $GLOBALS['pshl_test_options'] );
	}

	public function test_settings_warning_explains_public_login_disclosure() {
		ob_start();
		$this->invoke_plugin_method( 'render_public_login_warning' );
		$warning = ob_get_clean();
		$this->assertStringContainsString( 'Public login links', $warning );
		$this->assertStringContainsString( 'reveal the private login URL', $warning );
	}

	public function test_generator_status_region_exists_before_updates() {
		ob_start();
		$this->invoke_plugin_method( 'render_login_slug_generator_notice' );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'role="status" aria-live="polite"', $html );
		$this->assertStringNotContainsString( 'hidden', $html );
	}

	public function test_network_ajax_requires_multisite_and_network_capability() {
		$_POST['network'] = '1';
		$GLOBALS['pshl_test_multisite'] = true;
		$GLOBALS['pshl_test_capabilities'] = array( 'manage_options' );
		$this->assertFalse( Plugin::can_manage_ajax_context() );
		$GLOBALS['pshl_test_capabilities'] = array( 'manage_network_options' );
		$this->assertTrue( Plugin::can_manage_ajax_context() );
		$GLOBALS['pshl_test_multisite'] = false;
		$this->assertFalse( Plugin::can_manage_ajax_context() );
		unset( $_POST['network'], $GLOBALS['pshl_test_multisite'] );
		$GLOBALS['pshl_test_capabilities'] = array( 'manage_options' );
		$this->assertTrue( Plugin::can_manage_ajax_context() );
		unset( $GLOBALS['pshl_test_capabilities'] );
	}

	public function test_plain_permalink_rewrite_preserves_encoded_query_values() {
		foreach ( array( 'john%20doe', 'a%26b', 'a%2Bb' ) as $login ) {
			$this->assertSame(
				'https://example.test/sub/?action=rp&login=' . $login . '&secret#fragment',
				$this->invoke_plugin_method( 'replace_login_endpoint', array( 'https://example.test/sub/wp-login.php?action=rp&login=' . $login . '#fragment', 'secret' ) )
			);
		}
	}

	public function test_core_directories_and_rest_route_are_reserved() {
		foreach ( array( 'wp-content', 'wp-includes', 'wp-json' ) as $slug ) {
			$this->assertTrue( $this->invoke_plugin_method( 'is_reserved_slug', array( $slug ) ) );
		}
	}

	public function test_warns_when_login_slug_matches_existing_content() {
		$GLOBALS['pshl_test_post_slugs'] = array( 'existing-page' );
		ob_start();
		$this->invoke_plugin_method( 'render_login_content_warning', array( 'existing-page' ) );
		$this->assertStringContainsString( 'existing page or post', ob_get_clean() );
		ob_start();
		$this->invoke_plugin_method( 'render_login_content_warning', array( 'available' ) );
		$this->assertSame( '', ob_get_clean() );
		unset( $GLOBALS['pshl_test_post_slugs'] );
	}

	public function test_invalid_network_settings_error_survives_redirect_for_the_saving_user() {
		$GLOBALS['pshl_test_capabilities'] = array( 'manage_network_options' );
		$GLOBALS['pshl_test_options'] = array( Plugin::OPTION_LOGIN_SLUG => 'existing-login' );
		$GLOBALS['pshl_test_network_options'] = array( Plugin::OPTION_LOGIN_SLUG => 'existing-login' );
		$_POST[ Plugin::OPTION_LOGIN_SLUG ] = 'same';
		$_POST[ Plugin::OPTION_REDIRECT_SLUG ] = 'same';
		$this->invoke_plugin_method( 'update_wpmu_options' );
		$GLOBALS['pshl_test_settings_errors'] = array();
		$GLOBALS['pshl_test_user_id'] = 2;
		$this->invoke_plugin_method( 'restore_network_settings_error' );
		$this->assertEmpty( $GLOBALS['pshl_test_settings_errors'] );
		$GLOBALS['pshl_test_user_id'] = 1;
		$this->invoke_plugin_method( 'restore_network_settings_error' );
		$this->assertCount( 1, $GLOBALS['pshl_test_settings_errors'] );
		$this->invoke_plugin_method( 'update_wpmu_options' );
		$_POST[ Plugin::OPTION_REDIRECT_SLUG ] = 'different';
		$this->invoke_plugin_method( 'update_wpmu_options' );
		$this->invoke_plugin_method( 'restore_network_settings_error' );
		$this->assertCount( 1, $GLOBALS['pshl_test_settings_errors'] );
		$this->invoke_plugin_method( 'restore_network_settings_error' );
		$this->assertCount( 1, $GLOBALS['pshl_test_settings_errors'] );
		unset( $_POST[ Plugin::OPTION_LOGIN_SLUG ], $_POST[ Plugin::OPTION_REDIRECT_SLUG ], $GLOBALS['pshl_test_capabilities'], $GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_network_options'], $GLOBALS['pshl_test_user_id'], $GLOBALS['pshl_test_settings_errors'], $GLOBALS['pshl_test_transients'] );
	}

	public function test_welcome_email_uses_new_sites_login_slug_and_permalink_style() {
		$GLOBALS['pshl_test_options'] = array( Plugin::OPTION_LOGIN_SLUG => 'current-secret' );
		$GLOBALS['pshl_test_blogs'][2] = array(
			'siteurl' => 'https://example.test/new-site',
			'options' => array( Plugin::OPTION_LOGIN_SLUG => 'new-secret' ),
		);
		foreach ( array(
			'/%postname%/' => 'https://example.test/new-site/new-secret/',
			'/%postname%' => 'https://example.test/new-site/new-secret',
			'' => 'https://example.test/new-site/?new-secret',
		) as $structure => $expected ) {
			$GLOBALS['pshl_test_blogs'][2]['options']['permalink_structure'] = $structure;
			$this->assertSame(
				'Login: ' . $expected,
				$this->invoke_plugin_method( 'welcome_email', array( 'Login: https://example.test/new-site/wp-login.php', 2 ) )
			);
			$this->assertSame( 'current-secret', $GLOBALS['pshl_test_options'][ Plugin::OPTION_LOGIN_SLUG ] );
		}
		unset( $GLOBALS['pshl_test_options'], $GLOBALS['pshl_test_blogs'], $GLOBALS['pshl_test_site_url'], $GLOBALS['pshl_test_previous_blog'] );
	}

	public function test_reset_link_rewrite_does_not_depend_on_referer() {
		$GLOBALS['pshl_test_options'] = array(
			Plugin::OPTION_LOGIN_SLUG => 'secret',
			'permalink_structure' => '/%postname%/',
		);
		$GLOBALS['pagenow'] = 'wp-login.php';
		$_SERVER['HTTP_REFERER'] = 'https://example.test/wp-login.php?action=lostpassword';
		$url = 'https://example.test/wp-login.php?action=rp&key=abc&login=a%2Bb';
		$this->assertSame(
			'https://example.test/secret/?action=rp&key=abc&login=a%2Bb',
			$this->invoke_plugin_method( 'filter_wp_login_php', array( $url, null, null, true ) )
		);
		unset( $_SERVER['HTTP_REFERER'], $GLOBALS['pshl_test_options'], $GLOBALS['pagenow'] );
	}

	public function test_postpass_exception_requires_the_exact_core_request() {
		$reflection = new ReflectionClass( Plugin::class );
		$plugin = $reflection->newInstanceWithoutConstructor();
		$flag = $reflection->getProperty( 'wp_login_php' );
		$method = $reflection->getMethod( 'is_post_password_request' );
		if ( PHP_VERSION_ID < 80100 ) {
			$flag->setAccessible( true );
			$method->setAccessible( true );
		}
		$flag->setValue( $plugin, true );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_REQUEST = array( 'action' => 'postpass' );
		$_POST = array( 'post_password' => 'example' );
		$_GET = array();
		$this->assertTrue( $method->invoke( $plugin ) );
		$_REQUEST['action'] = 'postpass-extra';
		$this->assertFalse( $method->invoke( $plugin ) );
		$_REQUEST['action'] = 'postpass';
		$_GET['key'] = 'reset';
		$this->assertFalse( $method->invoke( $plugin ) );
		unset( $_GET['key'] );
		$_GET['checkemail'] = '1';
		$this->assertFalse( $method->invoke( $plugin ) );
		$_GET = array();
		$_POST = array();
		$_REQUEST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
	}

	public function test_logged_in_private_login_respects_reauth_and_interim_requests() {
		$_REQUEST = array();
		$this->assertTrue( $this->invoke_plugin_method( 'should_redirect_logged_in_login' ) );
		$_REQUEST['reauth'] = '1';
		$this->assertFalse( $this->invoke_plugin_method( 'should_redirect_logged_in_login' ) );
		$_REQUEST = array( 'interim-login' => '1' );
		$this->assertFalse( $this->invoke_plugin_method( 'should_redirect_logged_in_login' ) );
		$_REQUEST = array( 'action' => 'logout' );
		$this->assertFalse( $this->invoke_plugin_method( 'should_redirect_logged_in_login' ) );
		$_REQUEST = array();
	}

	public function test_uninstall_deletes_redirect_destination_from_site_and_network() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}
		$GLOBALS['pshl_test_uninstall'] = true;
		$GLOBALS['pshl_test_deleted_options'] = array();
		$GLOBALS['pshl_test_deleted_site_transients'] = array();
		$GLOBALS['pshl_test_multisite'] = false;
		include dirname( __DIR__ ) . '/uninstall.php';
		$this->assertContains( array( 0, Plugin::OPTION_REDIRECT_DESTINATION ), $GLOBALS['pshl_test_deleted_options'] );
		$this->assertContains( array( 0, Plugin::OPTION_ENABLED ), $GLOBALS['pshl_test_deleted_options'] );
		$this->assertSame( array( Plugin::DISMISSIBLE_NOTICE_WARNING_COMMENTS ), $GLOBALS['pshl_test_deleted_site_transients'] );
		$GLOBALS['pshl_test_deleted_options'] = array();
		$GLOBALS['pshl_test_deleted_network_options'] = array();
		$GLOBALS['pshl_test_deleted_site_transients'] = array();
		$GLOBALS['pshl_test_multisite'] = true;
		include dirname( __DIR__ ) . '/uninstall.php';
		$this->assertSame( array( Plugin::DISMISSIBLE_NOTICE_WARNING_COMMENTS ), $GLOBALS['pshl_test_deleted_site_transients'] );
		$this->assertContains( Plugin::OPTION_REDIRECT_DESTINATION, $GLOBALS['pshl_test_deleted_network_options'] );
		$this->assertContains( Plugin::OPTION_ENABLED, $GLOBALS['pshl_test_deleted_network_options'] );
		$this->assertContains( array( 1, Plugin::OPTION_ENABLED ), $GLOBALS['pshl_test_deleted_options'] );
		$this->assertContains( array( 2, Plugin::OPTION_ENABLED ), $GLOBALS['pshl_test_deleted_options'] );
		$this->assertContains( array( 1, Plugin::OPTION_REDIRECT_DESTINATION ), $GLOBALS['pshl_test_deleted_options'] );
		$this->assertContains( array( 2, Plugin::OPTION_REDIRECT_DESTINATION ), $GLOBALS['pshl_test_deleted_options'] );
		unset( $GLOBALS['pshl_test_uninstall'], $GLOBALS['pshl_test_uninstall_blog'], $GLOBALS['pshl_test_deleted_options'], $GLOBALS['pshl_test_deleted_network_options'], $GLOBALS['pshl_test_deleted_site_transients'], $GLOBALS['pshl_test_multisite'] );
	}

}
