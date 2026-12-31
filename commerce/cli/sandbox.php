<?php
if ( 'local' !== wp_get_environment_type() || ! get_option( 'ministore_fixture_v1' ) || 'http://localhost:8898' !== home_url() ) {
    WP_CLI::error( 'Expected local MiniStore.' );
}
$id = wc_get_product_id_by_sku( 'FIXTURE-stripe' );
if ( ! $id ) {
    $item = new WC_Product_Simple();
    $item->set_name( 'Local test - Stripe' );
    $item->set_sku( 'FIXTURE-stripe' );
    $item->set_catalog_visibility( 'hidden' );
    $item->set_regular_price( '1.00' );
    $item->set_manage_stock( true );
    $item->set_stock_quantity( 100 );
    $id = $item->save();
}
$item = wc_get_product( $id );
if ( ! $item->managing_stock() || 'hidden' !== $item->get_catalog_visibility() || 1.0 !== (float) $item->get_price() ) {
    WP_CLI::error( 'Check Stripe fixture.' );
}
[ $email, $cancel ] = array_pad( explode( '|', trim( stream_get_contents( STDIN ) ) ), 2, '' );
if ( ! preg_match( '/^sandbox-[a-f0-9]{16}@example\.invalid$/D', $email ) ) {
    WP_CLI::error( 'Expected sandbox guest.' );
}
$orders = array();
foreach ( wc_get_orders( array( 'billing_email' => $email, 'type' => 'shop_order' ) ) as $order ) {
    if ( $cancel && $order->has_status( 'pending' ) && $order->get_meta( '_stripe_intent_id' ) === $cancel ) {
        $order->update_status( 'cancelled', 'Abandoned test challenge. Stripe intent cancelled by sandbox runner.' );
    }
    $orders[] = array( 'id' => $order->get_id(), 'status' => $order->get_status(), 'paid' => $order->is_paid(),
        'total' => $order->get_total(), 'refunded' => $order->get_total_refunded(), 'intent' => $order->get_meta( '_stripe_intent_id' ) );
}
echo wp_json_encode( array( 'id' => $id, 'stock' => $item->get_stock_quantity(), 'held' => wc_get_held_stock_quantity( $item ), 'orders' => $orders ) );
