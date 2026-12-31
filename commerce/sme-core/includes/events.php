<?php
/**
 * Local event definitions and bounded occurrence expansion.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const EVENT_META = '_sme_event';

/** Stable business location keys. */
function event_locations(): array {
	$business  = public_business();
	$locations = array( 'main' => $business['name'] ?? get_bloginfo( 'name' ) );
	foreach ( $business['branches'] ?? array() as $branch ) {
		if ( isset( $branch['calendar']['id'] ) ) {
			$locations[ $branch['calendar']['id'] ] = $branch['name'];
		}
	}
	return $locations;
}

/**
 * Check the original date independently of moves.
 *
 * @param array  $event Definition.
 * @param string $date Local date.
 */
function event_matches( array $event, string $date ): bool {
	if ( $date < $event['date'] || ( $event['until'] && $date > $event['until'] ) ) {
		return false;
	}
	$day   = new \DateTimeImmutable( $date, new \DateTimeZone( 'UTC' ) );
	$first = new \DateTimeImmutable( $event['date'], new \DateTimeZone( 'UTC' ) );
	return match ( $event['repeat'] ) {
		'once' => $date === $event['date'],
		'weekly' => 0 === $first->diff( $day )->days % 7,
		'fortnightly' => 0 === $first->diff( $day )->days % 14,
		'weekdays' => in_array( $day->format( 'N' ), $event['days'], true ),
		default => false,
	};
}

/**
 * Resolve each endpoint in local time. Skip nonexistent spring times.
 *
 * @param string $date Start day.
 * @param string $start Wall time.
 * @param string $end Optional wall time.
 */
function event_interval( string $date, string $start, string $end ): ?array {
	if ( ! calendar_date( $date ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $start )
		|| ( '' !== $end && ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $end ) ) || $end === $start ) {
		return null;
	}
	$from   = new \DateTimeImmutable( "$date $start", wp_timezone() );
	$last   = $end < $start ? $from->modify( '+1 day' )->format( 'Y-m-d' ) : $date;
	$finish = $end ? $end : '00:00';
	$to     = new \DateTimeImmutable( "$last $finish", wp_timezone() );
	return $from->format( 'Y-m-d H:i' ) === "$date $start" && $to->format( 'Y-m-d H:i' ) === "$last $finish" && $to > $from ? compact( 'from', 'to' ) : null;
}

/**
 * Parse a complete form before writing. One exception per original date.
 *
 * @param array $input Submitted fields.
 */
function event_parse( array $input ): ?array {
	$days = $input['days'] ?? array();
	unset( $input['days'] );
	if ( ! calendar_fields(
		$input,
		array(
			'date'        => 10,
			'start'       => 5,
			'end'         => 5,
			'until'       => 10,
			'repeat'      => 11,
			'location'    => 40,
			'host'        => 120,
			'description' => 2000,
			'admission'   => 160,
			'tickets'     => 300,
			'url'         => 500,
			'featured'    => 1,
			'cancelled'   => 1,
			'exceptions'  => 2000,
		)
	) || ! is_array( $days ) || count( $days ) > 7 || count( array_filter( $days, 'is_string' ) ) !== count( $days )
		|| array_diff( $days, array( '1', '2', '3', '4', '5', '6', '7' ) )
		|| ! in_array( $input['repeat'], array( 'once', 'weekly', 'fortnightly', 'weekdays' ), true )
		|| ( 'weekdays' === $input['repeat'] && ! $days )
		|| ! event_interval( $input['date'], $input['start'], $input['end'] )
		|| ( '' !== $input['until'] && ( ! calendar_date( $input['until'] ) || $input['until'] < $input['date'] ) )
		|| ! isset( event_locations()[ $input['location'] ] )
		|| ! in_array( $input['featured'], array( '0', '1' ), true ) || ! in_array( $input['cancelled'], array( '0', '1' ), true ) ) {
		return null;
	}
	$url = $input['url'];
	if ( '' !== $url && ( ! filter_var( $url, FILTER_VALIDATE_URL ) || ! str_starts_with( $url, 'https://' ) || null !== wp_parse_url( $url, PHP_URL_USER ) ) ) {
		return null;
	}
	foreach ( array( 'host', 'description', 'admission', 'tickets' ) as $key ) {
		$input[ $key ] = sanitize_textarea_field( $input[ $key ] );
	}
	$input['days']    = array_values( array_unique( $days ) );
	$input['changes'] = array();
	$lines            = trim( $input['exceptions'] );
	if ( '' === $lines ) {
		return $input;
	}
	foreach ( preg_split( '/\R/', $lines ) as $line ) {
		$parts    = preg_split( '/\s+/', trim( $line ) );
		$original = array_shift( $parts );
		if ( ! calendar_date( $original ) || ! event_matches( $input, $original ) || isset( $input['changes'][ $original ] ) || count( $input['changes'] ) >= 50 ) {
			return null;
		}
		if ( array( 'cancel' ) === $parts ) {
			$input['changes'][ $original ] = array( 'cancelled' => '1' );
		} elseif ( in_array( count( $parts ), array( 2, 3 ), true ) && event_interval( $parts[0], $parts[1], $parts[2] ?? '' ) ) {
			$input['changes'][ $original ] = array(
				'date'  => $parts[0],
				'start' => $parts[1],
				'end'   => $parts[2] ?? '',
			);
		} else {
			return null;
		}
	}
	$targets = array();
	foreach ( $input['changes'] as $original => $move ) {
		if ( isset( $move['date'] ) ) {
			$key = $move['date'] . ' ' . $move['start'];
			if ( isset( $targets[ $key ] ) || ( $original !== $move['date'] && $move['start'] === $input['start'] && event_matches( $input, $move['date'] ) && ! isset( $input['changes'][ $move['date'] ]['date'] ) ) ) {
				return null;
			}
			$targets[ $key ] = true;
		}
	}
	return $input;
}

/**
 * Include overnight carry and moves from outside the requested window.
 *
 * @param array              $event Saved definition.
 * @param \DateTimeImmutable $now Site clock.
 * @param int                $days Calendar days including today.
 */
function event_occurrences( array $event, \DateTimeImmutable $now, int $days ): array {
	$today = $now->setTimezone( wp_timezone() )->setTime( 0, 0 );
	$stop  = $today->modify( '+' . max( 1, min( 90, $days ) ) . ' days' );
	$dates = $event['changes'];
	for ( $day = $today->modify( '-1 day' ); $day < $stop; $day = $day->modify( '+1 day' ) ) {
		$date = $day->format( 'Y-m-d' );
		if ( event_matches( $event, $date ) ) {
			$dates[ $date ] ??= array();
		}
	}
	$rows = array();
	foreach ( $dates as $original => $change ) {
		$actual   = $change + array( 'date' => $original ) + $event;
		$interval = event_interval( $actual['date'], $actual['start'], $actual['end'] );
		if ( $interval && $interval['from'] < $stop && $interval['to'] > $now ) {
			$rows[] = $interval + compact( 'original' ) + $actual;
		}
	}
	return $rows;
}

/**
 * Register a private collection with optional public individual pages.
 *
 * @param array $definition Registry entry.
 */
function register_events( array $definition ): void {
	$public = (bool) apply_filters( 'sme_event_public', false );
	register_post_type(
		'sme_event',
		array(
			'labels'              => $definition['labels'],
			'public'              => $public,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'rewrite'             => $public ? array(
				'slug'       => 'event',
				'with_front' => false,
				'feeds'      => false,
			) : false,
			'query_var'           => $public,
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
			'supports'            => array( 'title', 'thumbnail', 'revisions' ),
			'menu_icon'           => 'dashicons-calendar-alt',
		)
	);
	register_taxonomy(
		'sme_event_category',
		'sme_event',
		array(
			'label'             => __( 'Event categories', 'sme-core' ),
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
			'query_var'         => false,
			'rewrite'           => false,
			'capabilities'      => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), 'edit_pages' ),
		)
	);
	register_post_meta(
		'sme_event',
		EVENT_META,
		array(
			'type'              => 'array',
			'single'            => true,
			'revisions_enabled' => true,
			'show_in_rest'      => false,
		)
	);
	require_once __DIR__ . '/event-block.php';
	if ( is_admin() ) {
		require_once __DIR__ . '/event-admin.php';
	}
}
