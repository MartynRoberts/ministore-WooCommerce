<?php
namespace MiniStoreContent;

defined( 'ABSPATH' ) || exit;

// Gutenberg obtains this link from the current user's server-side autosave.
add_filter( 'preview_post_link', static function ( $url, $post ) {
    return $post->ID === home_id() ? admin_url( 'admin-post.php?action=ministore_preview' ) : $url;
}, 10, 2 );

// On wp-env the initial permalink preview reaches WordPress directly.
add_action( 'template_redirect', static function () {
    if ( is_preview() && home_id() && get_queried_object_id() === home_id() ) {
        wp_safe_redirect( admin_url( 'admin-post.php?action=ministore_preview' ) );
        exit;
    }
} );

add_action( 'admin_post_ministore_preview', static function () {
    if ( ! home_id() || ! current_user_can( 'edit_post', home_id() ) ) {
        wp_die( 'Cannot preview Home.', '', [ 'response' => 403 ] );
    }
    $token = bin2hex( random_bytes( 32 ) );
    set_transient( 'mini_preview_' . hash( 'sha256', $token ), [
        'user' => get_current_user_id(),
        'session' => hash( 'sha256', wp_get_session_token() ),
    ], 300 );
    setcookie( 'mini_preview', $token, [
        'expires' => time() + 300, 'path' => '/home-preview', 'secure' => is_ssl(),
        'httponly' => true, 'samesite' => 'Strict',
    ] );
    nocache_headers();
    $base = 'http://localhost:8898' === home_url() ? 'http://localhost:3000' : home_url();
    wp_safe_redirect( $base . '/home-preview' );
    exit;
} );

add_action( 'rest_api_init', static function () {
    register_rest_route( 'ministore/v1', '/home-preview', [
        'methods' => 'POST',
        'permission_callback' => static function ( $request ) {
            $token = $request->get_header( 'x-mini-preview' );
            if ( ! $token || ! home_id() ) {
                return false;
            }
            $ticket = get_transient( 'mini_preview_' . hash( 'sha256', $token ) );
            $user = wp_validate_auth_cookie( '', 'logged_in' );
            return $ticket && $user && $ticket['user'] === $user && user_can( $user, 'edit_post', home_id() )
                && hash_equals( $ticket['session'], hash( 'sha256', wp_get_session_token() ) );
        },
        'callback' => static function () {
            $user = wp_validate_auth_cookie( '', 'logged_in' );
            $page = get_post( home_id() );
            $draft = wp_get_post_autosave( home_id(), $user );
            if ( $draft && $draft->post_modified_gmt >= $page->post_modified_gmt ) {
                $page = $draft;
            }
            $data = parse_home( $page->post_content );
            if ( ! $data ) {
                return new \WP_Error( 'invalid_preview', 'Invalid Home layout.', [ 'status' => 400 ] );
            }
            return new \WP_REST_Response( [ 'home' => project_home( $data ), 'seo' => \MiniStoreSEO\project( \MiniStoreSEO\fields( $page->ID ) ) ], 200, [ 'Cache-Control' => 'private, no-store' ] );
        },
    ] );
} );
