<?php
/** Plugin Name: MiniStore headless SEO */
namespace MiniStoreSEO;

defined( 'ABSPATH' ) || exit;

const OPTION = 'ministore_seo_v1';
const META = '_ministore_seo_';
const FIELDS = [
    'title' => 'SEO title', 'description' => 'Meta description',
    'socialTitle' => 'Sharing title', 'socialDescription' => 'Sharing description',
    'image' => 'Sharing image', 'hidden' => 'Exclude from search and sitemap',
];

require_once __DIR__ . '/seo/settings.php';
require_once __DIR__ . '/seo/editor.php';

function image( $id ) {
    $path = \MiniStoreContent\image_path( (int) $id );
    if ( ! $path ) {
        return null;
    }
    [$width, $height] = wp_getimagesize( wp_get_original_image_path( $id ) );
    return [ 'url' => $path, 'width' => $width, 'height' => $height,
        'alt' => sanitize_text_field( get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ];
}

function fields( $id, $type = 'post' ) {
    $out = [];
    foreach ( FIELDS as $key => $label ) {
        $value = get_metadata( $type, $id, META . $key, true );
        if ( $value ) {
            $out[$key] = $value;
        }
    }
    return $out;
}

function project( array $data ) {
    foreach ( [ 'image', 'logo' ] as $key ) {
        if ( isset( $data[$key] ) ) {
            $data[$key] = image( $data[$key] );
        }
    }
    $data['hidden'] = ! empty( $data['hidden'] );
    return $data;
}

function product_fields( $product ) {
    $id = $product->get_id();
    if ( 'publish' !== get_post_status( $id ) || get_post_field( 'post_password', $id )
        || 'visible' !== $product->get_catalog_visibility() || 'product' !== get_post_type( $id ) ) {
        return null;
    }
    return project( fields( $id ) ) + [
        'modified' => get_post_modified_time( 'c', true, $id ),
        'gtin' => $product->get_global_unique_id(),
    ];
}

function organisation() {
    $data = function_exists( 'SMECore\public_business' ) ? \SMECore\public_business() : [];
    $type = $data['local_type'] ?? '';
    $locations = [];
    if ( $type && function_exists( 'SMECore\location_schema' ) ) {
        foreach ( array_merge( [ $data ], $data['branches'] ?? [] ) as $row ) {
            $place = \SMECore\location_schema( $row, $type );
            if ( $place ) {
                $locations[ hash( 'sha256', wp_json_encode( $place['address'] ) ) ] = $place;
            }
        }
    }
    return [
        'locations' => (object) $locations,
        'profiles' => array_values( array_filter( array_intersect_key( $data, array_flip( [ 'instagram','facebook','linkedin','profile' ] ) ) ) ),
    ] + array_intersect_key( $data, array_flip( [ 'name','summary','phone','email','legal_name','company_no','vat' ] ) );
}

function payload() {
    $options = get_option( OPTION, [] );
    $categories = [];
    $terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => true ] );
    foreach ( is_wp_error( $terms ) ? [] : $terms as $term ) {
        $id = $term->term_id;
        $categories[$term->slug] = project( fields( $id, 'term' ) ) + [
            'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
            'intro' => sanitize_text_field( $term->description ),
            'photo' => image( get_term_meta( $id, 'thumbnail_id', true ) ),
        ];
    }
    $global = $options['general'] ?? [];
    if ( get_option( 'ministore_rates' ) ) {
        unset( $global['rate'], $global['handling'], $global['transit'] );
    }
    return [
        'version' => 1, 'production' => 'production' === wp_get_environment_type(), 'global' => project( $global ),
        'home' => project( \MiniStoreContent\published_home() ? fields( \MiniStoreContent\home_id() ) : [ 'hidden' => true ] ),
        'help' => project( $options['help'] ?? [] ), 'shop' => project( $options['shop'] ?? [] ),
        'categories' => (object) $categories, 'organisation' => organisation(),
    ];
}

add_action( 'rest_api_init', static function () {
    register_rest_route( 'ministore/v1', '/seo', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => static fn() => new \WP_REST_Response( payload(), 200, [ 'Cache-Control' => 'no-store' ] ),
    ] );
} );

// The separate WP origin must never compete with the public storefront.
add_filter( 'wp_sitemaps_enabled', '__return_false' );
add_action( 'send_headers', static function () {
    header( 'X-Robots-Tag: noindex, nofollow', true );
} );
add_filter( 'wp_robots', static fn() => [ 'noindex' => true, 'nofollow' => true ], PHP_INT_MAX );
add_action( 'pre_get_posts', static function ( $query ) {
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST && 'product' === $query->get( 'post_type' ) ) {
        $query->set( 'has_password', false );
    }
} );
add_action( 'save_post_product', static fn() => ministore_catalogue_revision( true ), 100 );
