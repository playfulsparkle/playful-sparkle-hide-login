<?php
namespace PlayfulSparkle\HideLogin;

function microtime( $as_float = false ) {
	if ( isset( $GLOBALS['pshl_test_clock'] ) ) {
		return $GLOBALS['pshl_test_clock'];
	}
	return \microtime( $as_float );
}
