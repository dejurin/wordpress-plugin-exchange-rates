<?php
/** Native page and widget fixtures for the disposable local theme matrix. */
if ( ! defined( 'ABSPATH' ) || '1' !== getenv( 'ER_THEME_LAB' ) || 'local' !== wp_get_environment_type() ) {
    return;
}

add_action( 'init', function () {
    $GLOBALS['wp_locale']->text_direction = isset( $_GET['er_dir'] ) && 'rtl' === $_GET['er_dir'] ? 'rtl' : 'ltr';
    add_filter( 'pre_option_exchange-rates', function () {
        return array_merge( \Dejurin\ExchangeRates\Models\Settings::get_defaults(), array(
            'source_id' => 'currencyrate', 'base_currency' => 'USD', 'currency_format' => 3, 'decimals' => 4,
            'rates_available' => true, 'update_timestamp' => time(),
        ) );
    } );
    add_filter( 'pre_option_exchange-rates_rates', function () {
        return array( 'source' => 'currencyrate', 'base' => 'USD', 'data' => array(
            array( 'local_time' => '2026-12-03 12:00:00', 'put_time' => '2026-12-03 12:00:00', 'rates' => array( 'USD' => 1, 'UAH' => 45.235, 'EUR' => 1.25, 'XAF' => 612.41 ) ),
            array( 'local_time' => '2026-12-02 12:00:00', 'put_time' => '2026-12-02 12:00:00', 'rates' => array( 'USD' => 1, 'UAH' => 45.225, 'EUR' => 1.2, 'XAF' => 601.42 ) ),
        ) );
    } );
}, 0 );

add_action( 'wp_head', function () {
    echo '<meta name="er-active-theme" content="' . esc_attr( get_stylesheet() ) . '">';
    if ( 'signify' === get_stylesheet() && isset( $_GET['er_odessa_css'] ) ) {
        // Isolate the precise, observed site rule, even if the directory theme later changes.
        echo '<style id="er-odessa-control">table{table-layout:fixed;width:100%}</style>';
    }
} );

add_shortcode( 'er_theme_matrix', function () {
    $shared = array(
        'base_currency' => 'USD', 'currency_list' => 'UAH,XAF', 'flag_type' => isset( $_GET['er_local_emoji'] ) ? 'emoji' : 'circular', 'flag_size' => 20,
        'code' => false, 'full_width' => true, 'base_show' => true, 'table_headers_show' => true,
        'table_headers_code_show' => false, 'table_headers_changes_show' => true, 'decimals' => 4,
        'table_headers_name' => 'Валюта', 'table_headers_mid' => 'Курс', 'table_headers_changes' => 'Зміни',
        'table_headers_previous_close' => 'Вчора',
    );
    $result = '';
    foreach ( array( 'article' => 4, 'sidebar' => 3 ) as $type => $columns ) {
        $params = array_merge( $shared, array(
            'table_headers_previous_close_show' => 4 === $columns, 'amount_active' => 4 === $columns,
            'border' => 4 === $columns, 'region' => 4 === $columns,
        ) );
        if ( 'article' === $type ) {
            $shortcode = '[exchange-rates_currency-table';
            foreach ( $params as $key => $value ) {
                $shortcode .= ' ' . $key . '="' . esc_attr( is_bool( $value ) ? ( $value ? 'true' : 'false' ) : $value ) . '"';
            }
            $rendered = do_shortcode( $shortcode . ']' );
        } else {
            $params['currency_list'] = explode( ',', $params['currency_list'] );
            $widget = new \Dejurin\ExchangeRates\Widgets\Table();
            $widget->_set( 9027 );
            ob_start();
            $widget->widget( array( 'before_widget' => '<div>', 'after_widget' => '</div>' ), $params );
            $rendered = ob_get_clean();
        }
        $result .= '<div id="er-lab-' . $type . '" style="width:100%;box-sizing:border-box;min-inline-size:0;max-inline-size:' . ( 3 === $columns ? '270' : '760' ) . 'px">' . $rendered . '</div>';
    }
    if ( isset( $_GET['er_local_emoji'] ) ) {
        $result .= '<div id="er-lab-badge">' . do_shortcode( '[exchange-rates_badge base_currency="USD" currency_list="UAH,XAF" flag_type="emoji"]' ) . '</div>';
    }
    return $result;
} );
