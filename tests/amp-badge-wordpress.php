<?php
/** Verify the AMP branch emits no dead controls or visually-hidden text dependency. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) ) {
	throw new RuntimeException( 'The AMP Badge test requires isolated WordPress.' );
}
if ( function_exists( 'amp_is_request' ) ) {
	throw new RuntimeException( 'Run this controlled request-detection test without loading an AMP plugin.' );
} else {
	function amp_is_request() {
		return ! empty( $GLOBALS['er_test_amp_badge_request'] );
	}
}
add_filter( 'pre_option_exchange-rates_rates', static function () {
	return array(
		'source' => 'currencyrate',
		'base' => 'USD',
		'data' => array( array( 'rates' => array( 'USD' => 1, 'EUR' => .92 ), 'local_time' => '2026-12-08 21:00:00', 'put_time' => '2026-12-08 21:00:30' ) ),
	);
} );
$shortcode = '[exchange-rates_badge base_currency="USD" currency_list="EUR" flag_type="none" code="true"]';
$GLOBALS['er_test_amp_badge_request'] = true;
$amp = do_shortcode( $shortcode );
foreach ( array( 'er-badge-amp', 'er-badge-static-caption', '<time datetime=', 'https://currencyrate.today/', 'https://currencyconvert.online/usd', 'aria-label="1 USD equals' ) as $fragment ) {
	if ( false === strpos( $amp, $fragment ) ) {
		throw new RuntimeException( 'AMP Badge missing: ' . $fragment );
	}
}
if ( preg_match( '/er-a11y-sr-only|data-er-info|<button\b|<dialog\b/', $amp ) || has_action( 'wp_footer', array( '\Dejurin\ExchangeRates\Service\Footer', 'render_dialog' ) ) ) {
	throw new RuntimeException( 'AMP Badge must not depend on script controls or visually-hidden text.' );
}
$GLOBALS['er_test_amp_badge_request'] = false;
$normal = do_shortcode( $shortcode );
if ( false === strpos( $normal, 'data-er-info' ) || false === strpos( $normal, 'er-a11y-sr-only' ) ) {
	throw new RuntimeException( 'Standard Badge dialog and accessibility markup changed.' );
}
echo "PASS: AMP Badge has static metadata, accessible names and links; standard rendering keeps its dialog.\n";
