<?php
// Exercise the native save handlers without resaving product prices, dates or stock.
if ( ! defined( 'WP_CLI' ) || ! ministore_local_shop() || ! get_option( 'ministore_fixture_v1' ) ) {
    throw new RuntimeException( 'Use the local MiniStore fixture only.' );
}
function mini_seo_check( $ok, $message ) {
    if ( ! $ok ) {
        throw new RuntimeException( $message );
    }
}
$admin = get_user_by( 'login', 'admin' );
$editor = get_user_by( 'login', 'store-editor' );
mini_seo_check( $admin && $editor, 'Expected the local editor and administrator.' );
wp_set_current_user( $editor->ID );
$home = \MiniStoreContent\home_id();
mini_seo_check( ! current_user_can( 'manage_options' ) &&
    ! current_user_can( 'edit_post_meta', $home, '_ministore_seo_hidden' ) &&
    current_user_can( 'edit_post_meta', $home, '_ministore_seo_title' ), 'Incorrect Home capabilities.' );
$products = wc_get_products( [ 'limit' => 1, 'status' => 'publish', 'visibility' => 'visible', 'orderby' => 'ID', 'order' => 'ASC' ] );
$product = $products[0];
$term = get_term( $product->get_category_ids()[0] );
foreach ( [ 'post' => $product->get_id(), 'term' => $term->term_id ] as $type => $id ) {
    foreach ( \MiniStoreSEO\FIELDS as $key => $label ) {
        mini_seo_check( ! metadata_exists( $type, $id, \MiniStoreSEO\META . $key ), 'Test requires an unconfigured record.' );
    }
    $read = static fn() => 'post' === $type ? \MiniStoreSEO\product_fields( $product ) : \MiniStoreSEO\payload()['categories']->{$term->slug};
    try {
        $_POST['mini'] = [ 'title' => '<b>Sample</b>', 'description' => 'Description', 'hidden' => '1' ];
        wp_set_current_user( $editor->ID );
        $_POST['mini_nonce'] = wp_create_nonce( "mini_$type$id" );
        \MiniStoreSEO\save( $id, $type );
        mini_seo_check( ! $read()['hidden'] && empty( $read()['title'] ), 'Unauthorised changes.' );
        wp_set_current_user( $admin->ID );
        \MiniStoreSEO\save( $id, $type );
        mini_seo_check( empty( $read()['title'] ), 'Accepted wrong user nonce.' );
        $_POST['mini_nonce'] = wp_create_nonce( "mini_$type$id" );
        \MiniStoreSEO\save( $id, $type );
        mini_seo_check( 'Sample' === $read()['title'] && $read()['hidden'], 'Missing protected override.' );
        $_POST['mini']['title'] = '';
        \MiniStoreSEO\save( $id, $type );
        mini_seo_check( empty( $read()['title'] ) && 'Description' === $read()['description'], 'Clear damaged sibling.' );
    } finally {
        foreach ( [ 'title' => 'Sample', 'description' => 'Description', 'hidden' => '1' ] as $key => $value ) {
            delete_metadata( $type, $id, \MiniStoreSEO\META . $key, $value );
        }
    }
}
WP_CLI::success( 'Product, category, Home capabilities, nonces, sanitisation and clearing passed.' );
