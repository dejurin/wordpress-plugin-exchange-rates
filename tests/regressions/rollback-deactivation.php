<?php
/** Actual ZIP replacement and activation observations in an owned disposable site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) || 'local' !== wp_get_environment_type() || ! getenv( 'ER_ACCEPTANCE_ID' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost' ), true ) ) {
	throw new RuntimeException( 'Rollback acceptance requires an owned disposable loopback site.' );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once __DIR__ . '/native-state.php';
function rollback_observation() {
	$raw = er_acceptance_raw_state();
	$user = $raw;
	$settings = maybe_unserialize( $user['options']['exchange-rates'] );
	$updated = isset( $settings['update_timestamp'] ) ? $settings['update_timestamp'] : null;
	unset( $settings['update_timestamp'] );
	$user['options']['exchange-rates'] = serialize( $settings );
	$events = array();
	$schedules = wp_get_schedules();
	foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
		foreach ( array( 'exchange-rates_data_update', 'exchange-rates_data_retry' ) as $hook ) {
			if ( ! isset( $hooks[ $hook ] ) ) { continue; }
			foreach ( $hooks[ $hook ] as $event ) {
				$events[] = array( 'timestamp' => (int) $timestamp, 'hook' => $hook, 'schedule' => $event['schedule'], 'interval' => isset( $event['interval'] ) ? $event['interval'] : null, 'args' => $event['args'], 'registered' => ! $event['schedule'] || isset( $schedules[ $event['schedule'] ] ) );
			}
		}
	}
	$manifest = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WP_PLUGIN_DIR . '/exchange-rates', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( $file->isFile() ) { $manifest[ 'exchange-rates/' . substr( $file->getPathname(), strlen( WP_PLUGIN_DIR . '/exchange-rates/' ) ) ] = hash_file( 'sha256', $file->getPathname() ); }
	}
	$data = get_file_data( WP_PLUGIN_DIR . '/exchange-rates/Install.php', array( 'version' => 'Version' ) );
	return array( 'version' => $data['version'], 'active' => is_plugin_active( 'exchange-rates/Install.php' ), 'php' => PHP_VERSION, 'wordpress' => get_bloginfo( 'version' ), 'events' => $events, 'manifest' => $manifest, 'raw_state' => $raw, 'user_state' => $user, 'update_timestamp' => $updated );
}
$mode = isset( $args[0] ) ? $args[0] : 'snapshot';
$before = rollback_observation();
$result = null;
if ( 'replace' === $mode ) {
	$kind = isset( $args[1] ) ? $args[1] : '';
	$route = isset( $args[2] ) ? $args[2] : 'upload';
	if ( ! preg_match( '/^[a-z0-9-]+$/', $kind ) || ! in_array( $route, array( 'upload', 'bulk', 'single' ), true ) ) { throw new RuntimeException( 'Reviewed package and native route are required.' ); }
	$directory = realpath( getenv( 'ER_ROLLBACK_PACKAGES' ) );
	$package = $directory . '/' . $kind . '.zip';
	if ( ! $directory || ! is_file( $package ) || is_link( $package ) || dirname( realpath( $package ) ) !== $directory ) { throw new RuntimeException( 'Package must be a reviewed local ZIP.' ); }
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
	$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
	$previous = get_site_transient( 'update_plugins' );
	ob_start();
	try {
		if ( 'upload' === $route ) {
			$result = $upgrader->install( $package, array( 'overwrite_package' => true ) );
			$ok = true === $result;
		} else {
			$plugin = 'exchange-rates/Install.php';
			set_site_transient( 'update_plugins', (object) array( 'last_checked' => time(), 'checked' => array( $plugin => $before['version'] ), 'response' => array( $plugin => (object) array( 'slug' => 'exchange-rates', 'plugin' => $plugin, 'new_version' => '0.0.0', 'package' => $package ) ) ) );
			$result = 'bulk' === $route ? $upgrader->bulk_upgrade( array( $plugin ) ) : $upgrader->upgrade( $plugin );
			$ok = 'bulk' === $route ? is_array( $result ) && ! empty( $result[ $plugin ] ) && ! is_wp_error( $result[ $plugin ] ) : ! empty( $result ) && ! is_wp_error( $result );
		}
	} finally {
		$log = ob_get_clean();
		if ( false === $previous ) { delete_site_transient( 'update_plugins' ); } else { set_site_transient( 'update_plugins', $previous ); }
	}
	if ( ! $ok ) { throw new RuntimeException( 'Native replacement failed: ' . $upgrader->skin->get_errors()->get_error_message() ); }
	$result = array( 'route' => $route, 'package_sha256' => hash_file( 'sha256', $package ), 'log' => $log );
} elseif ( 'activate' === $mode ) {
	$result = activate_plugin( 'exchange-rates/Install.php' );
	if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
} elseif ( 'retry' === $mode ) {
	$result = wp_next_scheduled( 'exchange-rates_data_retry' ) ? true : wp_schedule_single_event( time() + 300, 'exchange-rates_data_retry' );
	if ( ! $result ) { throw new RuntimeException( 'Pending retry fixture could not be created.' ); }
} elseif ( 'make-hourly-due' === $mode ) {
	$timestamp = wp_next_scheduled( 'exchange-rates_data_update' );
	if ( ! $timestamp || 'hourly' !== wp_get_schedule( 'exchange-rates_data_update' ) || ! wp_unschedule_event( $timestamp, 'exchange-rates_data_update' ) || ! wp_schedule_event( time() - 1, 'hourly', 'exchange-rates_data_update' ) ) { throw new RuntimeException( 'A restored hourly event is required.' ); }
} elseif ( 'snapshot' !== $mode ) {
	throw new RuntimeException( 'Unknown rollback acceptance mode.' );
}
echo wp_json_encode( array( 'mode' => $mode, 'before' => $before, 'result' => $result, 'after' => rollback_observation() ) );
