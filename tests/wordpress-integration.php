<?php
/**
 * WordPress integration smoke tests for Playful Sparkle Hide Login.
 * Run inside WordPress with WP-CLI: wp eval-file tests/wordpress-integration.php.
 *
 * @package playful-sparkle-hide-login
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "WordPress is not loaded.\n" );
	exit( 1 );
}

$failures = array();
$assert   = static function ( $condition, $message ) use ( &$failures ) {
	if ( ! $condition ) {
		$failures[] = $message;
	}
};

$assert(
	class_exists( '\PlayfulSparkle\HideLogin\Plugin' ),
	'The Hide Login plugin class is loaded.'
);
$assert(
	false !== has_action( 'plugins_loaded', 'playful_sparkle_hide_login_plugin_loaded' ),
	'The plugins_loaded bootstrap is registered.'
);
$assert(
	\PlayfulSparkle\HideLogin\Plugin::get_instance() instanceof \PlayfulSparkle\HideLogin\Plugin,
	'The plugin singleton initializes successfully.'
);
$assert(
	false !== has_action( 'init', array( \PlayfulSparkle\HideLogin\Plugin::get_instance(), 'init_block_access' ) ),
	'The plugin init hook is registered.'
);

if ( $failures ) {
	fwrite( STDERR, implode( PHP_EOL, $failures ) . PHP_EOL );
	exit( 1 );
}

echo "WordPress integration checks passed.\n";
