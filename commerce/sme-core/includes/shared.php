<?php
/**
 * Private reusable records. Only the display blocks project public fields.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const SHARED_META = '_sme_shared';

/**
 * Field labels, controls and maximum lengths.
 *
 * @param string $type Post type.
 */
function shared_fields( string $type ): array {
	$fields = match ( $type ) {
		'sme_testimonial' => array(
			'quote'    => array( __( 'Quote', 'sme-core' ), 'textarea', 2000 ),
			'context'  => array( __( 'Context', 'sme-core' ), 'text', 160 ),
			'source'   => array( __( 'Public source', 'sme-core' ), 'text', 160 ),
			'approved' => array( __( 'Verified with permission to publish', 'sme-core' ), 'checkbox', 1 ),
			'notes'    => array( __( 'Private verification notes', 'sme-core' ), 'textarea', 1000 ),
			'featured' => array( __( 'Featured', 'sme-core' ), 'checkbox', 1 ),
			'related'  => array( __( 'Related service or project', 'sme-core' ), 'select', 10 ),
		),
		'sme_accreditation' => array(
			'description' => array( __( 'Description', 'sme-core' ), 'textarea', 1000 ),
			'url'         => array( __( 'Verification link (HTTPS)', 'sme-core' ), 'url', 500 ),
			'expiry'      => array( __( 'Valid through (leave blank for no expiry)', 'sme-core' ), 'date', 10 ),
			'approved'    => array( __( 'Show this accreditation and approved badge', 'sme-core' ), 'checkbox', 1 ),
		),
		'sme_faq' => array(
			'answer'   => array( __( 'Answer', 'sme-core' ), 'textarea', 3000 ),
			'category' => array( __( 'FAQ category', 'sme-core' ), 'text', 80 ),
		),
	};
	$fields['order'] = array( __( 'Display order (lowest first)', 'sme-core' ), 'number', 4 );
	return $fields;
}

/**
 * Only link to available, public entries.
 *
 * @param int $id Target.
 */
function shared_related( int $id ): bool {
	$item = $id ? get_post( $id ) : null;
	return $item && in_array( $item->post_type, array( 'sme_service', 'sme_project' ), true )
		&& post_type_exists( $item->post_type ) && ! $item->post_password && is_post_publicly_viewable( $item );
}

/**
 * Validate complete values, including imported records.
 *
 * @param string $type Post type.
 * @param mixed  $input Untrusted fields.
 */
function shared_parse( string $type, mixed $input ): ?array {
	$fields = shared_fields( $type );
	if ( ! calendar_fields( $input, array_map( static fn( $field ) => $field[2], $fields ) ) ) {
		return null;
	}
	foreach ( $fields as $key => $field ) {
		$value = $input[ $key ];
		$valid = match ( $field[1] ) {
			'checkbox' => in_array( $value, array( '0', '1' ), true ),
			'number', 'select' => preg_match( '/^(0|[1-9][0-9]*)$/D', $value ),
			'date' => '' === $value || calendar_date( $value ),
			'url' => '' === $value || ( str_starts_with( $value, 'https://' ) && filter_var( $value, FILTER_VALIDATE_URL ) && null === wp_parse_url( $value, PHP_URL_USER ) && esc_url_raw( $value ) === $value ),
			default => true,
		};
		if ( ! $valid ) {
			return null;
		}
		$input[ $key ] = match ( $field[1] ) {
			'url' => esc_url_raw( $value ),
			'textarea' => sanitize_textarea_field( $value ),
			default => sanitize_text_field( $value ),
		};
	}
	return $input;
}

/** Site-local date with the shared clock seam. */
function shared_today(): string {
	return apply_filters( 'sme_availability_now', current_datetime() )->format( 'Y-m-d' );
}

/**
 * Register only the selected type and its corresponding block.
 *
 * @param array $definition Module definition.
 */
function register_shared_record( array $definition ): void {
	$type     = $definition['type'];
	$supports = array( 'title', 'revisions' );
	if ( 'sme_faq' !== $type ) {
		$supports[] = 'thumbnail';
	}
	register_post_type(
		$type,
		array(
			'labels'          => $definition['labels'],
			'public'          => false,
			'show_ui'         => true,
			'rewrite'         => false,
			'query_var'       => false,
			'capability_type' => 'page',
			'map_meta_cap'    => true,
			'supports'        => $supports,
			'menu_icon'       => 'dashicons-' . $definition['icon'],
		)
	);
	register_post_meta(
		$type,
		SHARED_META,
		array(
			'type'              => 'array',
			'single'            => true,
			'revisions_enabled' => true,
			'show_in_rest'      => false,
		)
	);
	require_once __DIR__ . '/shared-block.php';
	register_shared_block( $definition );
	if ( is_admin() ) {
		require_once __DIR__ . '/shared-admin.php';
		add_action( 'add_meta_boxes_' . $type, __NAMESPACE__ . '\shared_box' );
	}
}
