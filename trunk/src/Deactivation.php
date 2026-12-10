<?php

namespace Dejurin\ExchangeRates;

if (!defined('ABSPATH')) {
    exit;
}

class Deactivation
{
    private static $plugin_file = '';

    public static function run()
    {
        // Revoke older requests before removing their queued work.
        if ( ! Service\RefreshLifecycle::cancel() ) {
            wp_die( esc_html__( 'Unable to cancel exchange-rate updates. Please try deactivating the plugin again.', 'exchange-rates' ) );
        }
        // Delete Transient
        delete_transient(Models\DataSources::$transient_option_name);

        // Delete Schedul
        Cron\UpdateRates::clear_tasks();
    }

	/** Retain the running cleanup code before an installer replaces its files. */
	public static function register_rollback( $plugin_file ) {
		self::$plugin_file = $plugin_file;
		class_exists( Models\DataSources::class );
		add_filter( 'upgrader_post_install', array( __CLASS__, 'after_install' ), 20, 3 );
	}

	/** Successful WordPress downgrades require an explicit activation of the old version. */
	public static function after_install( $response, $hook_extra, $result ) {
		if ( true !== $response || ! is_array( $hook_extra ) || ! is_array( $result ) || '' === self::$plugin_file ) {
			return $response;
		}
		$plugin = plugin_basename( self::$plugin_file );
		if ( ( isset( $hook_extra['type'] ) && 'plugin' !== $hook_extra['type'] )
			|| ( isset( $hook_extra['plugin'] ) && $plugin !== $hook_extra['plugin'] )
			|| ! isset( $result['destination'] ) || ! is_string( $result['destination'] )
			|| wp_normalize_path( untrailingslashit( $result['destination'] ) ) !== wp_normalize_path( dirname( self::$plugin_file ) ) ) {
			return $response;
		}
		$headers = get_file_data( self::$plugin_file, array( 'version' => 'Version' ) );
		if ( '' === $headers['version'] || ! version_compare( $headers['version'], Plugin::VERSION, '<' ) ) {
			return $response;
		}

		if ( is_plugin_active( $plugin ) ) {
			deactivate_plugins( $plugin );
		} else {
			// A single update can already have silently disabled the plugin without cleanup.
			self::run();
		}
		if ( is_plugin_active( $plugin ) || wp_next_scheduled( Cron\UpdateRates::$action_name ) || wp_next_scheduled( Cron\UpdateRates::$retry_action_name ) ) {
			return new \WP_Error( 'exchange_rates_rollback_deactivation_failed', __( 'Unable to cancel exchange-rate updates. Please try deactivating the plugin again.', 'exchange-rates' ) );
		}
		// This response may have queued the newer dialog script before its files were replaced.
		wp_dequeue_script( 'plugin-exchange-rates-footer' );
		return $response;
	}
}
