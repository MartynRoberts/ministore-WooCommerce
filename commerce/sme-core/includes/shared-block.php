<?php
/**
 * Controlled public projections of small reusable collections.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/**
 * Load published, unprotected records in stable order.
 *
 * @param string $type Registered type.
 */
function shared_posts( string $type ): array {
	return get_posts(
		array(
			'post_type'    => $type,
			'post_status'  => 'publish',
			'has_password' => false,
			'numberposts'  => -1,
			'orderby'      => 'ID',
			'order'        => 'ASC',
		)
	);
}

/**
 * Return eligible records in display order.
 *
 * @param string $type Registered type.
 */
function shared_entries( string $type ): array {
	$entries = array();
	$today   = shared_today();
	foreach ( shared_posts( $type ) as $item ) {
		$data = shared_parse( $type, get_post_meta( $item->ID, SHARED_META, true ) );
		if ( ! $data || '' === trim( $item->post_title ) || '1' !== ( $data['approved'] ?? '1' )
			|| '' === ( $data['answer'] ?? $data['quote'] ?? null )
			|| ( ! empty( $data['expiry'] ) && $data['expiry'] < $today ) ) {
			continue;
		}
		unset( $data['notes'], $data['approved'] );
		$entries[ $item->ID ] = array( 'title' => $item->post_title ) + $data;
	}
	uasort( $entries, static fn( $a, $b ) => (int) $a['order'] <=> (int) $b['order'] );
	return $entries;
}

/**
 * Render a single eligible item.
 *
 * @param int    $id Post ID.
 * @param array  $data Public fields.
 * @param string $type Record type.
 */
function shared_card( int $id, array $data, string $type ): string {
	$title = esc_html( $data['title'] );
	if ( 'sme_faq' === $type ) {
		return '<details><summary>' . $title . '</summary><p>' . nl2br( esc_html( $data['answer'] ) ) . '</p></details>';
	}
	$image = get_the_post_thumbnail( $id, 'thumbnail' );
	if ( 'sme_accreditation' === $type ) {
		$link = $data['url'] ? '<a href="' . esc_url( $data['url'] ) . '">' . $title . '</a>' : $title;
		return '<div class="starter-card">' . $image . '<strong>' . $link . '</strong><p>' . nl2br( esc_html( $data['description'] ) ) . '</p></div>';
	}
	$caption = implode( ' · ', array_filter( array( $data['title'], $data['context'], $data['source'] ), 'strlen' ) );
	$target  = (int) $data['related'];
	$link    = shared_related( $target ) ? ' · <a href="' . esc_url( get_permalink( $target ) ) . '">' . esc_html( get_the_title( $target ) ) . '</a>' : '';
	return '<figure class="wp-block-group starter-card">' . $image . '<blockquote>' . nl2br( esc_html( $data['quote'] ) ) . '</blockquote><figcaption>' . esc_html( $caption ) . $link . '</figcaption></figure>';
}

/**
 * Apply placement filters after checking permissions and dates.
 *
 * @param string $type Record type.
 * @param array  $attrs Block attributes.
 */
function shared_render( string $type, array $attrs ): string {
	$entries   = shared_entries( $type );
	$layout    = $attrs['layout'] ?? 'grid';
	$selection = $attrs['selection'] ?? array();
	if ( $selection ) {
		$ordered = array();
		foreach ( $selection as $id ) {
			if ( is_int( $id ) && isset( $entries[ $id ] ) ) {
				$ordered[ $id ] = $entries[ $id ];
			}
		}
		$entries = $ordered;
	}
	$cards = array();
	foreach ( $entries as $id => $entry ) {
		if ( ! $entry || ( ! empty( $attrs['featured'] ) && ! $entry['featured'] )
			|| ( '' !== ( $attrs['category'] ?? '' ) && $attrs['category'] !== $entry['category'] ) ) {
			continue;
		}
		$cards[] = shared_card( $id, $entry, $type );
		if ( 'single' === $layout ) {
			break;
		}
	}
	if ( ! $cards ) {
		return '';
	}
	$html = implode( '', $cards );
	if ( 'carousel' === $layout && count( $cards ) > 1 ) {
		$html = '<div class="starter-testimonials"><div class="starter-slides">' . $html . '</div></div>';
	}
	return '<div ' . get_block_wrapper_attributes( array( 'class' => 'sme-shared sme-shared-' . $layout ) ) . '>' . $html . '</div>';
}

wp_register_script( 'sme-shared-editor', plugins_url( '../shared-editor.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ), '1', true );

/**
 * Register one independent dynamic block per enabled module.
 *
 * @param array $definition Registry entry.
 */
function register_shared_block( array $definition ): void {
	$type       = $definition['type'];
	$attributes = array(
		'selection' => array(
			'type'    => 'array',
			'items'   => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'default' => array(),
		),
	);
	if ( 'sme_testimonial' === $type ) {
		$attributes['layout']   = array(
			'type'    => 'string',
			'enum'    => array( 'grid', 'single', 'carousel' ),
			'default' => 'grid',
		);
		$attributes['featured'] = array(
			'type'    => 'boolean',
			'default' => false,
		);
	}
	if ( 'sme_faq' === $type ) {
		$attributes['category'] = array(
			'type'      => 'string',
			'default'   => '',
			'maxLength' => 80,
		);
	}
	register_block_type(
		$definition['block'],
		array(
			'api_version'           => 3,
			'title'                 => $definition['labels']['name'],
			'category'              => 'widgets',
			'editor_script_handles' => array( 'sme-shared-editor' ),
			'attributes'            => $attributes,
			'render_callback'       => static fn( $attrs ) => shared_render( $type, array_intersect_key( $attrs, $attributes ) ),
		)
	);
	add_action(
		'enqueue_block_editor_assets',
		static function () use ( $definition, $type ) {
			$options = array();
			if ( current_user_can( 'edit_pages' ) ) {
				foreach ( shared_entries( $type ) as $id => $entry ) {
					$options[] = array(
						'id'       => $id,
						'title'    => $entry['title'],
						'category' => $entry['category'] ?? '',
					);
				}
			}
			$config = array(
				'name'    => $definition['block'],
				'icon'    => $definition['icon'],
				'options' => $options,
			);
			wp_add_inline_script( 'sme-shared-editor', '(window.smeShared ||= []).push(' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ');', 'before' );
		}
	);
	add_action(
		'template_redirect',
		static function () use ( $definition ) {
			if ( is_singular() && has_block( $definition['block'] ) ) {
				nocache_headers();
			}
		}
	);
}
