<?php
/**
 * Public business data and validation.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/reservations.php';
require_once __DIR__ . '/locations.php';
require_once __DIR__ . '/availability.php';

/** Keep reads and authenticated writes on the same settings store. */
function business_option(): string {
	return apply_filters( 'sme_business_option', BUSINESS_OPTION );
}

const BUSINESS_OPTION = 'sme_core_business';
const BUSINESS_CAP    = 'sme_edit_business';
const FORM_OPTION     = 'sme_core_form_id';

/**
 * Check permission to maintain the site's public details.
 */
function may_edit_business(): bool {
	return current_user_can( 'manage_options' ) || current_user_can( BUSINESS_CAP );
}

/**
 * Return the schema and editor labels for public options.
 */
function business_fields(): array {
	return array(
		'name'                => array( __( 'Public business name', 'sme-core' ), 'text', 120 ),
		'summary'             => array( __( 'Business summary', 'sme-core' ), 'textarea', 350, __( 'Describe what you do, who you help and where you work. Used in contact details and organisation data.', 'sme-core' ) ),
		'legal_name'          => array( __( 'Legal business name', 'sme-core' ), 'text', 150 ),
		'phone'               => array( __( 'Public telephone', 'sme-core' ), 'phone', 45, __( 'Use an international number where possible, such as +44 followed by the national number.', 'sme-core' ) ),
		'email'               => array( __( 'Public email', 'sme-core' ), 'email', 254, __( 'Displayed on the website. The private enquiry recipient is set in Contact Forms.', 'sme-core' ) ),
		'local_type'          => array( __( 'Local business type', 'sme-core' ), 'select', 50, __( 'Choose a type only for verified public premises. Enter the street in Public visiting address and complete the town, postcode and country below.', 'sme-core' ) ),
		'additional_types'    => array( __( 'Additional business types', 'sme-core' ), 'types', 128 ),
		'specialism'          => array( __( 'Business specialism', 'sme-core' ), 'text', 150, __( 'Optional public description of your specialist work. This does not create a new schema type.', 'sme-core' ) ),
		'town'                => array( __( 'Town or city', 'sme-core' ), 'text', 100 ),
		'postcode'            => array( __( 'Postal code', 'sme-core' ), 'text', 20 ),
		'country'             => array( __( 'Country code', 'sme-core' ), 'text', 2, __( 'Two letters, for example GB.', 'sme-core' ) ),
		'coordinates'         => array( __( 'Public coordinates', 'sme-core' ), 'text', 50, __( 'Optional latitude, longitude in decimal degrees, for example 53.48, -2.24.', 'sme-core' ) ),
		'address'             => array( __( 'Public visiting address', 'sme-core' ), 'text', 200, __( 'Leave blank if customers do not visit your premises.', 'sme-core' ) ),
		'calendar'            => array( __( 'Service schedules', 'sme-core' ), 'calendar', 1 ),
		'hours'               => array( __( 'Opening hours', 'sme-core' ), 'textarea', 600, __( 'Choose a schedule or hide opening hours.', 'sme-core' ) ),
		'areas'               => array( __( 'Service areas', 'sme-core' ), 'textarea', 450, __( 'Use one line per place or area served.', 'sme-core' ) ),
		'directions'          => array( __( 'Directions link', 'sme-core' ), 'url', 600 ),
		'profile'             => array( __( 'Google Business Profile link', 'sme-core' ), 'url', 600 ),
		'instagram'           => array( __( 'Instagram link', 'sme-core' ), 'url', 600 ),
		'facebook'            => array( __( 'Facebook link', 'sme-core' ), 'url', 600 ),
		'linkedin'            => array( __( 'LinkedIn link', 'sme-core' ), 'url', 600 ),
		'actions'             => array( __( 'Customer actions', 'sme-core' ), 'actions', 8, '' ),
		'travel'              => array( __( 'Directions text', 'sme-core' ), 'textarea', 1200, __( 'A Directions action expands this text instead of opening the directions link.', 'sme-core' ) ),
		'disclaimer'          => array( __( 'Footer disclaimer', 'sme-core' ), 'textarea', 400, '' ),
		'accessibility_page'  => array( __( 'Accessibility page', 'sme-core' ), 'page', 10, '' ),
		'contact_page'        => array( __( 'Contact page', 'sme-core' ), 'page', 10, __( 'Choose a published page for the header and service calls to action.', 'sme-core' ) ),
		'company_no'          => array( __( 'Company number', 'sme-core' ), 'text', 80 ),
		'registered'          => array( __( 'Registered office', 'sme-core' ), 'textarea', 500 ),
		'jurisdiction'        => array( __( 'Registration jurisdiction', 'sme-core' ), 'text', 120 ),
		'vat'                 => array( __( 'VAT number', 'sme-core' ), 'text', 80 ),
		'disclosure'          => array( __( 'Regulatory disclosures', 'sme-core' ), 'textarea', 1000 ),
		'address2'            => array( __( 'Address line 2', 'sme-core' ), 'text', 200 ),
		'region'              => array( __( 'County or region', 'sme-core' ), 'text', 100 ),
		'registered_town'     => array( __( 'Registered town or city', 'sme-core' ), 'text', 100 ),
		'registered_region'   => array( __( 'Registered county or region', 'sme-core' ), 'text', 100 ),
		'registered_postcode' => array( __( 'Registered postcode', 'sme-core' ), 'text', 20 ),
		'registered_country'  => array( __( 'Registered country', 'sme-core' ), 'text', 2 ),
		'branches'            => array( __( 'Additional branches', 'sme-core' ), 'branches', 50, __( 'Choose Add branch to enter another public location.', 'sme-core' ) ),
	);
}

/**
 * Return the explicit public-key allowlist from the site's settings.
 */
function public_business(): array {
	$data = stored_business();
	foreach ( $data['branches'] ?? array() as $i => $branch ) {
		if ( 'inherit' === ( $branch['hours'] ?? '' ) ) {
			$data['branches'][ $i ]['hours'] = $data['hours'] ?? '';
		}
	}
	return $data;
}

/**
 * Return the unexpanded fields for editing.
 */
function stored_business(): array {
	$data = get_option( business_option(), array() );
	return is_array( $data ) ? array_intersect_key( $data, business_fields() ) : array();
}

/**
 * Validate a complete or partial update to public details.
 *
 * @param array      $input Fields supplied by the settings form or local provisioner.
 * @param array      $prior Previous public fields, for legacy values.
 * @param bool       $branch Whether this is an additional location.
 * @param array|null $approved Exact external action URLs during setup.
 * @return array|\WP_Error Sanitised fields or the first field error.
 */
function sanitize_business( array $input, array $prior = array(), bool $branch = false, ?array $approved = null ): array|\WP_Error {
	$clean = array();
	foreach ( business_fields() as $key => $field ) {
		if ( ! array_key_exists( $key, $input ) ) {
			continue;
		}
		[$label, $type, $length] = $field;
		$raw                     = $input[ $key ];
		if ( 'actions' === $type ) {
			if ( $branch || ! is_array( $raw ) || ! array_is_list( $raw ) || count( $raw ) > $length ) {
				return invalid_field( $label );
			}
			$seen     = array();
			$approved = $approved ?? approved_action_urls();
			foreach ( $raw as $action ) {
				if ( ! valid_action( $action, $approved ) || isset( $seen[ $action['id'] ] ) ) {
					return new \WP_Error( 'invalid_action', __( 'Give each action a unique ID, a plain label and a valid destination. External links require approval.', 'sme-core' ), 'actions' );
				}
				$seen[ $action['id'] ] = true;
			}
			$clean[ $key ] = $raw;
			continue;
		}
		if ( 'calendar' === $type ) {
			$calendar = clean_calendar( $raw, $branch );
			if ( is_wp_error( $calendar ) ) {
				return $calendar;
			}
			$clean[ $key ] = $calendar;
			continue;
		}
		if ( 'types' === $type ) {
			if ( ! is_array( $raw ) || ! array_is_list( $raw ) || count( $raw ) > $length ) {
				return invalid_field( $label );
			}
			$primary = $clean['local_type'] ?? '';
			$choices = array();
			foreach ( $raw as $code ) {
				if ( ! $primary || 'LocalBusiness' === $primary || 'LocalBusiness' === $code || $primary === $code || isset( $choices[ $code ] ) || ! valid_business_type( $code, $prior[ $key ] ?? array() ) ) {
					return invalid_field( $label );
				}
				$choices[ $code ] = $code;
			}
			$clean[ $key ] = array_values( $choices );
			continue;
		}
		if ( 'branches' === $type ) {
			$branches = sanitize_branches( $raw, $prior['branches'] ?? array() );
			if ( is_wp_error( $branches ) ) {
				return $branches;
			}
			$clean[ $key ] = $branches;
			continue;
		}
		if ( 'page' === $type && is_int( $raw ) ) {
			$raw = (string) $raw;
		}
		// Retain unedited multiline addresses saved before the street fields were split.
		if ( 'address' === $key && is_string( $raw ) && ( $prior[ $key ] ?? null ) === $raw ) {
			$clean[ $key ] = sanitize_textarea_field( $raw );
			continue;
		}
		if ( ! is_string( $raw ) || mb_strlen( $raw ) > $length ) {
			return invalid_field( $label );
		}
		$value = trim( $raw );
		if ( '' === $value ) {
			$clean[ $key ] = '';
			continue;
		}
		if ( 'hours' === $key && ! weekly_hours( $value ) && ! ( $branch && 'inherit' === $value ) && ( $prior['hours'] ?? '' ) !== $value ) {
			return invalid_field( $label );
		}
		if ( 'areas' === $key ) {
			$areas = array_map( 'trim', preg_split( '/\R/', $value, -1, PREG_SPLIT_NO_EMPTY ) );
			foreach ( $areas as $area ) {
				if ( mb_strlen( $area ) > 100 || '' === $area ) {
					return invalid_field( $label );
				}
			}
			$value = implode( "\n", array_unique( $areas ) );
		}
		if ( in_array( $key, array( 'country', 'registered_country' ), true ) ) {
			$value = strtoupper( $value );
			if ( ! in_array( $value, explode( ' ', COUNTRIES ), true ) && ( $prior[ $key ] ?? '' ) !== $value ) {
				return invalid_field( $label );
			}
		}
		if ( 'coordinates' === $key && ( ! preg_match( '/^(-?[0-9]+(?:[.][0-9]+)?), *(-?[0-9]+(?:[.][0-9]+)?)$/D', $value, $parts ) || abs( (float) $parts[1] ) > 90 || abs( (float) $parts[2] ) > 180 ) ) {
			return invalid_field( $label );
		}
		switch ( $type ) {
			case 'select':
				if ( ! valid_business_type( $value, array( $prior['local_type'] ?? '' ) ) ) {
					return invalid_field( $label );
				}
				break;
			case 'phone':
				$digits = preg_replace( '/\D/', '', $value );
				if ( ! preg_match( '/^\+?[0-9][0-9 .()\-]*$/D', $value ) || strlen( $digits ) < 5 || strlen( $digits ) > 15 ) {
					return invalid_field( $label );
				}
				break;
			case 'email':
				if ( ! is_email( $value ) || sanitize_email( $value ) !== $value ) {
					return invalid_field( $label );
				}
				break;
			case 'url':
				$url = wp_parse_url( $value );
				if ( ! filter_var( $value, FILTER_VALIDATE_URL ) || ! is_array( $url ) || 'https' !== ( $url['scheme'] ?? '' ) || empty( $url['host'] ) || ( ! profile_domain( $key, $url['host'] ) && ! demo_value( $key, $value ) && ( $prior[ $key ] ?? '' ) !== $value ) || isset( $url['user'] ) || isset( $url['pass'] ) || esc_url_raw( $value, array( 'https' ) ) !== $value ) {
					return invalid_field( $label );
				}
				break;
			case 'page':
				$page = ctype_digit( $value ) && (int) $value > 0 ? get_post( (int) $value ) : null;
				if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== $page->post_password ) {
					return invalid_field( $label );
				}
				$value = $page->ID;
				break;
			case 'textarea':
				$value = sanitize_textarea_field( $value );
				break;
			default:
				$value = sanitize_text_field( $value );
		}
		$clean[ $key ] = $value;
	}
	$error = address_error( $clean, $prior );
	if ( $error ) {
		return $error;
	}
	if ( ! empty( $clean['local_type'] ) && ( empty( $clean['name'] ) || ! complete_address( $clean ) ) ) {
		return invalid_field( __( 'public name, street, town, postal code and country for local schema', 'sme-core' ) );
	}
	foreach ( $clean['branches'] ?? array() as $index => $branch ) {
		if ( array_map( 'strtolower', visiting_address( $branch ) ) === array_map( 'strtolower', visiting_address( $clean ) ) ) {
			return new \WP_Error(
				'duplicate_branch',
				__( 'The main location already uses this address.', 'sme-core' ),
				array(
					'key'   => 'address',
					'index' => $index,
				)
			);
		}
	}
	return $clean;
}

/**
 * Create an accessible field validation message.
 *
 * @param string $label Localised field name.
 */
function invalid_field( string $label ): \WP_Error {
	$key = array_search( $label, array_map( static fn( $field ) => $field[0], business_fields() ), true );
	/* translators: %s: settings field label. */
	return new \WP_Error( 'invalid_business_field', sprintf( __( 'Check the format or length of %s.', 'sme-core' ), $label ), $key ? $key : 'branches' );
}

/**
 * Resolve the selected published, unrestricted contact page.
 *
 * @param array $data Public business settings.
 */
function contact_url( array $data ): string {
	$id   = (int) ( $data['contact_page'] ?? 0 );
	$page = $id ? get_post( $id ) : null;
	return $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password ? (string) get_permalink( $page ) : '';
}

/**
 * Format a validated public number for a telephone link.
 *
 * @param string $phone Display-format telephone number.
 */
function phone_url( string $phone ): string {
	return 'tel:' . preg_replace( '/[^0-9+]/', '', $phone );
}
