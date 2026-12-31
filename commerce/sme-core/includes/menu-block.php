<?php
/**
 * Accessible shared menu listings.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/**
 * Classification choices.
 *
 * @param string $taxonomy Menu or section.
 * @param string $key Index field.
 */
function menu_terms( string $taxonomy, string $key = 'term_id' ): array {
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		)
	);
	return is_wp_error( $terms ) ? array() : array_column( $terms, 'name', $key );
}

/**
 * Render a single item.
 *
 * @param \WP_Post $post Published record.
 * @param array    $data Record fields.
 * @param string   $state Effective state.
 * @param array    $args Block settings.
 */
function menu_row( \WP_Post $post, array $data, string $state, array $args ): string {
	$fields = $data['details'];
	$label  = 'available' === $state ? ( $fields['label'] ?? menu_states()[ $state ] ) : menu_states()[ $state ];
	$html   = '<li>' . ( $args['pictures'] ? get_the_post_thumbnail( $post, 'medium' ) : '' );
	$html  .= '<div><strong>' . esc_html( $post->post_title ) . '</strong> <span class="menu-stock">' . esc_html( $label ) . '</span>';
	if ( $args['details'] ) {
		if ( isset( $fields['description'] ) ) {
			$html .= '<p>' . esc_html( $fields['description'] ) . '</p>';
		}
		$lines = array();
		foreach ( menu_fields()[ $data['type'] ] as $key => $name ) {
			if ( isset( $fields[ $key ] ) ) {
				$lines[] = 'guest' === $key ? $name : $name . ': ' . $fields[ $key ];
			}
		}
		if ( $lines ) {
			$html .= '<p>' . esc_html( implode( ' · ', $lines ) ) . '</p>';
		}
	}
	$html .= '</div>';
	if ( menu_currency()[0] === $data['currency'] && $data['prices'] ) {
		$html .= '<div class="menu-price">';
		foreach ( $data['prices'] as $price ) {
			$html .= '<span>' . esc_html( trim( $price['size'] . ' ' . menu_money( $price['minor'] ) ) ) . '</span>';
		}
		$html .= '</div>';
	}
	return $html . '</li>';
}

/**
 * Select once per placement, filter before limiting, then group.
 *
 * @param array $args Block attributes.
 */
function render_menu( array $args ): string {
	$menu     = get_term_by( 'slug', $args['menu'], 'sme_menu' );
	$sections = menu_terms( 'sme_section' );
	$filter   = get_term_by( 'slug', $args['section'], 'sme_section' );
	$rows     = array();
	$open     = array();
	if ( $menu && ( ! $args['section'] || $filter ) ) {
		$items = get_posts(
			array(
				'post_type'    => MENU_TYPE,
				'post_status'  => 'publish',
				'has_password' => false,
				'numberposts'  => -1,
				'tax_query'    => array(
					array(
						'taxonomy' => 'sme_menu',
						'terms'    => $menu->term_id,
					),
				),
			)
		);
		foreach ( $items as $post ) {
			$data = get_post_meta( $post->ID, MENU_META, true );
			$row  = $data['placements'][ $menu->term_id ] ?? null;
			if ( ! $row || ! isset( $sections[ $row['section'] ] ) || ( $filter && $filter->term_id !== $row['section'] )
				|| 'hidden' === $data['state'] || ( $args['featured'] && ! $data['featured'] ) ) {
				continue;
			}
			$state   = $data['state'];
			$service = $data['service'];
			if ( 'available' === $state && $service ) {
				$open[ $service ] ??= availability( public_business(), $service )['open'] ?? false;
				if ( ! $open[ $service ] ) {
					$state = 'upcoming';
				}
			}
			if ( ! $args['stock'] || $args['stock'] === $state ) {
				$rows[] = array( $row['order'], $post->ID, $row['section'], $post, $data, $state );
			}
		}
	}
	sort( $rows );
	$groups = array();
	foreach ( array_slice( $rows, 0, $args['limit'] > 0 ? $args['limit'] : null ) as list( , , $section, $post, $data, $state ) ) {
		$key              = 'grouped' === $args['layout'] ? $section : 0;
		$groups[ $key ][] = menu_row( $post, $data, $state, $args );
	}
	$html = '<div ' . ( $groups ? 'data-wi-view="menu" ' : '' ) . get_block_wrapper_attributes( array( 'class' => 'menu-' . sanitize_html_class( $args['layout'] ) ) ) . '>';
	foreach ( $groups as $key => $items ) {
		if ( $key ) {
			$html .= '<h3>' . esc_html( $sections[ $key ] ) . '</h3>';
		}
		$html .= '<ul>' . implode( '', $items ) . '</ul>';
	}
	if ( ! $groups ) {
		$html .= '<p>' . esc_html__( 'No menu items to show right now.', 'sme-core' ) . '</p>';
	}
	$page = $args['page'] > 0 ? get_post( $args['page'] ) : null;
	if ( $page && 'page' === $page->post_type && 'publish' === $page->post_status && ! $page->post_password ) {
		$html .= '<a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'View full menu', 'sme-core' ) . '</a>';
	}
	return $html . '</div>';
}

wp_register_script( 'sme-menu-editor', plugins_url( '../menu-editor.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render', 'wp-core-data' ), '1', true );
add_action(
	'enqueue_block_editor_assets',
	static function () {
		wp_localize_script(
			'sme-menu-editor',
			'smeMenuChoices',
			array(
				'menus'    => menu_terms( 'sme_menu', 'slug' ),
				'sections' => menu_terms( 'sme_section', 'slug' ),
				'stock'    => array_diff_key( menu_states(), array( 'hidden' => true ) ),
			)
		);
	}
);
register_block_type(
	'sme-core/menu',
	array(
		'api_version'           => 3,
		'title'                 => __( 'Menu', 'sme-core' ),
		'category'              => 'widgets',
		'editor_script_handles' => array( 'sme-menu-editor' ),
		'render_callback'       => __NAMESPACE__ . '\render_menu',
		'attributes'            => array(
			'menu'     => array(
				'type'    => 'string',
				'default' => '',
			),
			'section'  => array(
				'type'    => 'string',
				'default' => '',
			),
			'stock'    => array(
				'type'    => 'string',
				'default' => '',
			),
			'layout'   => array(
				'type'    => 'string',
				'default' => 'traditional',
				'enum'    => array( 'traditional', 'compact', 'cards', 'board', 'grouped' ),
			),
			'featured' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'pictures' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'details'  => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'limit'    => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'page'     => array(
				'type'    => 'integer',
				'default' => 0,
			),
		),
	)
);
