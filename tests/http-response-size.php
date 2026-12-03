<?php
/** HTTP body-size boundary regressions; PHP 5.6+, no database or network. */
use Dejurin\ExchangeRates\Request\Request;

define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/plugin/trunk/vendor/autoload.php';

class WP_Error {

	public function get_error_message() {
		return 'Synthetic HTTP failure.';
	}
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function wp_remote_get( $url, $args ) {
	global $er_size_response, $er_size_args, $er_size_url, $er_size_truncate;
	$er_size_args = $args;
	$er_size_url  = $url;
	$response    = $er_size_response;
	if ( $er_size_truncate && is_array( $response ) && isset( $args['limit_response_size'] ) ) {
		$response['body'] = substr( $response['body'], 0, $args['limit_response_size'] );
	}
	return $response;
}

function wp_remote_retrieve_body( $response ) {
	return $response['body'];
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['response']['code'];
}

$checks = 0;
$failures = 0;
function er_size_check( $pass, $label ) {
	global $checks, $failures;
	++$checks;
	if ( ! $pass ) {
		++$failures;
		fwrite( STDERR, 'FAIL: ' . $label . PHP_EOL );
	}
}

$limit = 262144;
$er_size_truncate = true;
foreach ( array( 'https://api-bank.fex.to/rates/currencyrate.json', 'https://api-bank.fex.to/sources.json' ) as $url ) {
	foreach ( array( $limit - 1, $limit, $limit + 1, 2 * 1024 * 1024 ) as $bytes ) {
		// A complete JSON prefix plus whitespace must not hide truncation.
		$body = '{"ok":true}' . str_repeat( ' ', $bytes - 11 );
		$er_size_response = array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => 200 ) );
		$result = ( new Request( $url ) )->data();
		er_size_check( $url === $er_size_url && 15 === $er_size_args['timeout'], 'Keep URL and timeout' );
		er_size_check( isset( $er_size_args['limit_response_size'] ) && $limit + 1 === $er_size_args['limit_response_size'], 'Bound transport with one overflow-detection byte' );
		if ( $bytes <= $limit ) {
			er_size_check( true === $result['status'] && array( 'ok' => true ) === $result['data'] && null === $result['error'], 'Accept valid JSON up to and including the byte limit' );
		} else {
			er_size_check( false === $result['status'] && null === $result['data'] && 'API response exceeds the 262144-byte limit.' === $result['error'], 'Reject overflow even when the truncated JSON prefix is valid' );
		}
	}
}

$er_size_truncate = false;
$er_size_response = array( 'headers' => array( 'content-length' => '1' ), 'body' => '{"ok":true}' . str_repeat( ' ', $limit ), 'response' => array( 'code' => 200 ) );
$result = ( new Request( 'https://api-bank.fex.to/sources.json' ) )->data();
er_size_check( false === $result['status'] && null === $result['data'], 'Reject an oversized body when an HTTP filter bypasses transport or misreports Content-Length' );

$body = '{"text":"' . str_repeat( "\xc3\xa9", 131068 ) . '"}';
$er_size_response['body'] = $body;
$result = ( new Request( 'https://api-bank.fex.to/sources.json' ) )->data();
er_size_check( strlen( $body ) > $limit && false === $result['status'], 'Count UTF-8 bytes rather than characters' );

foreach ( array( '' => 'Empty response body.', '{' => null ) as $body => $error ) {
	$er_size_response['body'] = $body;
	$result = ( new Request( 'https://api-bank.fex.to/sources.json' ) )->data();
	er_size_check( false === $result['status'] && null === $result['data'] && ( null === $error ? '' !== $result['error'] : $error === $result['error'] ), 'Retain empty-body and malformed-JSON failures' );
}
$er_size_response['response']['code'] = 503;
$result = ( new Request( 'https://api-bank.fex.to/sources.json' ) )->data();
er_size_check( false === $result['status'] && 'HTTP response code 503.' === $result['error'], 'Retain non-success HTTP handling' );
$er_size_response = new WP_Error();
$result = ( new Request( 'https://api-bank.fex.to/sources.json' ) )->data();
er_size_check( false === $result['status'] && 'Synthetic HTTP failure.' === $result['error'], 'Retain WP_Error handling' );

echo sprintf( "HTTP response size: %d/%d passed, %d failed.\n", $checks - $failures, $checks, $failures );
exit( $failures ? 1 : 0 );
