<?php
/**
 * Plugin Name: MiniStore local isolation
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'pre_wp_mail', static function ( $result, $mail ) {
    $json = wp_json_encode( $mail );
    return $json && false !== file_put_contents( '/ministore-mail/messages.jsonl', $json . PHP_EOL, FILE_APPEND | LOCK_EX );
}, PHP_INT_MAX, 2 );

add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
    if ( defined( 'MINISTORE_SANDBOX' ) && str_starts_with( $url, 'https://api.stripe.com/v1/' )
        && ( $args['headers']['Authorization'] ?? '' ) === 'Basic ' . base64_encode( MINISTORE_SANDBOX['secret'] . ':' ) ) {
        return $pre;
    }
    return new WP_Error( 'ministore_local', 'HTTP disabled for local commerce.' );
}, PHP_INT_MAX, 3 );
add_filter( 'pre_option_woocommerce_allow_tracking', static fn() => 'no' );
add_filter( 'woocommerce_webhook_should_deliver', '__return_false' );
add_filter( 'woocommerce_helper_suppress_admin_notices', '__return_true' );

// Keep one selectable Standard rate, including at the free delivery threshold.
add_filter( 'woocommerce_package_rates', static function ( $rates, $package ) {
    $standard = get_option( 'ministore_rates', array() )['Standard'] ?? null;
    if ( $standard && isset( $rates[ $standard ] ) && wc_add_number_precision( $package['contents_cost'] ) >= 10000 ) {
        $rates[ $standard ]->set_cost( 0 );
    }
    return $rates;
}, 10, 2 );
add_filter( 'woocommerce_admin_features', static fn( $features ) => array_diff( $features, array( 'remote-inbox-notifications', 'remote-free-extensions', 'marketing' ) ) );

function ministore_local_shop() {
    return 'local' === wp_get_environment_type() && in_array( home_url(), array( 'http://localhost:8898', 'https://ministore.local' ), true );
}
