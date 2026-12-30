<?php
if ( 'local' !== wp_get_environment_type() || 'http://localhost:8898' !== home_url()
    || ! get_option( 'ministore_fixture_v1' ) || ! has_filter( 'pre_wp_mail' ) || 'GBP' !== get_woocommerce_currency() ) {
    WP_CLI::error( 'Expected local UK fixture with captured mail.' );
}

$seed = 'seed' === trim( stream_get_contents( STDIN ) );
$rates = get_option( 'ministore_rates' );
if ( ! $rates && $seed ) {
    if ( WC_Shipping_Zones::get_zones() ) {
        WP_CLI::error( 'Review existing shipping zones before creating the UK fixture.' );
    }
    $zone = new WC_Shipping_Zone();
    $zone->set_zone_name( 'MiniStore UK' );
    $zone->add_location( 'GB', 'country' );
    $zone->save();
    $rates = array();
    foreach ( array( 'Standard' => '3.50', 'Premium' => '4.50', 'Next-day' => '5.00' ) as $label => $cost ) {
        $id = $zone->add_shipping_method( 'flat_rate' );
        update_option( "woocommerce_flat_rate_{$id}_settings", array(
            'title' => $label, 'cost' => $cost, 'tax_status' => 'none',
        ) );
        $rates[ $label ] = "flat_rate:$id";
    }
    update_option( 'woocommerce_calc_taxes', 'no' );
    update_option( 'woocommerce_enable_coupons', 'yes' );
    update_option( 'woocommerce_cod_settings', array(
        'enabled' => 'yes', 'enable_for_virtual' => 'no', 'enable_for_methods' => array_values( $rates ),
        'title' => 'Cash on delivery', 'instructions' => 'Demo only. Payment due on delivery.',
    ) );
    WC_Cache_Helper::get_transient_version( 'shipping', true );
    add_option( 'ministore_rates', $rates );
}
if ( ! $rates || wc_tax_enabled() || ! wc_coupons_enabled() ) {
    WP_CLI::error( 'Check UK delivery, tax and coupon settings.' );
}

// Remember IDs independently of editable SKUs, emails, codes and order statuses.
$ids = get_option( 'ministore_trading_ids', array() );
$record = static function ( $key, $create ) use ( &$ids, $seed ) {
    if ( empty( $ids[ $key ] ) ) {
        if ( ! $seed || ! ( $ids[ $key ] = $create() ) ) {
            WP_CLI::error( "Missing fixture $key." );
        }
        update_option( 'ministore_trading_ids', $ids );
    }
    return $ids[ $key ];
};
foreach ( array( 'history' => '20.00', 'boundary' => '99.99', 'penny' => '0.01' ) as $key => $price ) {
    $record( $key, static function () use ( $key, $price ) {
        $item = new WC_Product_Simple();
        $item->set_name( "Local test – $key" );
        $item->set_sku( "FIXTURE-$key" );
        $item->set_catalog_visibility( 'hidden' );
        $item->set_regular_price( $price );
        $item->set_manage_stock( false );
        return $item->save();
    } );
    $item = wc_get_product( $ids[ $key ] );
    if ( ! $item || $item->managing_stock() || 'hidden' !== $item->get_catalog_visibility() || (float) $price !== (float) $item->get_price() ) {
        WP_CLI::error( "Check hidden $key product." );
    }
}
foreach ( array( 'mini-five', 'mini-expired', 'mini-hundred' ) as $code ) {
    $record( $code, static function () use ( $code ) {
        $coupon = new WC_Coupon();
        $coupon->set_code( $code );
        $coupon->set_discount_type( 'fixed_cart' );
        $coupon->set_amount( 5 );
        if ( 'mini-expired' === $code ) {
            $coupon->set_date_expires( '2020-01-01' );
        } elseif ( 'mini-hundred' === $code ) {
            $coupon->set_minimum_amount( 100 );
        }
        return $coupon->save();
    } );
}
foreach ( array( 'one', 'two' ) as $key ) {
    $record( $key, static function () use ( $key ) {
        $customer = new WC_Customer();
        $customer->set_username( "mini-fixture-$key" );
        $customer->set_email( "mini-$key@example.invalid" );
        $customer->set_password( wp_generate_password( 32 ) );
        $customer->set_first_name( 'Example' );
        $customer->set_last_name( ucfirst( $key ) );
        $address = array(
            'first_name' => 'Example', 'last_name' => ucfirst( $key ),
            'address_1' => '1 Fictional Lane', 'city' => 'London', 'postcode' => 'SW1A 1AA', 'country' => 'GB',
        );
        $customer->set_billing_email( $customer->get_email() );
        foreach ( $address as $field => $value ) {
            $customer->{"set_billing_$field"}( $value );
            $customer->{"set_shipping_$field"}( $value );
        }
        return $customer->save();
    } );
}
foreach ( array( 'pending', 'processing', 'completed', 'cancelled' ) as $index => $status ) {
    $customer = new WC_Customer( $ids[ $index % 2 ? 'two' : 'one' ] );
    $id = $record( $status, static function () use ( $customer, $ids, $rates, $index, $status ) {
        $order = new WC_Order();
        $order->set_created_via( 'ministore-fixture' );
        $order->set_date_created( "2025-01-0" . ( $index + 1 ) . ' 12:00:00' );
        $order->set_customer_id( $customer->get_id() );
        $order->set_address( $customer->get_data()['billing'], 'billing' );
        $order->set_address( $customer->get_data()['shipping'], 'shipping' );
        $order->set_payment_method( 'cod' );
        $order->set_payment_method_title( 'Cash on delivery' );
        $order->add_product( wc_get_product( $ids['history'] ), 1 );
        $shipping = new WC_Order_Item_Shipping();
        $shipping->set_method_id( 'flat_rate' );
        $shipping->set_instance_id( explode( ':', $rates['Standard'] )[1] );
        $shipping->set_method_title( 'Standard' );
        $shipping->set_total( '3.50' );
        $order->add_item( $shipping );
        $order->calculate_totals();
        $order->set_status( $status );
        return $order->save();
    } );
    if ( $seed ) {
        // Local cron may be idle. Populate the Customers report from the stored order.
        Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\DataStore::sync_order( $id );
    } else {
        $order = wc_get_order( $id );
        if ( ! $order || ! $order->has_status( $status ) || $customer->get_id() !== $order->get_customer_id()
            || 2350 !== (int) wc_add_number_precision( $order->get_total() )
            || 350 !== (int) wc_add_number_precision( $order->get_shipping_total() )
            || $ids['history'] !== array_values( $order->get_items() )[0]->get_product_id() ) {
            WP_CLI::error( "Check $status fixture." );
        }
    }
}
echo wp_json_encode( $ids );
