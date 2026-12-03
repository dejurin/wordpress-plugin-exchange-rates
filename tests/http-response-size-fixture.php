<?php
/** Loopback-only HTTP server fixture for disposable WordPress size tests. */
if ( '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) || ! isset( $_SERVER['REMOTE_ADDR'] )
	|| ! in_array( $_SERVER['REMOTE_ADDR'], array( '127.0.0.1', '::1' ), true ) ) {
	http_response_code( 403 );
	exit;
}
$bytes = isset( $_GET['bytes'] ) && is_string( $_GET['bytes'] ) && preg_match( '/^[0-9]+$/D', $_GET['bytes'] ) ? (int) $_GET['bytes'] : 0;
$kind  = isset( $_GET['kind'] ) ? $_GET['kind'] : '';
$mode  = isset( $_GET['mode'] ) ? $_GET['mode'] : '';
if ( $bytes < 1024 || $bytes > 2 * 1024 * 1024 || ! in_array( $kind, array( 'rates', 'sources' ), true )
	|| ! in_array( $mode, array( 'length', 'stream', 'gzip' ), true ) ) {
	http_response_code( 400 );
	exit;
}
require '/opt/tests/payload-validation-fixtures.php';
$payload = 'rates' === $kind ? er_validation_payload() : array( array( 'source' => 'currencyrate', 'country' => 'xx', 'base' => 'USD', 'lastupdate' => 1767355200 ) );
$body = json_encode( $payload );
$body .= str_repeat( ' ', $bytes - strlen( $body ) );
header( 'Content-Type: application/json; charset=utf-8' );
header( 'Cache-Control: no-store' );
if ( 'gzip' === $mode ) {
	$body = gzencode( $body );
	header( 'Content-Encoding: gzip' );
}
if ( 'stream' !== $mode ) {
	header( 'Content-Length: ' . strlen( $body ) );
} else {
	header( 'Connection: close' );
}
for ( $offset = 0, $length = strlen( $body ); $offset < $length; $offset += 4096 ) {
	echo substr( $body, $offset, 4096 );
	flush();
}
