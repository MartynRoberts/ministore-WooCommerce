<?php
if ( ! get_option( 'ministore_fixture_v1' ) || ! ministore_local_shop() || ! defined( 'SMECore\BUSINESS_OPTION' ) ) {
    WP_CLI::error( 'Expected MiniStore with SME Core.' );
}
$input = json_decode( stream_get_contents( STDIN ), true, 512, JSON_THROW_ON_ERROR );
if ( ! get_option( 'ministore_editor' ) ) {
    $id = wp_insert_user( [
        'user_login' => 'store-editor', 'role' => 'editor', 'user_pass' => $input['password'],
        'user_email' => 'store-editor@example.invalid',
    ] );
    if ( is_wp_error( $id ) ) {
        WP_CLI::error( $id );
    }
    ( new WP_User( $id ) )->add_cap( \SMECore\BUSINESS_CAP );
    add_option( 'ministore_editor', $id );
}
add_option( \SMECore\BUSINESS_OPTION, [
    'name' => 'Mini Store', 'summary' => 'A local ecommerce demonstration. No goods are shipped.',
    'email' => 'help@example.invalid',
] );
if ( ! get_option( 'ministore_faqs' ) ) {
    update_option( \SMECore\MODULE_OPTION, array_unique( array_merge( \SMECore\enabled_modules(), [ 'faqs' ] ) ) );
    if ( ! post_type_exists( 'sme_faq' ) ) {
        \SMECore\register_content_modules();
    }
    $ids = [];
    foreach ( [
        'Delivery' => 'Standard delivery costs £3.50 below £100 and is free from £100 after discounts.',
        'Returns' => 'This is a demonstration. There are no physical goods to return.',
    ] as $question => $answer ) {
        $id = wp_insert_post( [
            'post_type' => 'sme_faq', 'post_title' => $question, 'post_status' => 'publish',
            'meta_input' => [ '_sme_shared' => [ 'answer' => $answer, 'category' => '', 'order' => (string) count( $ids ) ] ],
        ], true );
        if ( is_wp_error( $id ) ) {
            WP_CLI::error( $id );
        }
        $ids[] = $id;
    }
    add_option( 'ministore_faqs', $ids );
}

function mini_import_photo( $path ) {
    $source = '/ministore-public/' . basename( $path );
    $key = 'ministore_photo_' . basename( $path );
    if ( get_option( $key ) ) {
        return get_option( $key );
    }
    $temp = wp_tempnam( $source );
    if ( ! copy( $source, $temp ) ) {
        WP_CLI::error( 'Missing homepage photo.' );
    }
    $id = media_handle_sideload( [ 'name' => basename( $source ), 'tmp_name' => $temp ], 0 );
    if ( is_wp_error( $id ) ) {
        WP_CLI::error( $id );
    }
    add_option( $key, $id );
    return $id;
}
if ( false === get_option( \MiniStoreContent\OPTION ) ) {
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $home = $input['home'];
    $term_id = static fn( $slug ) => (int) ( get_term_by( 'slug', $slug, 'product_cat' )->term_id ?? 0 );
    $home['categories'] = array_map( $term_id, $home['categories'] );
    $home['hero'] = mini_import_photo( $home['hero'] );
    foreach ( $home['tiles'] as &$tile ) {
        $tile['image'] = mini_import_photo( $tile['image'] );
        $tile['category'] = $term_id( $tile['category'] );
    }
    unset( $tile );
    $home['products'] = array_map( static fn( $id ) => $input['ids'][$id], $home['products'] );
    add_option( \MiniStoreContent\OPTION, $home );
}
require '/ministore-cli/home.php';
WP_CLI::success( 'MiniStore content initialised.' );
