<?php
// WP-CLI only. Exercise Woo's expiry query without changing shop settings.
defined( 'WP_CLI' ) || exit;
$product = wc_get_product( wc_get_product_id_by_sku( 'MINI-194' ) );
if ( ! $product || ! $product->get_stock_quantity() || wc_get_held_stock_quantity( $product ) ) {
    WP_CLI::error( 'Need available MINI-194 with no other holds.' );
}
$order = wc_create_order( array( 'status' => 'checkout-draft' ) );
$order->add_product( $product, 1 );
$order->save();
try {
    wc_reserve_stock_for_order( $order );
    global $wpdb;
    $duration = $wpdb->get_var( $wpdb->prepare(
        "SELECT TIMESTAMPDIFF(SECOND, timestamp, expires) FROM {$wpdb->wc_reserved_stock} WHERE order_id = %d",
        $order->get_id()
    ) );
    wc_release_stock_for_order( $order );
    printf( "Default hold %ds, after release %d.\n", $duration, wc_get_held_stock_quantity( $product ) );
    if ( (int) $duration !== 60 * (int) get_option( 'woocommerce_hold_stock_minutes' ) || wc_get_held_stock_quantity( $product ) ) {
        throw new RuntimeException( 'Unexpected default reservation or release.' );
    }
    $start = time();
    $stock = new Automattic\WooCommerce\Checkout\Helpers\ReserveStock();
    $stock->reserve_stock_for_order( $order, 1 );
    $before = wc_get_held_stock_quantity( $product );
    while ( wc_get_held_stock_quantity( $product ) && time() - $start < 70 ) {
        sleep( 1 );
    }
    printf( "Draft #%d, default %d min, one-minute probe held %d then %d after %ds.\n",
        $order->get_id(), get_option( 'woocommerce_hold_stock_minutes' ), $before,
        wc_get_held_stock_quantity( $product ), time() - $start );
    if ( 1 !== (int) $before || wc_get_held_stock_quantity( $product ) ) {
        throw new RuntimeException( 'Unexpected stock hold.' );
    }
} finally {
    wc_release_stock_for_order( $order );
}
