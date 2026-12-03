<?php
/** Body-size rejection and persistence; disposable local WordPress only. */
use Dejurin\ExchangeRates\Request\Request;
use Dejurin\ExchangeRates\Service\UpdateDataSources;
use Dejurin\ExchangeRates\Models\DataSources;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) || 'local' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'HTTP response-size tests require the isolated local site.' );
}
require __DIR__ . '/payload-validation-fixtures.php';
if ( ! function_exists( 'er_source_settings' ) ) {
	require __DIR__ . '/source-identity-fixture.php';
}
global $checks, $failures;
$checks = 0;
$failures = 0;
function er_http_size_check( $pass, $label ) {
	global $checks, $failures;
	++$checks;
	if ( ! $pass ) {
		++$failures;
		WP_CLI::log( 'FAIL: ' . $label );
	}
}
function er_http_size_directory() {
	return array( array( 'source' => 'currencyrate', 'country' => 'xx', 'base' => 'USD', 'lastupdate' => 1767355200 ) );
}
$wire = isset( $args[0] ) && 'wire' === $args[0];
$fixture_path = WP_CONTENT_DIR . '/er-http-response-size-fixture.php';
$fixture_created = false;
$limit = 262144;
$scenario = array( 'bytes' => $limit, 'kind' => 'rates', 'mode' => 'length' );
$observed = array();
$requests = 0;
$filter = function ( $response, $http_args, $url ) use ( &$scenario, &$requests, $wire, $limit ) {
	if ( $wire && 0 === strpos( $url, 'http://127.0.0.1/wp-content/er-http-response-size-fixture.php?' ) ) {
		// Override the general synthetic fixture's network block for this endpoint only.
		return false;
	}
	if ( ! in_array( $url, array( 'https://api-bank.fex.to/rates/currencyrate.json', 'https://api-bank.fex.to/sources.json' ), true ) ) {
		return $response;
	}
	++$requests;
	er_http_size_check( $limit + 1 === $http_args['limit_response_size'] && 15 === $http_args['timeout'] && true === $http_args['sslverify'], 'Both callers retain timeout/TLS verification and bound transport' );
	if ( $wire ) {
		// Reuse the exact HTTP arguments with real loopback transport, not a fake body.
		return wp_remote_get( 'http://127.0.0.1/wp-content/er-http-response-size-fixture.php?' . http_build_query( $scenario, '', '&' ), $http_args );
	}
	$payload = 'rates' === $scenario['kind'] ? er_validation_payload() : er_http_size_directory();
	$body = wp_json_encode( $payload );
	$body .= str_repeat( ' ', $scenario['bytes'] - strlen( $body ) );
	return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => 200 ), 'cookies' => array() );
};
$observer = function ( $response, $context, $transport, $http_args, $url ) use ( &$observed ) {
	if ( 0 === strpos( $url, 'http://127.0.0.1/wp-content/er-http-response-size-fixture.php?' ) ) {
		$observed[] = array(
			'url' => $url, 'transport' => $transport,
			'body_bytes' => is_wp_error( $response ) ? null : strlen( wp_remote_retrieve_body( $response ) ),
			'content_length' => is_wp_error( $response ) ? null : wp_remote_retrieve_header( $response, 'content-length' ),
			'content_encoding' => is_wp_error( $response ) ? null : wp_remote_retrieve_header( $response, 'content-encoding' ),
			'limit_response_size' => $http_args['limit_response_size'],
			'error' => is_wp_error( $response ) ? $response->get_error_message() : null,
		);
	}
};
$original = array(
	'settings' => get_option( 'exchange-rates' ), 'rates' => get_option( 'exchange-rates_rates' ),
	'cache' => get_transient( 'exchange-rates_sources' ), 'backup' => get_option( 'exchange-rates_sources_last_good' ),
);
set_error_handler( function ( $severity, $message, $file, $line ) {
	if ( error_reporting() & $severity ) {
		throw new ErrorException( $message, 0, $severity, $file, $line );
	}
	return false;
}, E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE );
try {
	if ( $wire ) {
		$handle = fopen( $fixture_path, 'x' );
		if ( false === $handle ) {
			throw new RuntimeException( 'Refusing to replace an existing HTTP fixture.' );
		}
		$fixture_created = true;
		$fixture = file_get_contents( '/opt/tests/http-response-size-fixture.php' );
		$written = fwrite( $handle, $fixture );
		fclose( $handle );
		if ( strlen( $fixture ) !== $written ) {
			throw new RuntimeException( 'Unable to write the complete HTTP fixture.' );
		}
	}
	add_filter( 'pre_http_request', $filter, 1000, 3 );
	add_action( 'http_api_debug', $observer, 10, 5 );
	$settings = er_source_settings( 'currencyrate' );
	$settings['update_timestamp'] = time() - 7200;
	$old = er_validation_payload();
	$old['data'][0]['rates']['EUR'] = 1.1;
	foreach ( array( $limit - 1, $limit, $limit + 1, 2 * 1024 * 1024 ) as $bytes ) {
		$scenario = array( 'bytes' => $bytes, 'kind' => 'rates', 'mode' => 'length' );
		update_option( 'exchange-rates', $settings );
		update_option( 'exchange-rates_rates', $old );
		$before = $requests;
		$success = UpdateDataSources::update( 'currencyrate' );
		er_http_size_check( 1 === $requests - $before && ( $bytes <= $limit ) === $success, 'Rate update accepts the inclusive limit and rejects overflow' );
		if ( $bytes > $limit ) {
			$expected = array_merge( $settings, array( 'rates_available' => false ) );
			er_http_size_check( $old === get_option( 'exchange-rates_rates' ) && $expected === get_option( 'exchange-rates' ), 'Overflow preserves rates, source/base, dates, success timestamp and user settings' );
			er_http_size_check( 'API response exceeds the 262144-byte limit.' === UpdateDataSources::$req_rates['error'], 'Rate overflow has an explicit size diagnostic' );
		} else {
			er_http_size_check( er_validation_payload() === get_option( 'exchange-rates_rates' ) && get_option( 'exchange-rates' )['rates_available'], 'Valid response is saved without payload normalization' );
		}
	}
	$good = array( 'status' => true, 'data' => er_http_size_directory(), 'error' => null );
	foreach ( array( $limit - 1, $limit, $limit + 1, 2 * 1024 * 1024 ) as $bytes ) {
		$scenario = array( 'bytes' => $bytes, 'kind' => 'sources', 'mode' => 'length' );
		update_option( 'exchange-rates_sources_last_good', $good, false );
		delete_transient( 'exchange-rates_sources' );
		$before = $requests;
		$result = DataSources::getInstance()->get_sources_data();
		er_http_size_check( 1 === $requests - $before && ( $bytes <= $limit ) === $result['status'], 'Directory accepts the inclusive limit and rejects overflow' );
		er_http_size_check( $good['data'] === $result['data'] && $good === get_option( 'exchange-rates_sources_last_good' ), 'Preserve complete last-good directory and timestamps' );
		if ( $bytes > $limit ) {
			er_http_size_check( 'API response exceeds the 262144-byte limit.' === $result['error'], 'Directory overflow has an explicit size diagnostic' );
			$again = DataSources::getInstance()->get_sources_data();
			er_http_size_check( $result === $again && 1 === $requests - $before, 'Directory failure backoff prevents a repeated HTTP request' );
		}
	}
	if ( $wire ) {
		foreach ( array( 'stream', 'gzip' ) as $mode ) {
			$scenario = array( 'bytes' => 2 * 1024 * 1024, 'kind' => 'rates', 'mode' => $mode );
			$result = ( new Request( 'https://api-bank.fex.to/rates/currencyrate.json' ) )->data();
			er_http_size_check( false === $result['status'] && null === $result['data'] && 'API response exceeds the 262144-byte limit.' === $result['error'], 'Reject oversized streaming/compressed JSON before parsing' );
		}
		er_http_size_check( count( $observed ) === $requests, 'Every routed request used real HTTP transport' );
		foreach ( $observed as $item ) {
			$is_gzip = false !== strpos( $item['url'], 'mode=gzip' );
			er_http_size_check( null === $item['error'] && $limit + 1 === $item['limit_response_size'] && ( $is_gzip || $item['body_bytes'] <= $limit + 1 ), 'Uncompressed transport returns at most the cap plus one detection byte' );
		}
		er_http_size_check( '' === $observed[ count( $observed ) - 2 ]['content_length'], 'Streaming overflow is rejected without Content-Length' );
	}
} finally {
	remove_filter( 'pre_http_request', $filter, 1000 );
	remove_action( 'http_api_debug', $observer, 10 );
	foreach ( array( 'settings' => 'exchange-rates', 'rates' => 'exchange-rates_rates', 'backup' => 'exchange-rates_sources_last_good' ) as $key => $option ) {
		if ( false === $original[ $key ] ) {
			delete_option( $option );
		} else {
			update_option( $option, $original[ $key ] );
		}
	}
	if ( false === $original['cache'] ) {
		delete_transient( 'exchange-rates_sources' );
	} else {
		set_transient( 'exchange-rates_sources', $original['cache'], HOUR_IN_SECONDS );
	}
	if ( $fixture_created && ! unlink( $fixture_path ) ) {
		throw new RuntimeException( 'Unable to remove the test-owned HTTP fixture.' );
	}
	restore_error_handler();
}
er_http_size_check( $original['settings'] === get_option( 'exchange-rates' ) && $original['rates'] === get_option( 'exchange-rates_rates' ) && $original['backup'] === get_option( 'exchange-rates_sources_last_good' ) && $original['cache'] === get_transient( 'exchange-rates_sources' ), 'Original fixture values restored' );
WP_CLI::log( wp_json_encode( array( 'wire' => $wire, 'observed' => $observed ) ) );
WP_CLI::log( sprintf( 'WordPress HTTP response size: %d/%d passed, %d failed.', $checks - $failures, $checks, $failures ) );
if ( $failures ) {
	WP_CLI::error( 'HTTP response-size regression failed.' );
}
