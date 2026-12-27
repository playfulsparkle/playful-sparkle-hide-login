<?php
/** PHPUnit bootstrap for Playful Sparkle Hide Login tests. */

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

if ( ! function_exists( 'sanitize_title_with_dashes' ) ) {
	function sanitize_title_with_dashes( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9_-]+/', '-', $value );

		return trim( preg_replace( '/-+/', '-', $value ), '-' );
	}
}

if ( ! class_exists( 'WP' ) ) {
	class WP {
		public $public_query_vars = array( 'm', 'p', 'name', 'page_id' );
		public $private_query_vars = array( 'error', 'preview' );
	}
}

require_once dirname( __DIR__ ) . '/classes/singleton.php';
require_once dirname( __DIR__ ) . '/classes/plugin.php';
