<?php
namespace MiniStoreContent;

defined( 'ABSPATH' ) || exit;

const PAGE = 'ministore_home_page';
const SECTIONS = [ 'hero', 'categories', 'promotions', 'featured' ];

add_action( 'init', static function () {
    foreach ( SECTIONS as $name ) {
        register_block_type( __DIR__ . '/' . $name );
    }
} );

function home_id(): int {
    return (int) get_option( PAGE );
}

function fields( string $name ): array {
    $type = \WP_Block_Type_Registry::get_instance()->get_registered( 'ministore/' . $name );
    return array_filter( $type->attributes, static fn( $field ) => 'content' === ( $field['role'] ?? '' ) );
}

function clean_section( string $name, array $input ): array {
    $result = [];
    foreach ( fields( $name ) as $key => $schema ) {
        $value = $input[$key] ?? null;
        if ( 'tiles' === $key ) {
            for ( $i = 0; $i < 4; ++$i ) {
                $tile = $value[$i] ?? [];
                $result['tiles'][] = [
                    'title' => sanitize_text_field( $tile['title'] ?? '' ),
                    'image' => positive_id( $tile['image'] ?? 0 ),
                    'category' => positive_id( $tile['category'] ?? 0 ),
                ];
            }
        } elseif ( 'array' === $schema['type'] ) {
            $ids = array_map( __NAMESPACE__ . '\positive_id', is_array( $value ) ? $value : [] );
            $result[$key] = array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, 'products' === $key ? 10 : 8 );
        } elseif ( 'integer' === $schema['type'] ) {
            $result[$key] = positive_id( $value );
        } else {
            $result[$key] = sanitize_text_field( $value ?? '' );
        }
    }
    return $result;
}

function positive_id( $value ): int {
    return (int) filter_var( $value, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
}

function serialize_home( array $data ): string {
    $blocks = [];
    foreach ( SECTIONS as $name ) {
        $attrs = clean_section( $name, $data );
        $attrs['lock'] = [ 'remove' => true, 'move' => true ];
        $blocks[] = get_comment_delimited_block_content( 'ministore/' . $name, $attrs, '' );
    }
    return implode( "\n\n", $blocks );
}

function parse_home( string $content ): ?array {
    $data = [];
    $index = 0;
    foreach ( parse_blocks( $content ) as $block ) {
        if ( ! $block['blockName'] && '' === trim( $block['innerHTML'] ) ) {
            continue;
        }
        $name = SECTIONS[$index++] ?? '';
        if ( ! $name || 'ministore/' . $name !== $block['blockName'] || $block['innerBlocks'] || trim( $block['innerHTML'] ) ) {
            return null;
        }
        $data += clean_section( $name, $block['attrs'] );
    }
    return count( SECTIONS ) === $index ? $data : null;
}

function published_home(): array {
    $id = home_id();
    if ( ! $id ) {
        return (array) get_option( OPTION, [] ); // Only before the first migration.
    }
    $page = get_post( $id );
    if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status || $page->post_password ) {
        return [];
    }
    return parse_home( $page->post_content ) ?? [];
}

function provision_home() {
    $id = home_id();
    if ( ! $id ) {
        $data = get_option( OPTION );
        if ( ! is_array( $data ) ) {
            return new \WP_Error( 'missing_home', 'Initialise MiniStore content first.' );
        }
        add_option( 'ministore_previous_front', [
            'show_on_front' => get_option( 'show_on_front' ),
            'page_on_front' => get_option( 'page_on_front' ),
        ] );
        $id = wp_insert_post( wp_slash( [
            'post_type' => 'page', 'post_title' => 'Home', 'post_status' => 'publish',
            'post_content' => serialize_home( $data ),
        ] ), true );
        if ( is_wp_error( $id ) ) {
            return $id;
        }
        add_option( PAGE, $id );
        wp_save_post_revision( $id );
    }
    if ( 'page' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
        return new \WP_Error( 'missing_page', 'Restore the original Home page before running setup.' );
    }
    update_option( 'page_on_front', $id );
    update_option( 'show_on_front', 'page' );
    return $id;
}

add_filter( 'rest_pre_insert_page', static function ( $post, $request ) {
    if ( home_id() && (int) $request['id'] === home_id() && isset( $post->post_content ) ) {
        $data = parse_home( $post->post_content );
        if ( null === $data ) {
            return new \WP_Error( 'home_layout', 'Keep all four Home sections in their original order.', [ 'status' => 400 ] );
        }
        $post->post_content = serialize_home( $data );
    }
    return $post;
}, 10, 2 );
