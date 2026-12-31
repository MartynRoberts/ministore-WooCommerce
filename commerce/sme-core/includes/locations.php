<?php
/**
 * Optional public premises for the business block and SEO provider.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/schedule.php';

/**
 * Read the packaged vocabulary once, only on requests that need it.
 */
function business_catalogue(): array {
	static $types = null;
	if ( null === $types ) {
		$file  = dirname( __DIR__ ) . '/data/local-business-types.json';
		$data  = is_readable( $file ) ? wp_json_file_decode( $file, array( 'associative' => true ) ) : array();
		$types = $data['types'] ?? array();
	}
	return $types;
}

/**
 * Keep retired codes editable on existing sites without accepting new ones.
 *
 * @param mixed $code Submitted type.
 * @param array $prior Previously stored choices.
 */
function valid_business_type( mixed $code, array $prior ): bool {
	return is_string( $code ) && preg_match( '/^[A-Z][A-Za-z0-9]{0,49}$/D', $code )
		&& ( isset( business_catalogue()[ $code ] ) || in_array( $code, $prior, true ) );
}

/**
 * Build the same visiting address for visitors and structured data.
 *
 * @param array $data Public settings or branch.
 */
function visiting_address( array $data ): array {
	if ( empty( $data['address'] ) ) {
		return array();
	}
	return array_filter(
		array(
			'streetAddress'   => implode( ', ', array_filter( array( $data['address'], $data['address2'] ?? '' ) ) ),
			'addressRegion'   => $data['region'] ?? '',
			'addressLocality' => $data['town'] ?? '',
			'postalCode'      => $data['postcode'] ?? '',
			'addressCountry'  => $data['country'] ?? '',
		)
	);
}

/**
 * Branches use the same public field validators as the main location.
 */
function branch_keys(): array {
	return array( 'name', 'address', 'address2', 'region', 'town', 'postcode', 'country', 'phone', 'directions', 'calendar', 'hours', 'coordinates' );
}

/**
 * Validate submitted locations. Clearing a row removes that location.
 *
 * @param mixed $rows Submitted rows.
 * @param array $prior Stored branches.
 */
function sanitize_branches( mixed $rows, array $prior = array() ): array|\WP_Error {
	$error = invalid_field( __( 'Additional branches', 'sme-core' ) );
	if ( ! is_array( $rows ) || count( $rows ) > 50 ) {
		return $error;
	}
	$ids      = array();
	$branches = array();
	foreach ( array_values( $rows ) as $index => $row ) {
		if ( ! is_array( $row ) ) {
			return $error;
		}
		$branch = sanitize_business( array_intersect_key( $row, array_flip( branch_keys() ) ), $prior[ $index ] ?? array(), true );
		if ( is_wp_error( $branch ) ) {
			$branch->add_data(
				array(
					'key'   => $branch->get_error_data(),
					'index' => $index,
				)
			);
			return $branch;
		}
		if ( ! array_filter( $branch ) ) {
			continue;
		}
		if ( empty( $branch['name'] ) || ! complete_address( $branch ) || count( $branches ) >= 50 ) {
			return $error;
		}
		$key = strtolower( implode( '|', visiting_address( $branch ) ) );
		if ( isset( $branches[ $key ] ) ) {
			return new \WP_Error(
				'duplicate_branch',
				__( 'Another branch already uses this address.', 'sme-core' ),
				array(
					'key'   => 'address',
					'index' => $index,
				)
			);
		}
		if ( isset( $branch['calendar'] ) ) {
			$id = $branch['calendar']['id'];
			if ( isset( $ids[ $id ] ) ) {
				return $error;
			}
			$ids[ $id ] = true;
		}
		$branches[ $key ] = $branch;
	}
	return array_values( $branches );
}

/**
 * Check the four required components independently of optional lines.
 *
 * @param array $data Business or branch.
 */
function complete_address( array $data ): bool {
	return ! empty( $data['address'] ) && ! empty( $data['town'] ) && ! empty( $data['country'] ) && ! empty( $data['postcode'] );
}
