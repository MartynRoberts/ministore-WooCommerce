<?php
namespace MiniStoreSEO;
defined( 'ABSPATH' ) || exit;

// The starter service checkbox requires a WordPress-rendered page and provider.
add_action( 'add_meta_boxes_page', static function () {
    remove_meta_box( 'sme-service-schema', 'page', 'side' );
}, 20 );

// Only Home uses the page meta. Keep edit data out of public WP page responses.
add_action( 'init', static function () {
    foreach ( FIELDS as $key => $label ) {
        register_post_meta( 'page', META . $key, [
            'single' => true, 'type' => 'string', 'default' => '',
            'show_in_rest' => [ 'schema' => [ 'context' => [ 'edit' ], 'maxLength' => 600 ] ],
            'revisions_enabled' => 'hidden' !== $key,
            'sanitize_callback' => static fn( $value ) => clean( $key, $value ),
            'auth_callback' => static fn( $allowed, $meta, $id, $user ) =>
                $id === \MiniStoreContent\home_id() && user_can( $user, 'edit_post', $id )
                && ( 'hidden' !== $key || user_can( $user, 'manage_options' ) ),
        ] );
    }
} );

// Gutenberg submits the complete meta object. Never include keys the editor
// cannot save, even when they contain an empty registered default.
add_filter( 'rest_prepare_page', static function ( $response, $post, $request ) {
    $data = $response->get_data();
    if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
        foreach ( FIELDS as $key => $label ) {
            if ( 'edit' !== $request['context'] || $post->ID !== \MiniStoreContent\home_id()
                || ( 'hidden' === $key && ! current_user_can( 'manage_options' ) ) ) {
                unset( $data['meta'][ META . $key ] );
            }
        }
        $response->set_data( $data );
    }
    return $response;
}, 10, 3 );

add_action( 'enqueue_block_editor_assets', static function () {
    if ( ! \MiniStoreContent\editing_home() ) {
        return;
    }
    $options = get_option( OPTION, [] )['general'] ?? [];
    $settings = $options + defaults();
    $title = strtr( $settings['homeTemplate'], [
        '%site_name%' => $settings['site'], '%separator%' => $settings['separator'], '%page_title%' => $settings['defaultTitle'],
    ] );
    wp_enqueue_script( 'mini-search', WPMU_PLUGIN_URL . '/seo/home.js',
        [ 'wp-plugins','wp-editor','wp-block-editor','wp-data','wp-element','wp-components' ], filemtime( __DIR__ . '/home.js' ), true );
    wp_localize_script( 'mini-search', 'miniSearch', [
        'url' => storefront() . '/', 'title' => $title, 'prefix' => META,
        'description' => $settings['description'] ?? 'Explore Mini Store, a full-stack ecommerce portfolio project with product discovery, favourites, basket, checkout, inventory reservations and order management.',
        'admin' => current_user_can( 'manage_options' ),
    ] );
} );

add_action( 'admin_enqueue_scripts', static function () {
    $screen = get_current_screen();
    if ( 'product' === $screen->id || 'edit-product_cat' === $screen->id || str_ends_with( $screen->id, '_page_ministore-seo' ) ) {
        wp_enqueue_media();
        wp_enqueue_script( 'mini-media', WPMU_PLUGIN_URL . '/seo/media.js', [ 'media-editor' ], filemtime( __DIR__ . '/media.js' ), true );
    }
} );

function box( $id, $type ) {
    wp_nonce_field( "mini_$type$id", 'mini_nonce' );
    echo '<p>Leave blank for automatic titles, descriptions and images. Clear a field to restore its default.</p>';
    controls( FIELDS, fields( $id, $type ) );
}

add_action( 'add_meta_boxes_product', static function () {
    add_meta_box( 'mini-search', 'Search appearance', static fn( $post ) => box( $post->ID, 'post' ), 'product' );
} );
add_action( 'product_cat_edit_form_fields', static function ( $term ) {
    echo '<tr class="form-field"><th scope="row">Search appearance</th><td>';
    box( $term->term_id, 'term' );
    echo '</td></tr>';
} );

function save( $id, $type ) {
    if ( ! isset( $_POST['mini_nonce'], $_POST['mini'] ) || ! is_string( $_POST['mini_nonce'] ) || ! is_array( $_POST['mini'] ) ||
        ! wp_verify_nonce( $_POST['mini_nonce'], "mini_$type$id" ) || ! current_user_can( 'edit_' . $type, $id ) ) {
        return;
    }
    foreach ( FIELDS as $key => $label ) {
        if ( 'hidden' === $key && ! current_user_can( 'manage_options' ) ) {
            continue;
        }
        if ( 'hidden' !== $key && ! isset( $_POST['mini'][$key] ) ) {
            continue;
        }
        $value = clean( $key, wp_unslash( $_POST['mini'][$key] ?? '' ) );
        if ( '' === $value ) {
            delete_metadata( $type, $id, META . $key );
        } else {
            update_metadata( $type, $id, META . $key, wp_slash( $value ) );
        }
    }
}
add_action( 'save_post_product', static function ( $id ) {
    if ( ! wp_is_post_autosave( $id ) && ! wp_is_post_revision( $id ) ) {
        save( $id, 'post' );
    }
} );
add_action( 'edited_product_cat', static fn( $id ) => save( $id, 'term' ) );
