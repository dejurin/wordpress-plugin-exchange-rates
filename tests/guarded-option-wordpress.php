<?php
/** Exercise the atomic option guards on a disposable WordPress database. */
use Dejurin\ExchangeRates\Models\Settings;
use Dejurin\ExchangeRates\Service\RefreshLifecycle;
use Dejurin\ExchangeRates\Service\UpdateDataSources;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) || 'local' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Requires the disposable local WordPress database.' );
}

global $wpdb;
$target = 'er_guarded_option_test';
$write = new ReflectionMethod( UpdateDataSources::class, 'guarded_update_option' );
if ( PHP_VERSION_ID < 80100 ) {
	$write->setAccessible( true );
}
$replace = function ( $name, $value ) use ( $wpdb ) {
	if ( null === $value ) {
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ), array( '%s' ) );
	} else {
		$wpdb->replace( $wpdb->options, array( 'option_name' => $name, 'option_value' => $value, 'autoload' => 'no' ), array( '%s', '%s', '%s' ) );
	}
};
$read = function ( $name ) use ( $wpdb ) {
	return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
};
$value = array( 'fixture' => "Apostrophe's % and backslash \\" );
$old = maybe_serialize( array( 'fixture' => 'original' ) );
$checks = 0;
$wpdb->query( 'START TRANSACTION' );
try {
	foreach ( array( null, $old ) as $existing ) {
		foreach ( array( null, '', 'Exact value', 'Exact value ' ) as $settings ) {
			foreach ( array( null, '', 'Exact generation' ) as $generation ) {
				$replace( Settings::$option_name, $settings );
				$replace( RefreshLifecycle::OPTION, $generation );
				$replace( $target, $existing );
				$pass = $write->invoke( null, $target, $value, $settings, $generation );
				if ( true !== $pass || maybe_serialize( $value ) !== $read( $target ) ) {
					throw new RuntimeException( 'Valid snapshots must allow exactly one guarded write.' );
				}
				++$checks;
				foreach ( array( array( null === $settings ? '' : ( '' === $settings ? null : strtolower( $settings ) ), $generation ), array( $settings, null === $generation ? '' : ( '' === $generation ? null : strtolower( $generation ) ) ) ) as $stale ) {
					$replace( $target, $existing );
					$pass = $write->invoke( null, $target, $value, $stale[0], $stale[1] );
					if ( false !== $pass || $existing !== $read( $target ) ) {
						throw new RuntimeException( 'Stale snapshots must not insert or update.' );
					}
					++$checks;
				}
			}
		}
	}
} finally {
	$wpdb->query( 'ROLLBACK' );
}
WP_CLI::success( $checks . ' guarded insert/update cases, including missing versus empty snapshots and byte-exact comparisons.' );
