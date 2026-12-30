<?php
function ministore_check( $condition, $label ) {
    if ( ! $condition ) {
        WP_CLI::error( $label );
    }
    WP_CLI::log( $label . ' OK' );
}

ministore_check( get_option( 'ministore_fixture_v1' ) && 'http://localhost:8898' === home_url(), 'Local fixture' );
ministore_check( '7.2' === get_bloginfo( 'version' ) && '11.4.2' === WC_VERSION && str_starts_with( PHP_VERSION, '8.3.' ), 'WordPress 7.2, WooCommerce 11.4.2, PHP ' . PHP_VERSION );
ministore_check( get_option( 'permalink_structure' ), 'Pretty permalinks' );
foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
    $id = wc_get_page_id( $page );
    ministore_check( $id > 0 && 'publish' === get_post_status( $id ), "$page #$id" );
}
$fields = WC()->countries->get_address_fields( 'GB' );
ministore_check( 'GB' === WC()->countries->get_base_country() && $fields['billing_postcode']['required'] && ! $fields['billing_state']['required'], 'UK address fields' );
ministore_check( 'GBP' === get_woocommerce_currency() && 2 === wc_get_price_decimals(), 'GBP pence' );
ministore_check( 'yes' === get_option( 'woocommerce_enable_guest_checkout' ), 'Guest checkout' );
ministore_check( 'no' === get_option( 'woocommerce_allow_tracking' ) && ! apply_filters( 'woocommerce_webhook_should_deliver', true ), 'Tracking and webhooks disabled' );
$blocked = wp_remote_get( 'https://example.invalid' );
ministore_check( is_wp_error( $blocked ) && 'ministore_local' === $blocked->get_error_code(), 'HTTP interception' );
ministore_check( wp_mail( 'probe@example.invalid', 'MiniStore capture check', 'Local only' ), 'Mail intercepted' );
