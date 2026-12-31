<?php
/**
 * Public hours use compact weekly ranges. The editor expands them into time controls.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const WEEK        = array( 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su' );
const ALWAYS_OPEN = 'Mo-Su 00:00-23:59';

/**
 * Reject malformed, overlapping and zero-length shifts, including Sunday spillover.
 *
 * @param string $hours Submitted weekly ranges.
 */
function weekly_hours( string $hours ): array {
	$lines = preg_split( '/\R/', trim( $hours ), -1, PREG_SPLIT_NO_EMPTY );
	$day   = '(Mo|Tu|We|Th|Fr|Sa|Su)';
	$time  = '([01]\d|2[0-3]):([0-5]\d)';
	$slots = array();
	$count = array_fill( 0, 7, 0 );
	foreach ( $lines as $line ) {
		if ( ! preg_match( "/^$day(?:-$day)? $time-$time$/D", $line, $parts ) ) {
			return array();
		}
		$first = array_search( $parts[1], WEEK, true );
		$last  = $parts[2] ? array_search( $parts[2], WEEK, true ) : $first;
		$opens = 60 * $parts[3] + $parts[4];
		$ends  = 60 * $parts[5] + $parts[6];
		if ( $first > $last || $opens === $ends ) {
			return array();
		}
		for ( $i = $first; $i <= $last; ++$i ) {
			if ( ++$count[ $i ] > 4 ) {
				return array();
			}
			$start   = $i * 1440 + $opens;
			$end     = $i * 1440 + $ends + ( $ends < $opens ? 1440 : 0 );
			$slots[] = array( $start, $end );
			if ( $end > 10080 ) {
				$slots[] = array( 0, $end - 10080 );
			}
		}
	}
	sort( $slots );
	$previous = 0;
	foreach ( $slots as $slot ) {
		if ( $slot[0] < $previous ) {
			return array();
		}
		$previous = $slot[1];
	}
	return $lines;
}

/**
 * Use readable hours on the site while retaining older descriptions as entered.
 *
 * @param string $hours Weekly schedule.
 */
function display_hours( string $hours ): string {
	if ( ALWAYS_OPEN === $hours ) {
		return __( 'Open 24/7', 'sme-core' );
	}
	$lines = weekly_hours( $hours );
	if ( ! $lines ) {
		return $hours;
	}
	global $wp_locale;
	$days = array();
	foreach ( WEEK as $i => $day ) {
		$days[ $day ] = $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( ( $i + 1 ) % 7 ) );
	}
	return strtr( str_replace( '-', "\u{2013}", implode( ', ', $lines ) ), $days );
}
