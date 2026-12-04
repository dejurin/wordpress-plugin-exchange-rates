<?php
/** Configuration for the isolated release acceptance only. */
if ( '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) || 'local' !== getenv( 'WP_ENVIRONMENT_TYPE' ) ) {
    exit;
}
define( 'DB_NAME', 'wordpress' );
define( 'DB_USER', 'wordpress' );
define( 'DB_PASSWORD', getenv( 'ER_RELEASE_PASSWORD' ) );
define( 'DB_HOST', 'db:3306' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'FS_METHOD', 'direct' );
define( 'FS_CHMOD_DIR', 0755 );
define( 'FS_CHMOD_FILE', 0644 );
$table_prefix = 'wp_';
require_once __DIR__ . '/wp-settings.php';
