<?php
$id = (int) stream_get_contents( STDIN );
$order = wc_get_order( $id );
if ( ! $order || ! $order->has_status( 'processing' ) || 'cod' !== $order->get_payment_method()
    || $order->get_transaction_id() || 'GBP' !== $order->get_currency()
    || 10349 !== (int) wc_add_number_precision( $order->get_total() )
    || 350 !== (int) wc_add_number_precision( $order->get_shipping_total() )
    || 1 !== $order->get_item_count()
    || get_option( 'ministore_trading_ids' )['boundary'] !== array_values( $order->get_items() )[0]->get_product_id() ) {
    WP_CLI::error( "Check control order #$id before retrying." );
}
WP_CLI::success( "Verified stored COD order #$id, no transaction ID." );
