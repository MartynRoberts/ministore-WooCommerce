<?php
/**
 * Apply provisioned defaults at the theme layer.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const BRIEF_OPTION = 'sme_core_client_brief';

add_filter(
	'wp_theme_json_data_theme',
	static function ( \WP_Theme_JSON_Data $theme ): \WP_Theme_JSON_Data {
		if ( 'client-starter' !== get_template() ) {
			return $theme;
		}
		$brief = get_option( BRIEF_OPTION, array() );
		$brand = $brief['brand'] ?? array();
		if ( ! $brand ) {
			return $theme;
		}
		$data      = $theme->get_data();
		$palette   = $data['settings']['color']['palette']['theme'] ?? array();
		$overrides = array(
			'accent'        => sanitize_hex_color( (string) ( $brand['accent'] ?? '' ) ),
			'accent-ink'    => sanitize_hex_color( (string) ( $brand['onAccent'] ?? '' ) ),
			'secondary'     => sanitize_hex_color( (string) ( $brand['secondary'] ?? '' ) ),
			'secondary-ink' => sanitize_hex_color( (string) ( $brand['onSecondary'] ?? '' ) ),
		);
		foreach ( array( 'base', 'surface', 'ink', 'muted', 'hover', 'highlight', 'positive', 'warning', 'error', 'divider', 'focus' ) as $role ) {
			$overrides[ $role ] = sanitize_hex_color( $brand[ $role ] ?? '' );
		}
		$overrides['line'] = $overrides['divider'];
		foreach ( $palette as &$entry ) {
			if ( ! empty( $overrides[ $entry['slug'] ] ) ) {
				$entry['color'] = $overrides[ $entry['slug'] ];
			}
		}
		unset( $entry );
		$changes = array( 'version' => 3 );
		if ( $palette && array_filter( $overrides ) ) {
			$changes['settings']['color']['palette'] = $palette;
		}
		$family = $brand['typography'] ?? 'system';
		if ( in_array( $family, array( 'serif', 'modern' ), true ) ) {
			$changes['styles']['typography']['fontFamily'] = 'var:preset|font-family|' . $family;
		}
		if ( in_array( $brand['heading'] ?? '', array( 'system', 'serif', 'modern' ), true ) ) {
			$changes['styles']['elements']['heading']['typography']['fontFamily'] = 'var:preset|font-family|' . $brand['heading'];
		}
		$widths = array(
			'wide'    => array( '74rem', '80rem', '82rem' ),
			'content' => array( '40rem', '46rem', '50rem' ),
		);
		foreach ( $widths as $key => $options ) {
			if ( in_array( $brand[ $key ] ?? '', $options, true ) ) {
				$changes['settings']['layout'][ $key . 'Size' ] = $brand[ $key ];
			}
		}
		$panels  = array(
			'square' => '0',
			'soft'   => '1rem',
			'round'  => '2rem',
		);
		$buttons = array(
			'square'   => '0',
			'standard' => '.45rem',
			'pill'     => '100rem',
		);
		$changes['settings']['custom']['radius']['panel']            = $panels[ $brand['radius'] ?? '' ] ?? '1rem';
		$changes['styles']['elements']['button']['border']['radius'] = $buttons[ $brand['button'] ?? '' ] ?? '.45rem';
		$changes['settings']['custom']['card']['background']         = 'outline' === ( $brand['card'] ?? '' ) ? 'transparent' : 'var(--wp--preset--color--surface)';
		$changes['settings']['custom']['card']['shadow']             = 'raised' === ( $brand['card'] ?? '' ) ? '0 .5rem 1.5rem #0002' : 'none';
		$scales  = array(
			'compact'  => array( '.5rem', 'clamp(.875rem, 2vw, 1.25rem)', 'clamp(1.25rem, 3vw, 2rem)', 'clamp(1.5rem, 4vw, 3rem)', 'clamp(2rem, 5vw, 4rem)' ),
			'spacious' => array( '1rem', 'clamp(1.125rem, 2.5vw, 1.75rem)', 'clamp(1.75rem, 5vw, 3.5rem)', 'clamp(2.5rem, 6vw, 5rem)', 'clamp(3.5rem, 8vw, 7rem)' ),
		);
		$spacing = $brand['spacing'] ?? '';
		$scale   = $scales[ $spacing ] ?? null;
		if ( 'standard' === $spacing ) {
			$changes['settings']['spacing']['defaultSpacingSizes'] = false;
		}
		$sizes = $data['settings']['spacing']['spacingSizes']['theme'] ?? array();
		if ( $scale && $sizes ) {
			$values = array_combine( array( 30, 40, 50, 60, 70 ), $scale );
			foreach ( $sizes as &$size ) {
				$size['size'] = $values[ $size['slug'] ] ?? $size['size'];
			}
			unset( $size );
			$changes['settings']['spacing']['defaultSpacingSizes'] = false;
			$changes['settings']['spacing']['spacingSizes']        = $sizes;
		}
		return $theme->update_with( $changes );
	}
);

add_action( 'add_option_' . BRIEF_OPTION, 'wp_clean_theme_json_cache', 10, 0 );
add_action( 'update_option_' . BRIEF_OPTION, 'wp_clean_theme_json_cache', 10, 0 );
add_action( 'delete_option_' . BRIEF_OPTION, 'wp_clean_theme_json_cache', 10, 0 );

add_filter(
	'body_class',
	static function ( array $classes ): array {
		if ( true === ( get_option( BRIEF_OPTION, array() )['brand']['sticky'] ?? false ) ) {
			$classes[] = 'starter-sticky';
		}
		return $classes;
	}
);
