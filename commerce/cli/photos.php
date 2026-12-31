<?php
require_once ABSPATH . 'wp-admin/includes/image.php';

function mini_photo( $product, $url, $position ) {
    $name = hash( 'sha256', $url ) . '.webp';
    $path = __DIR__ . '/media/' . $name;
    $ids = get_posts( array(
        'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids',
        'meta_key' => '_mini_photo_url', 'meta_value' => $url, 'numberposts' => 1,
    ) );
    if ( $ids ) {
        $id = $ids[0];
        $file = get_attached_file( $id );
        if ( ! is_file( $file ) ) {
            WP_CLI::error( "Missing attachment file $id" );
        }
    } else {
        if ( ! is_file( $path ) || 'image/webp' !== wp_get_image_mime( $path ) ) {
            WP_CLI::error( "Missing or invalid cached image for $url" );
        }
        $title = $product->get_name();
        $upload = wp_upload_bits( sanitize_title( $title ) . "-$position.webp", null, file_get_contents( $path ) );
        if ( $upload['error'] ) {
            WP_CLI::error( $upload['error'] );
        }
        $file = $upload['file'];
        $id = wp_insert_attachment( array(
            'post_mime_type' => 'image/webp', 'post_title' => "$title - $position",
            'meta_input' => array( '_mini_photo_url' => $url, '_wp_attachment_image_alt' => $title ),
        ), $file, $product->get_id(), true );
        if ( is_wp_error( $id ) ) {
            WP_CLI::error( $id->get_error_message() );
        }
    }
    if ( ! wp_get_attachment_metadata( $id ) ) {
        wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
    }
    return (int) $id;
}

function mini_import_photos( $product, $row, $placeholder ) {
    if ( (int) $product->get_image_id() !== $placeholder || $product->get_gallery_image_ids() ) {
        return;
    }
    $ids = array();
    foreach ( $row['images'] as $index => $url ) {
        $ids[] = mini_photo( $product, $url, $index + 1 );
    }
    $product->set_image_id( array_shift( $ids ) );
    $product->set_gallery_image_ids( $ids );
    $product->save();
    if ( 0 === $row['id'] % 10 ) {
        fwrite( STDERR, "Imported through MINI-" . $row['id'] . PHP_EOL );
    }
}
