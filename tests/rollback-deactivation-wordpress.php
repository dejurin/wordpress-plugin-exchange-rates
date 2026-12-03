<?php
/** Installer-boundary regressions; never run against ordinary site data. */
use Dejurin\ExchangeRates\Deactivation;
use Dejurin\ExchangeRates\Cron\UpdateRates;
use Dejurin\ExchangeRates\Service\RefreshLifecycle;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) || 'local' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Rollback tests require disposable synthetic WordPress.' );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once __DIR__ . '/regressions/native-state.php';
if ( ! method_exists( Deactivation::class, 'register_rollback' ) ) { WP_CLI::error( 'Rollback deactivation is not registered.' ); }
$names = array( 'cron', 'active_plugins', 'exchange-rates_refresh_generation', 'exchange-rates_refresh_lock', '_transient_exchange-rates_refresh_after', '_transient_timeout_exchange-rates_refresh_after', '_transient_exchange-rates_sources', '_transient_timeout_exchange-rates_sources' );
$original = array();
foreach ( $names as $name ) { $original[ $name ] = get_option( $name ); }
$user = er_acceptance_raw_state();
$directory = WP_PLUGIN_DIR . '/exchange-rates-rollback-test-' . strtolower( wp_generate_password( 10, false ) );
$file = $directory . '/Install.php';
if ( file_exists( $directory ) || ! mkdir( $directory ) ) { throw new RuntimeException( 'Cannot create unique rollback fixture.' ); }
$plugin = plugin_basename( $file );
global $checks;
$checks = 0;
function rollback_check( $ok, $message ) {
	global $checks;
	++$checks;
	if ( ! $ok ) { throw new RuntimeException( $message ); }
}
function rollback_fixture_version( $file, $version ) {
	if ( false === file_put_contents( $file, "<?php\n/*\nPlugin Name: Synthetic rollback fixture\nVersion: " . $version . "\n*/\n" ) ) { throw new RuntimeException( 'Cannot write fixture header.' ); }
}
function rollback_fixture_options( $names ) {
	$result = array();
	foreach ( $names as $name ) { $result[ $name ] = get_option( $name ); }
	return $result;
}
try {
	rollback_fixture_version( $file, '1.3.2' );
	register_deactivation_hook( $file, array( Deactivation::class, 'run' ) );
	Deactivation::register_rollback( $file );
	$active = get_option( 'active_plugins' );
	$active[] = $plugin;
	update_option( 'active_plugins', $active );
	$result = array( 'destination' => $directory );
	$extra = array( 'type' => 'plugin', 'action' => 'install' );
	$before = rollback_fixture_options( $names );
	$error = new WP_Error( 'fixture', 'Rejected installation.' );
	foreach ( array(
		array( $error, $extra, $result ),
		array( false, $extra, $result ),
		array( true, array( 'type' => 'theme' ), $result ),
		array( true, array( 'type' => 'translation' ), $result ),
		array( true, array( 'plugin' => 'another/Install.php' ), $result ),
		array( true, $extra, array( 'destination' => $directory . '-other' ) ),
		array( true, $extra, array( 'destination' => WP_PLUGIN_DIR ) ),
		array( true, $extra, array() ),
		array( true, null, $result ),
		array( true, $extra, null ),
	) as $index => $case ) {
		$returned = apply_filters( 'upgrader_post_install', $case[0], $case[1], $case[2] );
		rollback_check( $returned === $case[0], 'Unrelated/failed result is preserved: ' . $index );
		rollback_check( $before === rollback_fixture_options( $names ), 'Unrelated/failed install changes no lifecycle state: ' . $index );
	}
	foreach ( array( '', '1.5.0', '1.6.0' ) as $version ) {
		rollback_fixture_version( $file, $version );
		rollback_check( true === apply_filters( 'upgrader_post_install', true, $extra, $result ), 'Non-downgrade result is preserved: ' . $version );
		rollback_check( $before === rollback_fixture_options( $names ), 'Missing/equal/newer version stays active: ' . $version );
	}
	rollback_fixture_version( $file, '1.3.2' );
	wp_schedule_single_event( time() + 300, UpdateRates::$retry_action_name );
	wp_schedule_event( time() + 3600, 'hourly', UpdateRates::$action_name, array( 'currencyrate' ) );
	$explicit = wp_get_scheduled_event( UpdateRates::$action_name, array( 'currencyrate' ) );
	wp_enqueue_script( 'plugin-exchange-rates-footer', plugins_url( 'assets/js/public/footer.js', $file ) );
	rollback_check( true === apply_filters( 'upgrader_post_install', true, $extra, $result ), 'Successful own downgrade preserves installer success' );
	rollback_check( ! wp_script_is( 'plugin-exchange-rates-footer', 'enqueued' ), 'Installer response does not request the dialog script removed by older ZIPs' );
	rollback_check( ! is_plugin_active( $plugin ), 'Downgrade leaves installed plugin inactive' );
	rollback_check( ! wp_next_scheduled( UpdateRates::$action_name ) && ! wp_next_scheduled( UpdateRates::$retry_action_name ), 'Current-version cleanup clears default recurring and retry events' );
	rollback_check( $explicit == wp_get_scheduled_event( UpdateRates::$action_name, array( 'currencyrate' ) ), 'Explicit-source work is preserved' );
	rollback_check( $user === er_acceptance_raw_state(), 'Downgrade cleanup preserves raw settings, rates, widgets and pages' );
	rollback_check( $before['exchange-rates_refresh_generation'] !== get_option( 'exchange-rates_refresh_generation' ), 'Downgrade revokes older refresh workers' );
	// Single upgrades can already have silently deactivated the plugin.
	RefreshLifecycle::activate();
	UpdateRates::register_task();
	wp_schedule_single_event( time() + 300, UpdateRates::$retry_action_name );
	rollback_check( true === apply_filters( 'upgrader_post_install', true, array( 'plugin' => $plugin ), $result ), 'Already-inactive downgrade still runs cleanup' );
	rollback_check( ! wp_next_scheduled( UpdateRates::$action_name ) && ! wp_next_scheduled( UpdateRates::$retry_action_name ), 'Silent core deactivation does not leave work behind' );
	// Refused storage must return an installer error, not report a successful disable.
	$active = get_option( 'active_plugins' ); $active[] = $plugin; update_option( 'active_plugins', $active );
	$reject_active = function ( $value, $old ) { return $old; };
	add_filter( 'pre_update_option_active_plugins', $reject_active, 99, 2 );
	try {
		$returned = apply_filters( 'upgrader_post_install', true, $extra, $result );
		rollback_check( is_wp_error( $returned ) && is_plugin_active( $plugin ), 'Rejected activation-state write returns an explicit installer error' );
	} finally { remove_filter( 'pre_update_option_active_plugins', $reject_active, 99 ); }
	rollback_check( $user === er_acceptance_raw_state(), 'Failure path preserves user state' );
} finally {
	foreach ( $original as $name => $value ) {
		if ( false === $value ) { delete_option( $name ); } else { update_option( $name, $value ); }
	}
	RefreshLifecycle::activate();
	Deactivation::register_rollback( WP_PLUGIN_DIR . '/exchange-rates/Install.php' );
	remove_action( 'deactivate_' . $plugin, array( Deactivation::class, 'run' ) );
	if ( is_file( $file ) ) { unlink( $file ); }
	rmdir( $directory );
}
rollback_check( $user === er_acceptance_raw_state(), 'Suite restores saved user state' );
WP_CLI::success( $checks . ' rollback installer assertions passed; isolated state restored.' );
