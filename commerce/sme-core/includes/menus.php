<?php
/**
 * Private reusable menu records.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const MENU_META = '_sme_menu';
const MENU_TYPE = 'sme_menu_item';

/** Site-wide currency. Never reinterpret saved minor units after a currency change. */
function menu_currency(): array {
	$codes = array(
		'GBP' => array( '£', 2 ),
		'EUR' => array( '€', 2 ),
		'USD' => array( 'US$', 2 ),
		'JPY' => array( '¥', 0 ),
		'KWD' => array( 'KWD ', 3 ),
	);
	$code  = apply_filters( 'sme_menu_currency', 'GBP' );
	$code  = isset( $codes[ $code ] ) ? $code : 'GBP';
	return array( $code, ...$codes[ $code ] );
}

/**
 * Format without floating point conversion.
 *
 * @param int  $minor Minor units.
 * @param bool $symbol Include currency.
 */
function menu_money( int $minor, bool $symbol = true ): string {
	list( , $prefix, $precision ) = menu_currency();
	$digits                       = str_pad( (string) $minor, $precision + 1, '0', STR_PAD_LEFT );
	return ( $symbol ? $prefix : '' ) . ( $precision ? substr( $digits, 0, -$precision ) . '.' . substr( $digits, -$precision ) : $digits );
}

/** Public states, with independently customisable labels. */
function menu_states(): array {
	return array(
		'available'   => __( 'Available', 'sme-core' ),
		'upcoming'    => __( 'Coming soon', 'sme-core' ),
		'unavailable' => __( 'Sold out', 'sme-core' ),
		'hidden'      => __( 'Hidden', 'sme-core' ),
	);
}

/** Fields shared by the editor and visitor view. */
function menu_fields(): array {
	$origin = array(
		'producer' => __( 'Producer', 'sme-core' ),
		'origin'   => __( 'Origin', 'sme-core' ),
		'variety'  => __( 'Variety', 'sme-core' ),
	);
	return array(
		'food'   => array(
			'diet'      => __( 'Dietary indicators', 'sme-core' ),
			'allergens' => __( 'Allergen guidance', 'sme-core' ),
		),
		'beer'   => array(
			'producer' => $origin['producer'],
			'style'    => __( 'Style', 'sme-core' ),
			'abv'      => __( 'ABV (%)', 'sme-core' ),
			'notes'    => __( 'Tasting notes', 'sme-core' ),
			'serve'    => __( 'Cask or keg', 'sme-core' ),
			'guest'    => __( 'Guest beer', 'sme-core' ),
		),
		'wine'   => $origin,
		'coffee' => $origin,
	);
}

/** Available service schedules. */
function menu_services(): array {
	$calendar = public_business()['calendar'] ?? array();
	return array(
		''        => __( 'No schedule', 'sme-core' ),
		'primary' => __( 'Opening hours', 'sme-core' ),
	) + array_column( $calendar['services'] ?? array(), 'label', 'id' );
}

/**
 * Validate the entire form before changing the record.
 *
 * @param array $input Unslashed fields.
 */
function menu_parse( array $input ): ?array {
	list( $code, , $precision ) = menu_currency();
	$type                       = $input['type'] ?? '';
	$state                      = $input['state'] ?? '';
	$service                    = $input['service'] ?? '';
	$featured                   = $input['featured'] ?? '0';
	if ( ! is_string( $type ) || ! isset( menu_fields()[ $type ] ) || ! is_string( $state ) || ! isset( menu_states()[ $state ] )
		|| ! is_string( $service ) || ! isset( menu_services()[ $service ] ) || ! in_array( $featured, array( '0', '1' ), true )
		|| ( $input['currency'] ?? '' ) !== $code || ! is_array( $input['prices'] ?? null ) || count( $input['prices'] ) > 8
		|| ! is_array( $input['placements'] ?? null ) || ! $input['placements'] ) {
		return null;
	}
	$data = array(
		'type'       => $type,
		'state'      => $state,
		'service'    => $service,
		'featured'   => '1' === $featured,
		'currency'   => $code,
		'prices'     => array(),
		'placements' => array(),
		'details'    => array(),
	);
	foreach ( array(
		'description' => '',
		'label'       => '',
	) + menu_fields()[ $type ] as $key => $unused ) {
		$value = $input[ $key ] ?? '';
		if ( ! is_string( $value ) || strlen( $value ) > ( 'label' === $key ? 60 : 500 ) || sanitize_text_field( $value ) !== trim( $value ) ) {
			return null;
		}
		$value = trim( $value );
		if ( '' === $value ) {
			continue;
		}
		if ( ( 'abv' === $key && ( ! preg_match( '/^\d{1,2}(\.\d{1,2})?$/D', $value ) ) )
			|| ( 'guest' === $key && '1' !== $value ) || ( 'serve' === $key && ! in_array( $value, array( 'Cask', 'Keg' ), true ) ) ) {
			return null;
		}
		$data['details'][ $key ] = $value;
	}
	$labels = array();
	foreach ( $input['prices'] as $price ) {
		$label  = $price['size'] ?? null;
		$amount = $price['amount'] ?? null;
		if ( '' === $label && '' === $amount ) {
			continue;
		}
		if ( ! is_string( $label ) || strlen( $label ) > 48 || sanitize_text_field( $label ) !== $label || in_array( strtolower( $label ), $labels, true )
			|| ! is_string( $amount ) || ! preg_match( '/^(\d{1,6})(?:\.(\d{1,3}))?$/D', $amount, $parts ) || strlen( $parts[2] ?? '' ) > $precision ) {
			return null;
		}
		$labels[]         = strtolower( $label );
		$data['prices'][] = array(
			'size'  => $label,
			'minor' => (int) ( $parts[1] . str_pad( $parts[2] ?? '', $precision, '0' ) ),
		);
	}
	if ( count( $labels ) > 1 && in_array( '', $labels, true ) ) {
		return null;
	}
	foreach ( $input['placements'] as $row ) {
		foreach ( array( 'menu', 'section', 'order' ) as $key ) {
			if ( ! is_string( $row[ $key ] ?? null ) || ! preg_match( '/^\d{1,9}$/D', $row[ $key ] ) ) {
				return null;
			}
		}
		$menu    = (int) $row['menu'];
		$section = (int) $row['section'];
		$order   = (int) $row['order'];
		if ( ! $section ) {
			continue;
		}
		if ( isset( $data['placements'][ $menu ] ) || $order > 9999 || ! term_exists( $menu, 'sme_menu' ) || ! term_exists( $section, 'sme_section' ) ) {
			return null;
		}
		$data['placements'][ $menu ] = compact( 'section', 'order' );
	}
	return $data['placements'] ? $data : null;
}

/**
 * Keep classification indexes consistent on revision restore as well as save.
 *
 * @param int $id Menu item.
 */
function menu_index( int $id ): void {
	$rows = get_post_meta( $id, MENU_META, true )['placements'] ?? array();
	wp_set_object_terms( $id, array_keys( $rows ), 'sme_menu' );
	wp_set_object_terms( $id, array_unique( array_column( $rows, 'section' ) ), 'sme_section' );
}

/**
 * Register only on opted-in sites.
 *
 * @param array $definition Registry entry.
 */
function register_menus( array $definition ): void {
	register_post_type(
		MENU_TYPE,
		array(
			'labels'          => $definition['labels'],
			'public'          => false,
			'show_ui'         => true,
			'rewrite'         => false,
			'query_var'       => false,
			'capability_type' => 'page',
			'map_meta_cap'    => true,
			'supports'        => array( 'title', 'thumbnail', 'revisions' ),
			'menu_icon'       => 'dashicons-food',
		)
	);
	foreach ( array(
		'sme_menu'    => __( 'Menus', 'sme-core' ),
		'sme_section' => __( 'Sections', 'sme-core' ),
	) as $taxonomy => $label ) {
		register_taxonomy(
			$taxonomy,
			MENU_TYPE,
			array(
				'label'              => $label,
				'public'             => false,
				'show_ui'            => true,
				'meta_box_cb'        => false,
				'show_in_quick_edit' => false,
				'query_var'          => false,
				'rewrite'            => false,
				'capabilities'       => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), 'edit_pages' ),
			)
		);
	}
	register_post_meta(
		MENU_TYPE,
		MENU_META,
		array(
			'type'              => 'array',
			'single'            => true,
			'revisions_enabled' => true,
			'show_in_rest'      => false,
		)
	);
	add_action(
		'wp_restore_post_revision',
		static function ( $id ) {
			if ( MENU_TYPE === get_post_type( $id ) ) {
				menu_index( $id );
			}
		},
		20
	);
	require_once __DIR__ . '/menu-block.php';
	if ( is_admin() ) {
		require_once __DIR__ . '/menu-admin.php';
	}
}
