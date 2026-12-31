<?php
use Automattic\WooCommerce\StoreApi\Payments\PaymentContext;
use Automattic\WooCommerce\StoreApi\Payments\PaymentResult;

if ( ! defined( 'WC_STRIPE_VERSION' ) || '11.3.0' !== WC_STRIPE_VERSION || ! WC_Stripe_Mode::is_test() ) {
    WP_CLI::error( 'Expected Stripe 11.3.0 in test mode. Run commerce:start.' );
}
$gateways = WC()->payment_gateways()->payment_gateways();
if ( ! isset( $gateways['stripe'] ) || 'no' !== $gateways['stripe']->enabled || 'yes' !== $gateways['cod']->enabled ) {
    WP_CLI::error( 'Expected offline Stripe and enabled COD.' );
}
if ( ! has_action( 'woocommerce_api_wc_stripe' ) || ! has_action( 'wc_ajax_wc_stripe_verify_intent' ) ) {
    WP_CLI::error( 'Missing Stripe webhook or verification handler.' );
}

// Exercise only the extension's result adapter. No order is saved or paid.
$context = new PaymentContext();
$context->set_payment_method( 'stripe' );
$context->set_order( new WC_Order() );
$result = new PaymentResult();
$result->set_redirect_url( home_url( '/checkout/' ) );
$result->set_payment_details( array(
    'payment_intent_id'     => 'pi_offline',
    'payment_intent_secret' => 'offline',
) );
$blocks = new WC_Stripe_Blocks_Support();
$blocks->add_stripe_intents( $context, $result );
$url = $result->payment_details['verification_endpoint'] ?? '';
parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
if ( ! str_starts_with( $url, home_url( '/' ) ) || 'wc_stripe_verify_intent' !== ( $query['wc-ajax'] ?? '' )
    || 'pi_offline' !== ( $query['intent_id'] ?? '' ) || ! wp_verify_nonce( $query['nonce'] ?? '', 'wc_stripe_confirm_pi' )
    || home_url( '/checkout/' ) !== rawurldecode( $query['redirect_to'] ?? '' ) ) {
    WP_CLI::error( 'Unexpected Stripe intent verification endpoint.' );
}

// Only sign this inert event. Keep the temporary signing secret inside WordPress.
$secret = bin2hex( random_bytes( 32 ) );
set_transient( 'ministore_probe_secret', $secret, 60 );
$now = time();
$body = wp_json_encode( array(
    'id' => 'evt_' . bin2hex( random_bytes( 12 ) ), 'type' => 'ministore.probe',
    'object' => 'event', 'created' => $now, 'livemode' => false,
    'data' => array( 'object' => (object) array() ),
) );
echo wp_json_encode( array(
    'body' => $body,
    'signature' => "t=$now,v1=" . hash_hmac( 'sha256', "$now.$body", $secret ),
) );
