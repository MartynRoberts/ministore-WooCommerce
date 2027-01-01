<?php
/**
 * Plugin Name: MiniStore local guest orders
 */
defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\Utilities\OrderUtil;

// Only Next knows the bearer value. Never put it in order metadata or a URL.
function ministore_owner( $request ) {
    $key = $request->get_header( 'x_mini_owner' );
    return preg_match( '/^[a-f0-9]{64}$/D', (string) $key ) ? hash( 'sha256', $key ) : '';
}

// The legacy order store ignores wc_get_orders()'s HPOS-only meta_query.
// Apply both constraints before WordPress limits the result to one attempt.
add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', static function ( $query, $vars ) {
    if ( isset( $vars['ministore_order_meta'] ) ) {
        $query['meta_query'][] = $vars['ministore_order_meta'];
    }
    return $query;
}, 10, 2 );

function ministore_orders( $owner, $attempt = '' ) {
    $meta = array( array( 'key' => '_mini_owner', 'value' => $owner ) );
    if ( $attempt ) {
        $meta[] = array( 'key' => '_mini_attempt', 'value' => $attempt );
    }
    $meta_key = OrderUtil::custom_orders_table_usage_is_enabled() ? 'meta_query' : 'ministore_order_meta';
    return wc_get_orders( array(
        'type' => 'shop_order', 'limit' => $attempt ? 1 : -1,
        'status' => array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ),
        $meta_key => $meta,
    ) );
}

// Serialize retries and cancellations through the end of the request, including
// Woo session persistence. MariaDB releases this lock on connection close.
function ministore_lock( $owner ) {
    global $wpdb;
    return '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $owner ) );
}

function ministore_card_retry( $order, $request ) {
    return defined( 'MINISTORE_SANDBOX' ) && 'stripe' === $request['payment_method']
        && 'stripe' === $order->get_payment_method() && $order->has_status( 'failed' )
        && ! $order->get_date_paid() && ! $order->get_transaction_id()
        && $order->get_meta( '_mini_owner' ) === ministore_owner( $request )
        && $order->get_meta( '_mini_attempt' ) === $request->get_header( 'x_mini_attempt' );
}

add_filter( 'rest_pre_dispatch', static function ( $result, $server, $request ) {
    $owner = ministore_owner( $request );
    if ( ! $owner || '/wc/store/v1/checkout' !== $request->get_route() || 'POST' !== $request->get_method() ) {
        return $result;
    }
    if ( ! ministore_lock( $owner ) ) {
        return new WP_Error( 'mini_busy', 'Check your order history.', array( 'status' => 409 ) );
    }
    $existing = ministore_orders( $owner, $request->get_header( 'x_mini_attempt' ) )[0] ?? null;
    if ( $existing && ! ministore_card_retry( $existing, $request ) ) {
        return new WP_Error( 'mini_retry', 'Check your order history.', array( 'status' => 409 ) );
    }
    return $result;
}, 10, 3 );

add_action( 'woocommerce_store_api_checkout_update_order_from_request', static function ( $order, $request ) {
    $owner = ministore_owner( $request );
    if ( ! $owner ) {
        return;
    }
    $attempt = $request->get_header( 'x_mini_attempt' );
    $lines = array();
    foreach ( $order->get_items() as $item ) {
        $lines[] = array( $item->get_variation_id() ?: $item->get_product_id(), $item->get_quantity(), (int) wc_add_number_precision( $item->get_subtotal() ) );
    }
    $review = array( $lines, strtolower( $order->get_shipping_method() ), (int) wc_add_number_precision( $order->get_shipping_total() ),
        array_values( $order->get_coupon_codes() ), (int) wc_add_number_precision( $order->get_total() ) );
    $card = defined( 'MINISTORE_SANDBOX' ) && 'stripe' === $request['payment_method'];
    $existing = ministore_orders( $owner, $attempt )[0] ?? null;
    if ( ! wp_is_uuid( $attempt ) || ( ! $card && 'cod' !== $request['payment_method'] ) || $order->get_customer_id()
        || ( $existing && ( $existing->get_id() !== $order->get_id() || ! ministore_card_retry( $existing, $request ) ) )
        || ( $order->get_meta( '_mini_owner' ) && $order->get_meta( '_mini_owner' ) !== $owner )
        || hash( 'sha256', wp_json_encode( $review ) ) !== $request->get_header( 'x_mini_review' ) ) {
        throw new RouteException( 'mini_changed', 'Review your basket again.', 409 );
    }
    $order->update_meta_data( '_mini_owner', $owner );
    $order->update_meta_data( '_mini_attempt', $attempt );
}, 10, 2 );

add_action( 'woocommerce_order_status_changed', static function ( $id, $from, $to, $order ) {
    if ( $order->get_meta( '_mini_owner' ) ) {
        $events = (array) ( $order->get_meta( '_mini_events' ) ?: array() );
        $events[] = array( 'status' => $to, 'at' => gmdate( 'c' ) );
        $order->update_meta_data( '_mini_events', $events );
        $order->save_meta_data();
    }
}, 10, 4 );

function ministore_order_data( $order ) {
    $lines = array();
    foreach ( $order->get_items() as $item ) {
        $product = wc_get_product( $item->get_product_id() );
        $image = $product ? wp_get_attachment_url( $product->get_image_id() ) : '';
        $lines[] = array(
            'productId' => $product ? (int) $product->get_meta( '_mini_source_id' ) : 0,
            'variantId' => (string) $item->get_id(), 'variantLabel' => $item->get_meta( 'size' ) ?: 'Standard',
            'title' => $item->get_name(), 'quantity' => $item->get_quantity(),
            'image' => $image ? str_replace( wp_upload_dir()['baseurl'] . '/', '/woo-media/', $image ) : '',
            'total' => (int) wc_add_number_precision( $item->get_subtotal() ),
        );
    }
    return array(
        'id' => (string) $order->get_id(), 'attempt' => $order->get_meta( '_mini_attempt' ),
        'method' => $order->get_payment_method(), 'paid' => $order->is_paid() && (bool) $order->get_date_paid(),
        'createdAt' => gmdate( 'c', $order->get_date_created()->getTimestamp() ),
        'status' => $order->get_status(), 'events' => $order->get_meta( '_mini_events' ) ?: array(),
        'customer' => array(
            'name' => $order->get_formatted_billing_full_name(), 'email' => $order->get_billing_email(),
            'address' => $order->get_shipping_address_1(), 'city' => $order->get_shipping_city(),
            'postcode' => $order->get_shipping_postcode(),
        ),
        'quote' => array(
            'lines' => $lines, 'currency' => $order->get_currency(),
            'deliveryMethod' => strtolower( $order->get_shipping_method() ),
            'delivery' => (int) wc_add_number_precision( $order->get_shipping_total() ),
            'subtotal' => (int) wc_add_number_precision( $order->get_subtotal() ),
            'total' => (int) wc_add_number_precision( $order->get_total() ),
            'discount' => $order->get_coupon_codes() ? array(
                'code' => implode( ', ', $order->get_coupon_codes() ),
                'amount' => (int) wc_add_number_precision( $order->get_discount_total() ),
            ) : null,
        ),
    );
}

add_action( 'rest_api_init', static function () {
    register_rest_route( 'ministore/v1', '/orders', array(
        'methods' => 'POST',
        'permission_callback' => static fn( $request ) => (bool) ministore_owner( $request ),
        'callback' => static function ( $request ) {
            $owner = ministore_owner( $request );
            $cancel = $request->get_param( 'cancel' );
            if ( $cancel && ! ministore_lock( $owner ) ) {
                return new WP_Error( 'mini_busy', 'Try again shortly.', array( 'status' => 409 ) );
            }
            $orders = array();
            foreach ( ministore_orders( $owner ) as $order ) {
                // Check ownership independently of query support in the active data store.
                if ( $owner !== $order->get_meta( '_mini_owner' ) || $order->get_customer_id() || ! in_array( $order->get_payment_method(), array( 'cod', 'stripe' ), true ) ) {
                    continue;
                }
                if ( $cancel ) {
                    if ( 'cod' !== $order->get_payment_method() || (string) $order->get_id() !== $cancel || ! $order->has_status( array( 'processing', 'pending' ) )
                        || $order->get_transaction_id() || $order->get_date_paid() ) {
                        continue;
                    }
                    $order->update_status( 'cancelled', 'Cancelled by MiniStore guest.' );
                }
                $orders[] = ministore_order_data( $order );
            }
            return new WP_REST_Response( $orders, 200, array( 'Cache-Control' => 'private, no-store' ) );
        },
    ) );
} );
