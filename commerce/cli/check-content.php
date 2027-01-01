<?php
if ( ! get_option( 'ministore_fixture_v1' ) || 'http://localhost:8898' !== home_url() || ! post_type_exists( 'sme_faq' ) ) {
    WP_CLI::error( 'Expected local MiniStore with SME Core FAQs.' );
}
$editor = get_user_by( 'id', get_option( 'ministore_editor' ) );
if ( ! $editor || user_can( $editor, 'manage_options' ) || ! user_can( $editor, 'publish_pages' ) || ! user_can( $editor, \SMECore\BUSINESS_CAP ) ) {
    WP_CLI::error( 'Unexpected editor permissions.' );
}
$before = \MiniStoreContent\content();
$home_id = \MiniStoreContent\home_id();
$home_page = get_post( $home_id );
if ( ! $home_id || (int) get_option( 'page_on_front' ) !== $home_id || 'page' !== get_option( 'show_on_front' )
    || ! user_can( $editor, 'edit_post', $home_id ) || ! \MiniStoreContent\parse_home( $home_page->post_content ) ) {
    WP_CLI::error( 'Missing editable Gutenberg front page.' );
}
$probe = \MiniStoreContent\serialize_home( [
    'tagline' => '<b>New copy</b>', 'categories' => range( 1, 12 ), 'products' => range( 1, 12 ),
] );
$parsed = \MiniStoreContent\parse_home( $probe );
if ( 'New copy' !== $parsed['tagline'] || 8 !== count( $parsed['categories'] ) || 10 !== count( $parsed['products'] )
    || 4 !== count( $parsed['tiles'] ) || \MiniStoreContent\parse_home( $probe . $probe )
    || \MiniStoreContent\parse_home( $probe . '<!-- wp:paragraph /-->' ) ) {
    WP_CLI::error( 'Unexpected Home validation.' );
}
$missing = \MiniStoreContent\project_home( [ 'products' => [ $home_id ], 'categories' => [ PHP_INT_MAX ], 'hero' => $home_id ] );
if ( $missing['products'] || $missing['hero'] || [ '' ] !== $missing['categories'] ) {
    WP_CLI::error( 'Unavailable records reached the storefront.' );
}
add_filter( 'option_sme_core_business', static fn( $row ) => $row + [
    'recipient' => 'private@example.invalid', 'company_no' => 'private', 'customer' => 'private',
] );
add_filter( 'option_ministore_home_v1', static fn( $row ) => $row + [ 'settings' => 'private' ] );
$ids = [];
try {
    foreach ( [ 'draft', 'private', 'publish' ] as $status ) {
        $id = wp_insert_post( [
            'post_type' => 'sme_faq', 'post_status' => $status, 'post_title' => 'Private probe',
            'post_password' => 'publish' === $status ? wp_generate_password() : '',
            'meta_input' => [ '_sme_shared' => [ 'answer' => 'Private answer', 'category' => '', 'order' => '0' ] ],
        ], true );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( 'Cannot create FAQ probe.' );
        }
        $ids[] = $id;
    }
    $response = rest_do_request( '/ministore/v1/content' );
    if ( 200 !== $response->get_status() || $before !== $response->get_data() ) {
        throw new RuntimeException( 'Private fields changed public content.' );
    }
    foreach ( [ '/wp/v2/sme_faq', '/wp/v2/settings', '/wc/v3/customers', '/wc/v3/orders' ] as $path ) {
        $status = rest_do_request( $path )->get_status();
        if ( ! in_array( $status, [ 401, 403, 404 ], true ) ) {
            throw new RuntimeException( "Unexpected anonymous access to $path" );
        }
        WP_CLI::log( "$path $status" );
    }
} finally {
    foreach ( $ids as $id ) {
        wp_delete_post( $id, true );
    }
}
WP_CLI::success( 'Public content, FAQ visibility and editor permissions.' );
