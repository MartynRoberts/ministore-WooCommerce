<?php
/**
 * Shared controls for public business data.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const COUNTRIES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';

const PROFILE_DOMAINS = array(
	'profile'   => 'google.com google.co.uk maps.app.goo.gl g.page share.google goo.gl',
	'instagram' => 'instagram.com',
	'facebook'  => 'facebook.com fb.com',
	'linkedin'  => 'linkedin.com',
);

/**
 * Only accept profile hosts at a domain boundary.
 *
 * @param string $key Field key.
 * @param string $host Parsed host.
 */
function profile_domain( string $key, string $host ): bool {
	if ( ! isset( PROFILE_DOMAINS[ $key ] ) ) {
		return true;
	}
	foreach ( explode( ' ', PROFILE_DOMAINS[ $key ] ) as $domain ) {
		if ( str_ends_with( '.' . strtolower( $host ), '.' . $domain ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Validate known domestic formats without assuming all clients use UK identifiers.
 *
 * @param array $data Submitted business or branch.
 * @param array $prior Previously saved values.
 */
function address_error( array $data, array $prior ): ?\WP_Error {
	$patterns = array(
		'GB' => '/^(?:GIR ?0AA|[A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2})$/iD',
		'US' => '/^\d{5}(-\d{4})?$/D',
		'CA' => '/^[A-Z]\d[A-Z] ?\d[A-Z]\d$/iD',
		'AU' => '/^\d{4}$/D',
	);
	foreach ( array(
		''            => 'country',
		'registered_' => 'registered_country',
	) as $prefix => $key ) {
		$code = $data[ $key ] ?? '';
		$post = $data[ $prefix . 'postcode' ] ?? '';
		if ( '' !== $post && ( ( $prior[ $prefix . 'postcode' ] ?? '' ) !== $post || ( $prior[ $key ] ?? '' ) !== $code ) && isset( $patterns[ $code ] ) && ! preg_match( $patterns[ $code ], $post ) ) {
			return invalid_field( business_fields()[ $prefix . 'postcode' ][0] );
		}
	}
	if ( 'GB' === ( $data['registered_country'] ?? '' ) || in_array( strtolower( $data['jurisdiction'] ?? '' ), array( 'england and wales', 'scotland', 'northern ireland', 'united kingdom' ), true ) ) {
		$company = $data['company_no'] ?? '';
		$vat     = preg_replace( '/\s/', '', $data['vat'] ?? '' );
		if ( '' !== $company && ( $prior['company_no'] ?? '' ) !== $company && ! preg_match( '/^(?:[a-z]{2}\d{6}|\d{8})$/iD', $company ) && ! demo_value( 'company_no', $company ) ) {
			return invalid_field( business_fields()['company_no'][0] );
		}
		if ( '' !== $vat && ( $prior['vat'] ?? '' ) !== $data['vat'] && ! preg_match( '/^(?:GB|XI)?(?:\d{9}(?:\d{3})?|(?:GD|HA)\d{3})$/iD', $vat ) && ! demo_value( 'vat', $vat ) ) {
			return invalid_field( business_fields()['vat'][0] );
		}
	}
	return null;
}

/**
 * Allow exact synthetic values only via a local fixture filter.
 *
 * @param string $key Field name.
 * @param string $value Public value.
 */
function demo_value( string $key, string $value ): bool {
	return 'local' === wp_get_environment_type() && apply_filters( 'sme_core_fixture_field', false, $key, $value );
}
