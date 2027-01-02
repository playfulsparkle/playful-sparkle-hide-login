<?php
/**
 * HTTP integration checks against an isolated WordPress test installation.
 *
 * Usage: php tests/wordpress-http.php <site-url> <login-slug> <reset-key>
 */

if ( $argc !== 4 && ! ( 3 === $argc && 'disabled' === $argv[2] ) ) {
	fwrite( STDERR, "Expected site URL and disabled, or site URL, private login slug, and reset key.\n" );
	exit( 1 );
}

$base = rtrim( $argv[1], '/' );
$slug = $argv[2];
$key  = isset( $argv[3] ) ? $argv[3] : '';

function pshl_http_request( $url, $headers = array() ) {
	$context = stream_context_create(
		array(
			'http' => array(
				'ignore_errors'   => true,
				'follow_location' => 0,
				'timeout'         => 10,
				'header'          => implode( "\r\n", $headers ),
			),
		)
	);
	$body = file_get_contents( $url, false, $context );
	if ( false === $body || empty( $http_response_header ) ) {
		throw new RuntimeException( 'HTTP request failed.' );
	}
	$headers = array();
	foreach ( $http_response_header as $line ) {
		if ( false !== strpos( $line, ':' ) ) {
			list( $name, $value ) = explode( ':', $line, 2 );
			$headers[ strtolower( $name ) ][] = trim( $value );
		}
	}
	preg_match( '#^HTTP/\S+\s+(\d+)#', $http_response_header[0], $match );
	if ( empty( $match[1] ) ) {
		throw new RuntimeException( 'Missing HTTP response status.' );
	}
	return array( 'status' => (int) $match[1], 'headers' => $headers, 'body' => $body );
}

function pshl_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

try {
	if ( 'disabled' === $slug && 3 === $argc ) {
		$default = pshl_http_request( $base . '/wp-login.php' );
		pshl_assert( 200 === $default['status'] && false !== strpos( $default['body'], 'id="loginform"' ), 'The standard login form is unavailable while rewriting is disabled.' );
		$admin = pshl_http_request( $base . '/wp-admin/' );
		$location = isset( $admin['headers']['location'][0] ) ? $admin['headers']['location'][0] : '';
		pshl_assert( $admin['status'] >= 300 && $admin['status'] < 400 && false !== strpos( $location, 'wp-login.php' ), 'Admin did not redirect to the standard login while rewriting is disabled.' );
		echo "Disabled WordPress login checks passed.\n";
		exit( 0 );
	}

	$private_url = $base . '/?' . rawurlencode( $slug );
	$default = pshl_http_request( $base . '/wp-login.php' );
	pshl_assert( $default['status'] < 500 && false === strpos( $default['body'], 'id="loginform"' ), 'Default login exposed a form or returned a server error.' );

	$admin = pshl_http_request( $base . '/wp-admin/' );
	$admin_location = isset( $admin['headers']['location'][0] ) ? $admin['headers']['location'][0] : '';
	pshl_assert( $admin['status'] >= 300 && $admin['status'] < 400 && '' !== $admin_location, 'Logged-out administration did not redirect.' );
	pshl_assert( false === strpos( $admin_location, $slug ), 'Administration redirect exposed the private login URL.' );

	$login = pshl_http_request( $private_url );
	pshl_assert( 200 === $login['status'] && false !== strpos( $login['body'], 'id="loginform"' ), 'Private login did not serve the login form.' );

	$recovery = pshl_http_request( $private_url . '&action=lostpassword' );
	pshl_assert( 200 === $recovery['status'] && false !== strpos( $recovery['body'], 'id="lostpasswordform"' ), 'Password recovery form was unavailable.' );

	$reset = pshl_http_request( $private_url . '&action=rp&key=' . rawurlencode( $key ) . '&login=admin' );
	$location = isset( $reset['headers']['location'][0] ) ? $reset['headers']['location'][0] : '';
	$cookies = isset( $reset['headers']['set-cookie'] ) ? $reset['headers']['set-cookie'] : array();
	$reset_cookie = '';
	foreach ( $cookies as $cookie ) {
		if ( 0 === strpos( $cookie, 'wp-resetpass-' ) ) {
			$reset_cookie = explode( ';', $cookie, 2 )[0];
			break;
		}
	}
	pshl_assert( $reset['status'] >= 300 && $reset['status'] < 400 && '' !== $location && '' !== $reset_cookie, 'Password reset did not issue its cookie and redirect.' );
	if ( '/' === substr( $location, 0, 1 ) ) {
		$location = $base . $location;
	}
	pshl_assert( 0 === strpos( $location, $base . '/' ), 'Password reset redirected outside the test site.' );
	$form = pshl_http_request( $location, array( 'Cookie: ' . $reset_cookie, 'Referer: ' . $base . '/wp-login.php' ) );
	pshl_assert( 200 === $form['status'] && false !== strpos( $form['body'], 'id="resetpassform"' ), 'Valid reset link did not reach the password reset form.' );
	pshl_assert( preg_match( '/<form[^>]+id="resetpassform"[^>]+action="([^"]+)"/', $form['body'], $match ) === 1, 'Password reset form action was missing.' );
	$action = html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
	pshl_assert( false === strpos( $action, 'wp-login.php' ) && false !== strpos( $action, $slug ), 'Password reset form action did not use the private route.' );

	echo "WordPress HTTP integration checks passed.\n";
} catch ( RuntimeException $error ) {
	fwrite( STDERR, $error->getMessage() . PHP_EOL );
	exit( 1 );
}
