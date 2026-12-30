<?php
/**
 * Plugin Name: Playful Sparkle Hide Login
 * Description: Change your WordPress login URL and restrict direct login and admin access for logged-out visitors.
 * Version: 1.0.2
 * Requires at least: 4.1
 * Requires PHP: 7.0
 * Author: Playful Sparkle
 * Author URI: https://playfulsparkle.com/
 * Plugin URI: https://github.com/playfulsparkle/playful-sparkle-hide-login
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: playful-sparkle-hide-login
 * @package PlayfulSparkle\HideLogin
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PLAYFUL_SPARKLE_HIDE_LOGIN_VERSION', '1.0.2' );
define( 'PLAYFUL_SPARKLE_HIDE_LOGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PLAYFUL_SPARKLE_HIDE_LOGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'classes/singleton.php';
require_once PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'classes/plugin.php';
require_once PLAYFUL_SPARKLE_HIDE_LOGIN_DIR . 'classes/diagnostics.php';

register_activation_hook( __FILE__, array( '\PlayfulSparkle\HideLogin\Plugin', 'activate' ) );

add_action( 'plugins_loaded', 'playful_sparkle_hide_login_plugin_loaded' );

/**
 * Boot the plugin after all active plugin files have been loaded.
 *
 * @return void
 */
function playful_sparkle_hide_login_plugin_loaded() {
	\PlayfulSparkle\HideLogin\Plugin::get_instance();

	load_plugin_textdomain(
		'playful-sparkle-hide-login',
		false,
		dirname( PLAYFUL_SPARKLE_HIDE_LOGIN_BASENAME ) . '/languages'
	);
}
