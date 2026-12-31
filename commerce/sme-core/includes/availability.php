<?php
/**
 * Local service calendars. Store wall times, return absolute intervals.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/**
 * Validate an exact set of string fields.
 *
 * @param mixed $row Submitted record.
 * @param array $fields Maximum lengths.
 */
function calendar_fields( mixed $row, array $fields ): bool {
	if ( ! is_array( $row ) || count( $fields ) !== count( $row ) ) {
		return false;
	}
	foreach ( $fields as $key => $length ) {
		if ( ! is_string( $row[ $key ] ?? null ) || mb_strlen( $row[ $key ] ) > $length ) {
			return false;
		}
	}
	return true;
}

/**
 * Validate real calendar dates without timezone normalisation.
 *
 * @param string $date Local date.
 */
function calendar_date( string $date ): bool {
	return preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/D', $date, $m ) && checkdate( $m[2], $m[3], $m[1] );
}

/**
 * Validate one location before any option is saved.
 *
 * @param mixed $value Calendar settings.
 * @param bool  $branch Additional location.
 */
function clean_calendar( mixed $value, bool $branch ): array|\WP_Error {
	$error = new \WP_Error( 'calendar', __( 'Check schedule names, unique IDs, dates and periods. Dates for the same target and priority must not overlap.', 'sme-core' ), 'hours' );
	if ( ! is_array( $value ) || 4 !== count( $value ) || ! is_string( $value['id'] ?? null )
		|| ! preg_match( '/^[a-z][a-z0-9-]{0,39}$/D', $value['id'] ) || ( 'main' === $value['id'] ) === $branch
		|| ! is_string( $value['label'] ?? null ) || mb_strlen( $value['label'] ) > 60 ) {
		return $error;
	}
	$value['label'] = sanitize_text_field( $value['label'] );
	foreach ( array(
		'services'   => 7,
		'exceptions' => 64,
	) as $key => $limit ) {
		if ( ! is_array( $value[ $key ] ?? null ) || ! array_is_list( $value[ $key ] ) || count( $value[ $key ] ) > $limit ) {
			return $error;
		}
	}
	$ids = array( 'primary', 'all' );
	foreach ( $value['services'] as $i => $row ) {
		if ( ! calendar_fields(
			$row,
			array(
				'id'    => 40,
				'label' => 60,
				'hours' => 600,
			)
		)
			|| ! preg_match( '/^[a-z][a-z0-9-]*$/D', $row['id'] ) || in_array( $row['id'], $ids, true )
			|| ! sanitize_text_field( $row['label'] ) || ( '' !== $row['hours'] && ! weekly_hours( $row['hours'] ) ) ) {
			return $error;
		}
		$ids[]                            = $row['id'];
		$value['services'][ $i ]['label'] = sanitize_text_field( $row['label'] );
	}
	$ranges = array();
	foreach ( $value['exceptions'] as $i => $row ) {
		if ( ! calendar_fields(
			$row,
			array(
				'target' => 40,
				'kind'   => 10,
				'from'   => 10,
				'to'     => 10,
				'hours'  => 60,
				'reason' => 150,
			)
		)
			|| ! in_array( $row['kind'], array( 'pause', 'closed', 'replace' ), true )
			|| ! in_array( $row['target'], $ids, true ) || ! calendar_date( $row['from'] )
			|| ( '' !== $row['to'] && ( ! calendar_date( $row['to'] ) || $row['to'] < $row['from'] ) ) ) {
			return $error;
		}
		$pause = 'pause' === $row['kind'];
		$key   = $pause ? '*pause' : $row['target'];
		$end   = $row['to'] ? $row['to'] : ( $pause ? '9999-12-31' : $row['from'] );
		foreach ( $ranges[ $key ] ?? array() as [$first, $last, $target] ) {
			if ( $first <= $end && $last >= $row['from'] && ( $target === $row['target'] || 'all' === $target || 'all' === $row['target'] ) ) {
				return $error;
			}
		}
		$ranges[ $key ][] = array( $row['from'], $end, $row['target'] );
		if ( 'replace' === $row['kind'] ) {
			if ( ! preg_match( '/^\d\d:\d\d-\d\d:\d\d(?:,\d\d:\d\d-\d\d:\d\d){0,3}$/D', $row['hours'] )
				|| ! weekly_hours( 'Mo ' . str_replace( ',', "\nMo ", $row['hours'] ) ) ) {
				return $error;
			}
		} elseif ( '' !== $row['hours'] ) {
			return $error;
		}
		$value['exceptions'][ $i ]['reason'] = sanitize_text_field( $row['reason'] );
	}
	return $value;
}

/**
 * Expand validated ranges into ISO weekday rows.
 *
 * @param string $hours Weekly text.
 */
function service_week( string $hours ): array {
	$week = array_fill( 0, 7, array() );
	foreach ( weekly_hours( $hours ) as $line ) {
		[$days, $period] = explode( ' ', $line );
		$start           = array_search( substr( $days, 0, 2 ), WEEK, true );
		$end             = array_search( substr( $days, -2 ), WEEK, true );
		for ( $i = $start; $i <= $end; ++$i ) {
			$week[ $i ][] = ALWAYS_OPEN === $hours ? '00:00-24:00' : $period;
		}
	}
	foreach ( $week as &$day ) {
		sort( $day );
	}
	return $week;
}

/**
 * Select one local override, regardless of input order.
 *
 * @param array  $rules Validated exceptions.
 * @param string $id Service.
 * @param string $date Local day.
 */
function service_override( array $rules, string $id, string $date ): ?array {
	$matches = array();
	foreach ( $rules as $row ) {
		$pause = 'pause' === $row['kind'];
		$end   = $row['to'] ? $row['to'] : ( $pause ? '9999-12-31' : $row['from'] );
		if ( $row['from'] <= $date && $date <= $end && in_array( $row['target'], array( 'all', $id ), true ) ) {
			$matches[ $pause ? 2 : ( $id === $row['target'] ? 1 : 0 ) ] = $row;
		}
	}
	return $matches[2] ?? $matches[1] ?? $matches[0] ?? null;
}

/**
 * Map a wall-clock range through each constant-offset segment. Gaps have
 * no instants. Both occurrences of a repeated minute follow the same rule.
 *
 * @param int   $start Wall start as nominal UTC seconds.
 * @param int   $end Wall end.
 * @param array $segments Absolute start, absolute end and offset.
 */
function wall_periods( int $start, int $end, array $segments ): array {
	$result = array();
	foreach ( $segments as [$first, $last, $offset] ) {
		$a = max( $first, $start - $offset );
		$b = min( $last, $end - $offset );
		if ( $a < $b ) {
			$result[] = array( $a, $b );
		}
	}
	return $result;
}

/**
 * Resolve a public schedule for a bounded number of local days.
 *
 * @param array                   $location One public_business location.
 * @param string                  $id Stable service ID.
 * @param \DateTimeImmutable|null $at Optional absolute instant.
 * @param int                     $days Number of days including today.
 */
function availability( array $location, string $id = 'primary', ?\DateTimeImmutable $at = null, int $days = 14 ): ?array {
	$zone = wp_timezone();
	$at   = ( $at ?? apply_filters( 'sme_availability_now', current_datetime() ) )->setTimezone( $zone );
	$cal  = $location['calendar'] ?? array();
	$item = 'primary' === $id ? $location : ( array_column( $cal['services'] ?? array(), null, 'id' )[ $id ] ?? array() );
	$raw  = $item['hours'] ?? '';
	if ( ! weekly_hours( $raw ) ) {
		return null;
	}
	$label    = 'primary' === $id ? ( $cal['label'] ?? '' ) : $item['label'];
	$label    = $label ? $label : __( 'Opening hours', 'sme-core' );
	$week     = service_week( $raw );
	$now      = $at->getTimestamp();
	$base     = strtotime( $at->format( 'Y-m-d' ) . ' UTC' );
	$day      = DAY_IN_SECONDS;
	$limit    = $base + max( 2, min( 366, $days ) ) * $day;
	$steps    = $zone->getTransitions( $base - $day, $limit + $day );
	$segments = array();
	foreach ( $steps ? $steps : array(
		array(
			'ts'     => $base - $day,
			'offset' => $at->getOffset(),
		),
	) as $i => $step ) {
		$segments[] = array( $step['ts'], $steps[ $i + 1 ]['ts'] ?? $limit + $day, $step['offset'] );
	}
	$carry   = array();
	$periods = array();
	$today   = array();
	for ( $date = $base - $day; $date < $limit; $date += $day ) {
		$rule  = service_override( $cal['exceptions'] ?? array(), $id, gmdate( 'Y-m-d', $date ) );
		$list  = $rule ? ( $rule['hours'] ? explode( ',', $rule['hours'] ) : array() ) : $week[ gmdate( 'N', $date ) - 1 ];
		$runs  = $rule ? array() : $carry;
		$carry = array();
		foreach ( $list as $range ) {
			[$a, $b] = explode( '-', $range );
			$start   = strtotime( $a . ' UTC', $date );
			$end     = strtotime( $b . ' UTC', $date );
			if ( $end < $start ) {
				$carry[] = array( $date + $day, $end + $day );
				$end     = $date + $day;
			}
			$runs[] = array( $start, $end );
		}
		if ( $date < $base ) {
			continue;
		}
		if ( $date === $base ) {
			$reason  = $rule['reason'] ?? '';
			$special = (bool) $rule;
		}
		foreach ( $runs as [$start, $end] ) {
			foreach ( wall_periods( $start, $end, $segments ) as $pair ) {
				$periods[] = $pair;
				if ( $date === $base ) {
					$today[] = $pair;
				}
			}
		}
	}
	$merged     = merge_periods( $periods );
	$open       = false;
	$next       = null;
	$transition = null;
	$cutoff     = wall_periods( $limit, $limit + $day, $segments )[0][0] ?? null;
	foreach ( $merged as [$a, $b] ) {
		if ( $now >= $a && $now < $b ) {
			$open       = true;
			$transition = $b === $cutoff ? null : $b;
		} elseif ( $a > $now ) {
			$next = $a;
			if ( ! $open ) {
				$transition = $a;
			}
			break;
		}
	}
	$midnight = wall_periods( $base + $day, $limit, $segments )[0][0];
	return array(
		'label'      => $label,
		'weekly'     => weekly_hours( $raw ),
		'week'       => $week,
		'today'      => merge_periods( $today ),
		'periods'    => $merged,
		'open'       => $open,
		'transition' => $transition,
		'next'       => $next,
		'reason'     => $reason,
		'special'    => $special,
		'weekday'    => (int) $at->format( 'N' ) - 1,
		'refresh'    => min( $midnight, $transition ?? $midnight ) - $now,
	);
}

/**
 * Union touching intervals, including spillover and offset boundaries.
 *
 * @param array $periods Absolute pairs.
 */
function merge_periods( array $periods ): array {
	$merged = array();
	sort( $periods );
	foreach ( $periods as [$a, $b] ) {
		$i = count( $merged ) - 1;
		if ( $i >= 0 && $a <= $merged[ $i ][1] ) {
			$merged[ $i ][1] = max( $merged[ $i ][1], $b );
		} else {
			$merged[] = array( $a, $b );
		}
	}
	return $merged;
}
