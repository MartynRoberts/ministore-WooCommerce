<?php
/**
 * Plugin Name: MiniStore public catalogue fields
 */
defined( 'ABSPATH' ) || exit;

// A static revision lets Next check reachability and edits without booting PHP
// for every keystroke. Only a random version string is written to uploads.
function ministore_catalogue_revision( $refresh = false ) {
    $path = wp_upload_dir()['basedir'] . '/ministore-revision.txt';
    if ( $refresh || ! is_file( $path ) ) {
        file_put_contents( $path, wp_generate_uuid4(), LOCK_EX );
    }
}
add_action( 'woocommerce_init', 'ministore_catalogue_revision' );
foreach ( array( 'woocommerce_after_product_object_save', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'trashed_post', 'untrashed_post', 'deleted_post', 'edited_term', 'wp_update_comment_count' ) as $hook ) {
    add_action( $hook, static fn() => ministore_catalogue_revision( true ) );
}

function ministore_available_units( $product ) {
    if ( ! $product->is_in_stock() || ! $product->is_purchasable() ) {
        return 0;
    }
    return $product->get_stock_quantity();
}

add_action( 'woocommerce_blocks_loaded', static function () {
    woocommerce_store_api_register_endpoint_data( array(
        'endpoint' => 'product',
        'namespace' => 'ministore',
        'data_callback' => static function ( $product ) {
            $sizes = array();
            if ( $product->is_type( 'variable' ) ) {
                foreach ( $product->get_visible_children() as $id ) {
                    $child = wc_get_product( $id );
                    if ( $child && $child->variation_is_visible() ) {
                        $sizes[] = array(
                            'id' => $id,
                            'sku' => $child->get_sku( 'edit' ),
                            'gtin' => $child->get_global_unique_id(),
                            'label' => $child->get_attribute( 'size' ),
                            'stock' => ministore_available_units( $child ),
                            'price' => (string) wc_add_number_precision( $child->get_price() ),
                        );
                    }
                }
            }
            return array(
                'seo' => \MiniStoreSEO\product_fields( $product ),
                'source' => (int) $product->get_meta( '_mini_source_id' ),
                'stock' => $sizes ? array_sum( array_column( $sizes, 'stock' ) ) : ministore_available_units( $product ),
                'sizes' => $sizes,
            );
        },
        'schema_callback' => static fn() => array(
            'seo' => array( 'type' => array( 'object', 'null' ), 'readonly' => true ),
            'source' => array( 'type' => 'integer', 'readonly' => true ),
            'stock' => array( 'type' => array( 'integer', 'null' ), 'readonly' => true ),
            'sizes' => array( 'type' => 'array', 'readonly' => true ),
        ),
    ) );
} );
