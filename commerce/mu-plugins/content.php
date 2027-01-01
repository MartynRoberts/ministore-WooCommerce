<?php
/** Plugin Name: MiniStore public content v1 */
namespace MiniStoreContent;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/home/page.php';
require_once __DIR__ . '/home/preview.php';
require_once __DIR__ . '/home/editor.php';

const OPTION = 'ministore_home_v1';
const COPY = [
    'tagline' => 'Hero tagline', 'button' => 'Hero button',
    'popular' => 'Popular categories heading', 'categoryButton' => 'Category button',
    'promotions' => 'Promotional section heading (screen readers)', 'shop' => 'Promotion button',
    'featured' => 'Featured products heading', 'view' => 'View all label',
];

function image_path( $id ) {
    if ( ! $id || 'attachment' !== get_post_type( $id ) || 'publish' !== get_post_status( $id )
        || ! in_array( get_post_mime_type( $id ), [ 'image/jpeg', 'image/png', 'image/webp' ], true ) ) {
        return '';
    }
    $file = wp_get_original_image_path( $id );
    $root = wp_get_upload_dir()['basedir'] . '/';
    if ( ! $file || ! str_starts_with( $file, $root ) || ! is_file( $file ) || ! wp_getimagesize( $file ) ) {
        return '';
    }
    return '/woo-media/' . substr( $file, strlen( $root ) );
}

function category( $id ) {
    $term = $id ? get_term( (int) $id, 'product_cat' ) : null;
    return $term instanceof \WP_Term ? $term->slug : '';
}

function content() {
    $business = function_exists( 'SMECore\public_business' ) ? \SMECore\public_business() : [];
    $faqs = [];
    if ( post_type_exists( 'sme_faq' ) ) {
        foreach ( \SMECore\shared_entries( 'sme_faq' ) as $item ) {
            $faqs[] = [ 'question' => $item['title'], 'answer' => $item['answer'] ];
        }
    }
    return [
        'business' => array_filter( array_intersect_key( $business, array_flip( [ 'name', 'summary', 'email', 'phone' ] ) ), 'is_string' ),
        'faqs' => $faqs, 'home' => project_home( published_home() ),
    ];
}

function project_home( array $data ): array {
    $home = [];
    foreach ( COPY as $key => $label ) {
        $home[$key] = sanitize_text_field( $data[$key] ?? '' );
    }
    $home['hero'] = image_path( (int) ( $data['hero'] ?? 0 ) );
    foreach ( [ 'destination', 'viewDestination' ] as $key ) {
        $home[$key] = category( $data[$key] ?? 0 );
    }
    $home['categories'] = array_map( __NAMESPACE__ . '\category', (array) ( $data['categories'] ?? [] ) );
    $home['products'] = [];
    foreach ( $data['products'] ?? [] as $id ) {
        $product = $id ? wc_get_product( (int) $id ) : false;
        if ( $product && 'publish' === $product->get_status() && 'visible' === $product->get_catalog_visibility()
            && ! get_post_field( 'post_password', $id ) && 'product' === get_post_type( $id ) ) {
            $home['products'][] = (int) $product->get_meta( '_mini_source_id' );
        }
    }
    for ( $i = 0; $i < 4; $i++ ) {
        $tile = $data['tiles'][$i] ?? [];
        $home['tiles'][] = [
            'title' => sanitize_text_field( $tile['title'] ?? '' ),
            'image' => image_path( (int) ( $tile['image'] ?? 0 ) ),
            'category' => category( $tile['category'] ?? 0 ),
        ];
    }
    return $home;
}

add_action( 'rest_api_init', static function () {
    register_rest_route( 'ministore/v1', '/content', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => static fn() => new \WP_REST_Response( content(), 200, [ 'Cache-Control' => 'no-store' ] ),
    ] );
} );

// Next owns public search results and structured product data.
add_filter( 'woocommerce_structured_data_product', '__return_empty_array' );
remove_action( 'wp_head', 'rel_canonical' );
