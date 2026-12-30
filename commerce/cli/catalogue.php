<?php
if ( 'local' !== wp_get_environment_type() || 'http://localhost:8898' !== home_url()
    || ! get_option( 'ministore_fixture_v1' ) || 'GBP' !== get_woocommerce_currency() || 2 !== wc_get_price_decimals() ) {
    WP_CLI::error( 'Expected initialised local MiniStore GBP fixture.' );
}

$input = json_decode( stream_get_contents( STDIN ), true, 512, JSON_THROW_ON_ERROR );
$seed = $input['seed'];
require_once '/ministore-cli/photos.php';
$placeholder = (int) get_option( 'woocommerce_placeholder_image' );
if ( ! wp_attachment_is_image( $placeholder ) || ! is_file( get_attached_file( $placeholder ) ) ) {
    WP_CLI::error( 'Missing local WooCommerce placeholder attachment.' );
}

// Index by immutable source identity so changing a SKU in admin cannot create a duplicate.
$existing = array();
foreach ( get_posts( array(
    'post_type' => array( 'product', 'product_variation' ),
    'post_status' => array_keys( get_post_stati() ),
    'meta_key' => '_mini_source_id',
    'numberposts' => -1,
    'fields' => 'ids',
) ) as $post_id ) {
    $key = get_post_meta( $post_id, '_mini_source_id', true ) . ':' . get_post_meta( $post_id, '_mini_size', true );
    if ( isset( $existing[ $key ] ) ) {
        WP_CLI::error( "Duplicate MiniStore identity $key" );
    }
    $existing[ $key ] = $post_id;
}

function mini_category( $slug ) {
    $term = get_term_by( 'slug', $slug, 'product_cat' );
    if ( $term ) {
        return $term->term_id;
    }
    $result = wp_insert_term( ucwords( str_replace( '-', ' ', $slug ) ), 'product_cat', array( 'slug' => $slug ) );
    if ( is_wp_error( $result ) ) {
        WP_CLI::error( $result->get_error_message() );
    }
    return $result['term_id'];
}

function mini_create_product( $row, $size, $parent, $placeholder ) {
    $id = $row['id'];
    $sku = "MINI-$id" . ( $size ? "-$size" : '' );
    if ( wc_get_product_id_by_sku( $sku ) ) {
        WP_CLI::error( "SKU already taken: $sku" );
    }
    if ( $size ) {
        $product = new WC_Product_Variation();
        $product->set_parent_id( $parent );
        $product->set_attributes( array( 'size' => $size ) );
        $product->add_meta_data( '_mini_size', $size );
    } else {
        if ( $row['sizes'] ) {
            $product = new WC_Product_Variable();
            $attribute = new WC_Product_Attribute();
            $attribute->set_name( 'Size' );
            $attribute->set_options( $row['sizes'] );
            $attribute->set_visible( true );
            $attribute->set_variation( true );
            $product->set_attributes( array( $attribute ) );
        } else {
            $product = new WC_Product_Simple();
        }
        $product->set_name( $row['title'] );
        $product->set_description( $row['description'] );
        $product->set_category_ids( array( mini_category( $row['category'] ) ) );
        $product->set_image_id( $placeholder );
        $product->add_meta_data( '_mini_path', "/products/$id" );
    }
    if ( ! $product->is_type( 'variable' ) ) {
        $quantity = $row['stock'][ $size ?: 'Standard' ];
        $product->set_regular_price( $row['regular'] );
        $product->set_sale_price( $row['sale'] );
        $product->set_manage_stock( true );
        $product->set_stock_quantity( $quantity );
        $product->set_stock_status( $quantity ? 'instock' : 'outofstock' );
    }
    $product->set_status( 'publish' );
    $product->set_sku( $sku );
    $product->add_meta_data( '_mini_source_id', $id );
    $product->add_meta_data( '_mini_fixture', 'synthetic-stock-v1' );
    $product->save();
    return $product;
}

$report = array( 'created' => 0, 'placeholder' => $placeholder, 'products' => array() );
foreach ( $input['rows'] as $row ) {
    $parent = 0;
    $changed = false;
    $variations = array();
    foreach ( array_merge( array( '' ), $row['sizes'] ) as $size ) {
        $key = $row['id'] . ':' . $size;
        if ( isset( $existing[ $key ] ) ) {
            $product = wc_get_product( $existing[ $key ] );
            unset( $existing[ $key ] );
        } elseif ( $seed ) {
            $product = mini_create_product( $row, $size, $parent, $placeholder );
            ++$report['created'];
            $changed = true;
        } else {
            WP_CLI::error( "Missing MiniStore identity $key" );
        }
        $type = $size ? 'variation' : ( $row['sizes'] ? 'variable' : 'simple' );
        if ( ! $product || ! $product->is_type( $type ) || $product->get_parent_id() !== $parent ) {
            WP_CLI::error( "Unexpected product relationship for $key" );
        }
        if ( $size ) {
            $variations[ $size ] = $product->get_id();
        } else {
            $parent = $product->get_id();
            if ( ! empty( $input['photos'] ) ) {
                mini_import_photos( $product, $row, $placeholder );
            }
            $entry = array(
                'images' => array_merge( array( (int) $product->get_image_id() ), $product->get_gallery_image_ids() ),
                'source' => $row['id'], 'path' => $product->get_meta( '_mini_path' ),
                'id' => $parent, 'sku' => $product->get_sku(), 'url' => $product->get_permalink(),
            );
        }
    }
    if ( $changed && $variations ) {
        WC_Product_Variable::sync( $parent );
    }
    $entry['variations'] = $variations;
    $report['products'][] = $entry;
}
if ( $existing ) {
    WP_CLI::error( 'Unexpected MiniStore identities: ' . implode( ', ', array_keys( $existing ) ) );
}
WP_CLI::line( wp_json_encode( $report ) );
