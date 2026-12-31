<?php
if ( 'local' !== wp_get_environment_type() || 'http://localhost:8898' !== home_url() || ! defined( 'WC_VERSION' ) ) {
    WP_CLI::error( 'Expected local MiniStore WooCommerce on localhost:8898.' );
}

if ( ! get_option( 'ministore_fixture_v1' ) ) {
    $password = trim( stream_get_contents( STDIN ) );
    if ( ! preg_match( '/^[a-f0-9]{48}$/', $password ) ) {
        WP_CLI::error( 'Expected generated local administrator password.' );
    }
    wp_set_password( $password, get_user_by( 'login', 'admin' )->ID );
    foreach ( array(
        'woocommerce_default_country' => 'GB',
        'woocommerce_default_customer_address' => 'base',
        'woocommerce_currency' => 'GBP',
        'woocommerce_currency_pos' => 'left',
        'woocommerce_price_num_decimals' => '2',
        'woocommerce_enable_guest_checkout' => 'yes',
        'woocommerce_allow_tracking' => 'no',
        'woocommerce_coming_soon' => 'no',
        'blog_public' => '0',
        'timezone_string' => 'Europe/London',
    ) as $key => $value ) {
        update_option( $key, $value );
    }
    WC_Install::create_pages();
    flush_rewrite_rules( true );
    add_option( 'ministore_fixture_v1', wp_generate_uuid4() );
    WP_CLI::success( 'Initialised local UK shop.' );
} else {
    WP_CLI::success( 'Existing shop preserved.' );
}
