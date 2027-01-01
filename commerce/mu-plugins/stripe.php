<?php
/**
 * Plugin Name: MiniStore offline Stripe checks
 */
defined( 'ABSPATH' ) || exit;

// Only the sandbox runner knows this single-session capability. Ignore ordinary browser requests.
$session = $_SERVER['HTTP_X_MINISTORE_SANDBOX'] ?? '';
if ( preg_match( '/^[a-f0-9]{64}$/D', $session ) && 'local' === wp_get_environment_type()
    && ministore_local_shop() && ! defined( 'WP_ACCESSIBLE_HOSTS' ) ) {
    $file = ( 'https://ministore.local' === home_url() ? '/run/gateway/' : '/tmp/' ) . 'ministore-' . $session;
    $keys = is_file( $file ) ? json_decode( file_get_contents( $file ), true ) : null;
    if ( ( $keys['expires'] ?? 0 ) > time() && preg_match( '/^sk_test_[a-zA-Z0-9]+$/D', $keys['secret'] )
        && preg_match( '/^pk_test_[a-zA-Z0-9]+$/D', $keys['publishable'] )
        && preg_match( '/^whsec_[a-zA-Z0-9]+$/D', $keys['webhook'] ) ) {
        define( 'MINISTORE_SANDBOX', $keys );
        define( 'WP_ACCESSIBLE_HOSTS', 'api.stripe.com' );
        add_filter( 'http_request_args', static function ( $args ) {
            $args['redirection'] = 0;
            $args['sslverify'] = true;
            return $args;
        } );
    }
    unset( $keys, $file );
}
unset( $session );
add_filter( 'pre_option_woocommerce_stripe_settings', static function () {
    if ( defined( 'MINISTORE_SANDBOX' ) ) {
        return array(
            'enabled' => 'yes', 'testmode' => 'yes', 'logging' => 'no', 'payment_request' => 'no',
            'test_publishable_key' => MINISTORE_SANDBOX['publishable'],
            'test_secret_key' => MINISTORE_SANDBOX['secret'],
            'test_webhook_secret' => MINISTORE_SANDBOX['webhook'],
            'upe_checkout_experience_enabled' => 'yes',
            'upe_checkout_experience_accepted_payments' => array( 'card' ),
        );
    }
    return array(
        'enabled'             => 'no',
        'testmode'            => 'yes',
        'logging'             => 'no',
        'payment_request'     => 'no',
        'test_webhook_secret' => get_transient( 'ministore_probe_secret' ) ?: '',
    );
} );
