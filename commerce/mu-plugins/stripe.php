<?php
/**
 * Plugin Name: MiniStore offline Stripe checks
 */
defined( 'ABSPATH' ) || exit;

// Never expose a card option or load account credentials in this offline fixture.
add_filter( 'pre_option_woocommerce_stripe_settings', static function () {
    return array(
        'enabled'             => 'no',
        'testmode'            => 'yes',
        'logging'             => 'no',
        'payment_request'     => 'no',
        'test_webhook_secret' => get_transient( 'ministore_probe_secret' ) ?: '',
    );
} );
