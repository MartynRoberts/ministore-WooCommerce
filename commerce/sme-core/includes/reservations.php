<?php
/**
 * Shared reservation destinations and service policy.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const RESERVATIONS  = 'sme_core_reservations';
const WINDOW_LIMITS = array(
	'minimum'  => array( 1, 100, 1 ),
	'maximum'  => array( 1, 100, 8 ),
	'interval' => array( 5, 240, 30 ),
	'notice'   => array( 0, 10080, 30 ),
	'days'     => array( 0, 365, 90 ),
);

/** Administrator changes supersede provisioning. */
function reservation_settings(): array {
	$defaults = array(
		'mode'    => 'disabled',
		'url'     => '',
		'service' => 'primary',
	);
	foreach ( WINDOW_LIMITS as $key => $range ) {
		$defaults[ $key ] = $range[2];
	}
	return get_option( RESERVATIONS, get_option( 'sme_core_client_brief', array() )['reservations'] ?? array() ) + $defaults;
}

/**
 * Public DNS names only. Never resolve or fetch a submitted URL.
 *
 * @param mixed $url Candidate.
 */
function booking_url_valid( mixed $url ): bool {
	if ( ! valid_action_url( $url ) ) {
		return false;
	}
	$host = strtolower( wp_parse_url( $url, PHP_URL_HOST ) );
	return filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME )
		&& preg_match( '/\.[a-z]{2,63}$/D', $host )
		&& ! preg_match( '/\.(local|localhost|internal|lan|home|arpa|onion)$/D', $host );
}

/**
 * Validate a complete policy against its location.
 *
 * @param mixed $rules Submitted policy.
 * @param array $data Public fields.
 */
function valid_reservations( mixed $rules, array $data ): bool {
	if ( ! is_array( $rules ) || array_diff( array_keys( $rules ), array_merge( array_keys( WINDOW_LIMITS ), array( 'mode', 'url', 'service' ) ) )
		|| ! in_array( $rules['mode'] ?? '', array( 'disabled', 'phone', 'enquiry', 'external' ), true )
		|| ! in_array( $rules['service'] ?? '', array_merge( array( 'primary' ), array_column( $data['calendar']['services'] ?? array(), 'id' ) ), true )
		|| ( '' !== ( $rules['url'] ?? null ) && ! booking_url_valid( $rules['url'] ?? null ) )
		|| ( 'external' === $rules['mode'] && '' === $rules['url'] ) ) {
		return false;
	}
	foreach ( WINDOW_LIMITS as $key => [$low, $high] ) {
		if ( ! is_int( $rules[ $key ] ?? null ) || $rules[ $key ] < $low || $rules[ $key ] > $high ) {
			return false;
		}
	}
	return $rules['minimum'] <= $rules['maximum'];
}

/**
 * Find the actual form placement inside nested layout blocks.
 *
 * @param array $blocks Parsed page.
 */
function reservation_form_present( array $blocks ): bool {
	foreach ( $blocks as $block ) {
		if ( ( 'sme-core/business' === $block['blockName'] && 'form' === ( $block['attrs']['view'] ?? '' ) ) || reservation_form_present( $block['innerBlocks'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Resolve a destination without making a capacity claim.
 *
 * @param array $data Public fields.
 */
function reservation_link( array $data ): string {
	$rules = reservation_settings();
	if ( ! valid_reservations( $rules, $data ) ) {
		return '';
	}
	return match ( $rules['mode'] ) {
		'phone' => ! empty( $data['phone'] ) ? phone_url( $data['phone'] ) : '',
		'enquiry' => active_form() && contact_url( $data ) && reservation_form_present( parse_blocks( get_post_field( 'post_content', $data['contact_page'], 'raw' ) ) ) ? contact_url( $data ) : '',
		'external' => $rules['url'],
		default => '',
	};
}

/** Booking page or quick actions panel. */
function render_reservations(): void {
	$data   = public_business();
	$url    = reservation_link( $data );
	$labels = array(
		'phone'    => __( 'Call about a reservation', 'sme-core' ),
		'enquiry'  => __( 'Send a booking enquiry', 'sme-core' ),
		'external' => __( 'Visit booking page', 'sme-core' ),
	);
	echo '<div class="sme-reservations">';
	if ( $url ) {
		echo '<a data-wi-click="reserve" class="wp-element-button" href="' . esc_url( $url ) . '">' . esc_html( $labels[ reservation_settings()['mode'] ] ) . '</a> ';
		echo esc_html__( 'Service times do not guarantee availability. Please wait for confirmation.', 'sme-core' );
	} else {
		echo esc_html__( 'For availability, contact the team directly.', 'sme-core' );
	}
	if ( ! empty( $data['phone'] ) ) {
		echo ' <a href="' . esc_url( phone_url( $data['phone'] ) ) . '">' . esc_html( $data['phone'] ) . '</a>';
	} elseif ( is_email( $data['email'] ?? '' ) ) {
		echo ' <a href="mailto:' . esc_attr( $data['email'] ) . '">' . esc_html( $data['email'] ) . '</a>';
	} elseif ( contact_url( $data ) ) {
		echo ' <a href="' . esc_url( contact_url( $data ) ) . '">' . esc_html__( 'Contact us', 'sme-core' ) . '</a>';
	}
	echo '</div>';
}

/**
 * Project service intervals into permitted starts, independent of capacity.
 *
 * @param array              $data Public fields.
 * @param array              $rules Policy.
 * @param \DateTimeImmutable $now Absolute instant.
 */
function reservation_window( array $data, array $rules, \DateTimeImmutable $now ): array {
	if ( ! valid_reservations( $rules, $data ) ) {
		return array();
	}
	$zone    = wp_timezone();
	$today   = $now->setTimezone( $zone )->setTime( 0, 0 );
	$last    = $today->modify( '+' . $rules['days'] . ' days' )->format( 'Y-m-d' );
	$service = availability( $data, $rules['service'], $now, $rules['days'] + 1 );
	if ( ! $service ) {
		return array();
	}
	$slots = array();
	$first = $now->getTimestamp() + $rules['notice'] * MINUTE_IN_SECONDS;
	foreach ( $service['periods'] as [$start, $end] ) {
		for ( $time = $start; $time < $end; $time += $rules['interval'] * MINUTE_IN_SECONDS ) {
			if ( $time >= $first ) {
				$local = $today->setTimestamp( $time );
				if ( $local->format( 'Y-m-d' ) > $last ) {
					break;
				}
				$slots[ $local->format( 'Y-m-d' ) ][] = $local->format( 'H:i T' );
			}
		}
	}
	return array(
		'first'   => $today->format( 'Y-m-d' ),
		'last'    => $last,
		'minimum' => $rules['minimum'],
		'maximum' => $rules['maximum'],
		'slots'   => $slots,
	);
}
