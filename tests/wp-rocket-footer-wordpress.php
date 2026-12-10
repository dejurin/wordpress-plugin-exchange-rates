<?php
/** Verify the scoped public footer compatibility hook with no optimizer installed. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || '1' !== getenv( 'EXCHANGE_RATES_TEST_MODE' ) ) {
    throw new RuntimeException( 'The footer compatibility test requires isolated WordPress.' );
}
$hook = 'rocket_rucss_external_exclusions';
$others = array( 'existing-third-party-css' );
if ( $others !== apply_filters( $hook, $others ) ) {
    throw new RuntimeException( 'Unrelated pages must not add style exclusions.' );
}
$rendered = do_shortcode( '[exchange-rates_badge base_currency="USD" currency_list="EUR,GBP"]' );
if ( false === strpos( $rendered, 'class="er-badge-caption"' ) ) {
    throw new RuntimeException( 'Seed synthetic rates first; badge footer did not render.' );
}
$expected = array( $others[0], 'plugin-exchange-rates-footer-css', 'dashicons-css' );
if ( $expected !== apply_filters( $hook, $others ) || $expected !== apply_filters( $hook, $expected ) ) {
    throw new RuntimeException( 'Only exact footer and icon dependency IDs should be retained, once.' );
}
echo "PASS: no exclusions before rendering; badge adds exactly its footer and icon dependency.\n";
