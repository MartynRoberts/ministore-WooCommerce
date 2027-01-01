<?php
namespace MiniStoreContent;

defined( 'ABSPATH' ) || exit;

add_filter( 'block_editor_settings_all', static function ( $settings, $context ) {
    if ( home_id() && ( $context->post->ID ?? null ) === home_id() ) {
        $settings['templateLock'] = 'all';
        $settings['canLockBlocks'] = false;
        $settings['codeEditingEnabled'] = false;
        $settings['allowedBlockTypes'] = array_map( static fn( $name ) => 'ministore/' . $name, SECTIONS );
    }
    return $settings;
}, 20, 2 );

function editing_home(): bool {
    global $post;
    return is_admin() && home_id() && ( $post->ID ?? null ) === home_id() && current_user_can( 'edit_post', home_id() );
}

add_action( 'enqueue_block_assets', static function () {
    if ( editing_home() ) {
        wp_enqueue_style( 'mini-home', WPMU_PLUGIN_URL . '/home/editor.css', [], filemtime( __DIR__ . '/editor.css' ) );
    }
} );

add_action( 'enqueue_block_editor_assets', static function () {
    if ( ! editing_home() ) {
        return;
    }
    $products = [];
    $categories = [];
    foreach ( wc_get_products( [ 'status' => 'publish', 'limit' => -1, 'orderby' => 'ID', 'order' => 'ASC' ] ) as $product ) {
        $id = $product->get_id();
        if ( 'visible' !== $product->get_catalog_visibility() || ! $product->get_meta( '_mini_source_id' ) || get_post_field( 'post_password', $id ) ) {
            continue;
        }
        $photo = wp_get_attachment_image_url( $product->get_image_id(), 'medium' );
        $products[] = [
            'value' => $id, 'label' => $product->get_name(), 'photo' => $photo,
            'price' => html_entity_decode( wp_strip_all_tags( wc_price( $product->get_price() ) ) ),
        ];
        foreach ( $product->get_category_ids() as $term ) {
            if ( ! isset( $categories[$term] ) && category( $term ) ) {
                $categories[$term] = [
                    'value' => $term, 'label' => get_term( $term )->name, 'photo' => $photo,
                ];
            }
        }
    }
    wp_enqueue_script( 'mini-home', WPMU_PLUGIN_URL . '/home/editor.js',
        [ 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-core-data', 'wp-data' ],
        filemtime( __DIR__ . '/editor.js' ), true );
    wp_add_inline_script( 'mini-home', 'window.miniHome=' . wp_json_encode( [
        'products' => $products, 'categories' => array_values( $categories ),
    ], JSON_HEX_TAG ) . ';', 'before' );
} );
