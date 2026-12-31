<?php
/** Plugin Name: MiniStore public content v1 */
namespace MiniStoreContent;

defined( 'ABSPATH' ) || exit;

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
    $data = (array) get_option( OPTION, [] );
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
    return [
        'business' => array_filter( array_intersect_key( $business, array_flip( [ 'name', 'summary', 'email', 'phone' ] ) ), 'is_string' ),
        'faqs' => $faqs, 'home' => $home,
    ];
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

add_action( 'admin_menu', static function () {
    $hook = add_menu_page( 'Store homepage', 'Store homepage', 'publish_pages', 'mini-home', __NAMESPACE__ . '\screen', 'dashicons-admin-home' );
    add_action( "load-$hook", static function () {
        wp_enqueue_media();
        if ( ! isset( $_POST['home'] ) || ! current_user_can( 'publish_pages' ) ) {
            return;
        }
        check_admin_referer( 'mini-home' );
        $input = wp_unslash( $_POST['home'] );
        $clean = [];
        foreach ( COPY as $key => $label ) {
            $clean[$key] = sanitize_text_field( $input[$key] ?? '' );
        }
        foreach ( [ 'hero', 'destination', 'viewDestination' ] as $key ) {
            $clean[$key] = absint( $input[$key] ?? 0 );
        }
        foreach ( [ 'categories' => 8, 'products' => 10 ] as $key => $limit ) {
            $clean[$key] = array_map( 'absint', array_slice( (array) ( $input[$key] ?? [] ), 0, $limit ) );
        }
        for ( $i = 0; $i < 4; $i++ ) {
            $tile = $input['tiles'][$i] ?? [];
            $clean['tiles'][] = [
                'title' => sanitize_text_field( $tile['title'] ?? '' ),
                'image' => absint( $tile['image'] ?? 0 ),
                'category' => absint( $tile['category'] ?? 0 ),
            ];
        }
        update_option( OPTION, $clean );
        wp_safe_redirect( admin_url( 'admin.php?page=mini-home&saved=1' ) );
        exit;
    } );
} );

function selector( $name, $label, $value, $choices, $empty = 'Skip' ) {
    echo '<p><label>' . esc_html( $label ) . ' <select name="' . esc_attr( $name ) . '"><option value="0">' . esc_html( $empty ) . '</option>';
    foreach ( $choices as $id => $text ) {
        printf( '<option value="%d" %s>%s</option>', $id, selected( $value, $id, false ), esc_html( $text ) );
    }
    echo '</select></label></p>';
}

function picture( $name, $value ) {
    printf( '<p><img width="120" alt="" src="%s"> <input type="hidden" name="%s" value="%d"><button class="button mini-photo" type="button">Choose image</button></p>',
        esc_url( wp_get_attachment_image_url( $value, 'thumbnail' ) ?: '' ), esc_attr( $name ), $value );
}

function field( $name, $label, $value ) {
    printf( '<p><label>%s <input class="regular-text" maxlength="80" name="%s" value="%s"></label></p>', esc_html( $label ), esc_attr( $name ), esc_attr( $value ) );
}

function screen() {
    $home = get_option( OPTION, [] );
    $terms = get_terms( [ 'taxonomy' => 'product_cat', 'fields' => 'id=>name' ] );
    $products = [];
    foreach ( wc_get_products( [ 'status' => 'publish', 'limit' => -1, 'orderby' => 'title', 'order' => 'ASC' ] ) as $product ) {
        if ( 'visible' === $product->get_catalog_visibility() && $product->get_meta( '_mini_source_id' ) ) {
            $products[$product->get_id()] = $product->get_name();
        }
    }
    echo '<div class="wrap"><h1>Store homepage</h1><form method="post">';
    if ( isset( $_GET['saved'] ) ) {
        echo '<div class="notice notice-success"><p>Homepage published.</p></div>';
    }
    wp_nonce_field( 'mini-home' );
    echo '<p>Use JPEG, PNG or WebP. Blank text uses the original copy.</p><h2>Hero and section labels</h2>';
    picture( 'home[hero]', $home['hero'] ?? 0 );
    foreach ( COPY as $key => $label ) {
        field( "home[$key]", $label, $home[$key] ?? '' );
    }
    selector( 'home[destination]', 'Hero destination', $home['destination'] ?? 0, $terms, 'All products' );
    selector( 'home[viewDestination]', 'View all destination', $home['viewDestination'] ?? 0, $terms, 'All products' );
    echo '<h2>Popular categories</h2>';
    for ( $i = 0; $i < 8; $i++ ) {
        selector( "home[categories][$i]", 'Category ' . ( $i + 1 ), $home['categories'][$i] ?? 0, $terms );
    }
    for ( $i = 0; $i < 4; $i++ ) {
        $tile = $home['tiles'][$i] ?? [];
        echo '<h2>Promotion ' . ( $i + 1 ) . '</h2>';
        picture( "home[tiles][$i][image]", $tile['image'] ?? 0 );
        field( "home[tiles][$i][title]", 'Title', $tile['title'] ?? '' );
        selector( "home[tiles][$i][category]", 'Destination', $tile['category'] ?? 0, $terms, 'Original category' );
    }
    echo '<h2>Featured products</h2>';
    for ( $i = 0; $i < 10; $i++ ) {
        selector( "home[products][$i]", 'Product ' . ( $i + 1 ), $home['products'][$i] ?? 0, $products );
    }
    submit_button( 'Publish homepage' );
    ?>
    </form></div>
    <script>
    document.querySelectorAll('.mini-photo').forEach(button => button.onclick = () => {
        const picker = wp.media({library:{type:['image/jpeg','image/png','image/webp']},multiple:false});
        picker.on('select', () => {
            const image = picker.state().get('selection').first().toJSON();
            button.parentElement.querySelector('input').value = image.id;
            button.parentElement.querySelector('img').src = image.url;
        });
        picker.open();
    });
    </script>
    <?php
}
