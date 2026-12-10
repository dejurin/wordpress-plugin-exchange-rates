<?php
/** Test the settings-page generator with synthetic source snapshots in isolated WordPress. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) ) {
	throw new RuntimeException( 'The badge generator test requires isolated WordPress.' );
}

$cases = array(
	'preferred EUR stays selected' => array( 'USD', array( 'USD' => 1, 'GBP' => 0.8, 'EUR' => 0.9 ), 'EUR' ),
	'USD and UAH without EUR'     => array( 'UAH', array( 'UAH' => 1, 'USD' => 0.024 ), 'USD' ),
	'EUR as base'                => array( 'EUR', array( 'EUR' => 1, 'GBP' => 0.8, 'USD' => 1.1 ), 'GBP' ),
	'base only'                  => array( 'UAH', array( 'UAH' => 1 ), '' ),
	'no rates'                   => array( 'UAH', array(), null ),
);

$failures = array();
foreach ( $cases as $name => $case ) {
	$base = $case[0];
	$fixture = static function () use ( $case ) {
		return array( 'source' => 'currencyrate', 'base' => $case[0], 'data' => array( array( 'rates' => $case[1] ) ) );
	};
	add_filter( 'pre_option_exchange-rates_rates', $fixture );
	ob_start();
	try {
		\Dejurin\ExchangeRates\Admin\Settings\General\Page::render();
	} finally {
		$html = ob_get_clean();
		remove_filter( 'pre_option_exchange-rates_rates', $fixture );
	}
	$has_list = preg_match( '/<select\b[^>]*id="shortcode-badge-currency_list"[^>]*>(.*?)<\/select>/s', $html, $list );
	$selected = $has_list && preg_match( '/<option value="([^"]+)"[^>]*\bselected=/i', $list[1], $option ) ? $option[1] : '';
	$actual = $has_list ? $selected : null;
	if ( $case[2] !== $actual ) {
		$failures[] = $name . ': expected ' . var_export( $case[2], true ) . ', got ' . var_export( $actual, true );
	}
	if ( $has_list ) {
		if ( ! preg_match( '/<select\b[^>]*id="shortcode-badge-base_currency"[^>]*>(.*?)<\/select>/s', $html, $base_list )
			|| ! preg_match( '/<option value="' . preg_quote( $base, '/' ) . '"[^>]*\bselected=/i', $base_list[1] ) ) {
			$failures[] = $name . ': the base selection changed.';
		}
	}
}
if ( $failures ) {
	throw new RuntimeException( implode( "\n", $failures ) );
}
echo 'PASS: ' . count( $cases ) . " badge generator currency defaults.\n";
