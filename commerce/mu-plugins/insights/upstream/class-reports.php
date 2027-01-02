<?php
/**
 * Calendar ranges and section-specific reporting.
 *
 * @package WebsiteInsights
 */

namespace WebsiteInsights;

defined( 'ABSPATH' ) || exit;

/** Calendar calculations and cache management. */
final class Reports {
	public const RANGES = array(
		'today'     => 'Today',
		'yesterday' => 'Yesterday',
		'7'         => 'Last 7 days',
		'30'        => 'Last 30 days',
		'90'        => 'Last 90 days',
		'month'     => 'This month',
		'last'      => 'Last month',
		'custom'    => 'Custom dates',
	);
	public const TABLES = array(
		'sources'   => array( 'Traffic sources', 'sessionSource', 'sessions' ),
		'channels'  => array( 'Channels', 'sessionDefaultChannelGroup', 'sessions' ),
		'referrals' => array( 'Referring websites', 'sessionSource', 'sessions' ),
		'campaigns' => array( 'Campaigns', 'sessionCampaignName', 'sessions' ),
		'devices'   => array( 'Devices', 'deviceCategory', 'sessions' ),
		'countries' => array( 'Countries', 'country', 'sessions' ),
		'audience'  => array( 'New and returning visitors', 'newVsReturning', 'totalUsers' ),
		'pages'     => array( 'Most viewed pages', 'pagePath', 'screenPageViews' ),
		'landings'  => array( 'Landing pages', 'landingPage', 'sessions' ),
		'events'    => array( 'Conversion events', 'eventName', 'eventCount' ),
		'origin'    => array( 'Conversions by source', 'sessionSource', 'eventCount' ),
		'entry'     => array( 'Conversions by landing page', 'landingPage', 'eventCount' ),
	);
	public const GROUPS = array(
		'overview'    => array( 'sources', 'pages', 'events' ),
		'traffic'     => array( 'sources', 'channels', 'referrals', 'campaigns', 'devices', 'countries', 'audience' ),
		'content'     => array( 'pages', 'landings' ),
		'conversions' => array( 'events', 'origin', 'entry' ),
		'reports'     => array( 'sources', 'pages', 'events' ),
	);

	/**
	 * Resolve calendar dates and the comparison interval.
	 *
	 * @param string $zone Property time zone.
	 * @param string $range Period identifier.
	 * @param string $from Custom start.
	 * @param string $to Custom end.
	 * @param string $today Reference date.
	 * @throws \RuntimeException Dates are invalid or outside the allowed range.
	 */
	public static function dates( string $zone, string $range, string $from = '', string $to = '', string $today = 'today' ): array {
		$now = new \DateTimeImmutable( $today, new \DateTimeZone( $zone ) );
		$end = $now->modify( '-1 day' );
		switch ( $range ) {
			case 'custom':
				foreach ( array( $from, $to ) as $date ) {
					if ( ! preg_match( '/^\d{4}-\d\d-\d\d$/D', $date ) || ! wp_checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8 ), (int) substr( $date, 0, 4 ), $date ) ) {
						throw new \RuntimeException( 'Choose valid calendar dates.' );
					}
				}
				$start = $now->modify( $from );
				$end   = $now->modify( $to );
				break;
			case 'today':
				$start = $now;
				$end   = $now;
				break;
			case 'yesterday':
				$start = $end;
				break;
			case 'month':
				$start = $now->modify( 'first day of this month' );
				$end   = $now;
				break;
			case 'last':
				$start = $now->modify( 'first day of last month' );
				$end   = $now->modify( 'last day of last month' );
				break;
			default:
				$days  = in_array( $range, array( '7', '30', '90' ), true ) ? (int) $range : 30;
				$start = $now->modify( "-$days days" );
		}
		$n = $start->diff( $end )->days + 1;
		if ( $start > $end || $end > $now || $n > 366 || $start->format( 'Y' ) < '2015' ) {
			throw new \RuntimeException( 'Choose up to 366 days, ending today or earlier, from 2015 onwards.' );
		}
		$before = 'last' === $range ? $start->modify( 'first day of previous month' ) : $start->modify( "-$n days" );
		return array_map( static fn( $d )=>$d->format( 'Y-m-d' ), array( $start, $end, $before, $start->modify( '-1 day' ) ) );
	}


	/**
	 * Select dimensions, metrics and filters for the requested screen.
	 *
	 * @param array  $cfg Site settings.
	 * @param array  $dates Calendar dates.
	 * @param string $tab Report section.
	 */
	public static function specs( array $cfg, array $dates, string $tab ): array {
		$specs  = array();
		$events = array_filter( $cfg['events'] );
		if ( in_array( $tab, array( 'overview', 'reports', 'conversions' ), true ) ) {
			foreach ( array(
				'current'  => array_slice( $dates, 0, 2 ),
				'previous' => array_slice( $dates, 2 ),
			) as $key => $period ) {
				$specs[ $key ] = array( $period, array(), array( 'totalUsers', 'screenPageViews', 'sessions', 'userEngagementDuration' ), array() );
				if ( $events ) {
					$specs[ $key . '_events' ] = array( $period, array( 'eventName' ), array( 'eventCount' ), $events );
				}
			}
		}
		if ( in_array( $tab, array( 'overview', 'traffic', 'content' ), true ) ) {
			$specs['trend'] = array( $dates, array( 'date' ), array( 'totalUsers', 'screenPageViews' ), array() );
		}
		foreach ( self::GROUPS[ $tab ] as $key ) {
			[, $dim, $metric] = self::TABLES[ $key ];
			if ( 'events' === $key || ( 'eventCount' === $metric && ! $events ) ) {
				continue;
			}
			$specs[ $key ] = array( $dates, array( $dim ), array( $metric ), 'eventCount' === $metric ? $events : array() );
		}
		return $specs;
	}


	/**
	 * Calculate cards from period totals, avoiding double counting daily users.
	 *
	 * @param array  $rows Report rows.
	 * @param array  $cfg Site settings.
	 * @param string $key Lookup key.
	 */
	public static function totals( array $rows, array $cfg, string $key = 'current' ): array {
		[$users, $views, $visits, $seconds] = $rows[ $key ][0] ?? array( 0, 0, 0, 0 );
		$events                             = array_column( $rows[ $key . '_events' ] ?? array(), 1, 0 );
		$counts                             = array();
		foreach ( $cfg['events'] as $id => $name ) {
			$counts[ $id ] = $name ? ( $events[ $name ] ?? 0 ) : null;
		}
		return array( $users, $views, $visits, $counts['enquiry'], $counts['phone'], $counts['email'], $visits && isset( $counts['enquiry'] ) ? round( 100 * $counts['enquiry'] / $visits, 2 ) : null, $users ? round( $seconds / $users ) : null );
	}


	/**
	 * Read one scoped report, refreshing only when necessary.
	 *
	 * @param array  $cfg Site settings.
	 * @param array  $dates Calendar dates.
	 * @param string $tab Report section.
	 * @param bool   $force Request fresh results.
	 * @throws \RuntimeException No usable report is available.
	 */
	public static function get( array $cfg, array $dates, string $tab, bool $force = false, bool $cached_only = false ): array {
		$search = 'search' === $tab;
		if ( 'demo' === $cfg['mode'] && 'local' === wp_get_environment_type() && class_exists( Demo::class, false ) ) {
			return Demo::generate( $cfg, $dates, $tab );
		}
		if ( 'live' !== $cfg['mode'] || ( ! $search && ! $cfg['property'] ) || ( $search && ! $cfg['site'] ) ) {
			throw new \RuntimeException( $search ? 'Search Console is not connected.' : 'Analytics is disconnected. Ask your administrator to complete setup.' );
		}
		if ( ! getenv( 'WEBSITE_INSIGHTS_SERVICE_ACCOUNT' ) ) {
			throw new \RuntimeException( 'The hosting service account is unavailable.', 401 );
		}
		$scope  = md5( wp_json_encode( array( get_current_blog_id(), $cfg['property'], $cfg['site'], $cfg['events'], $cfg['timezone'], $cfg['generation'], wp_hash( (string) getenv( 'WEBSITE_INSIGHTS_SERVICE_ACCOUNT' ) ) ) ) );
		$key    = 'wi_' . md5( $scope . $tab . implode( ',', $dates ) );
		$cache  = get_transient( $key );
		$now    = time();
		$denied = 'wi_denied_' . $scope . (int) $search;
		if ( get_transient( $denied ) && ! $force ) {
			throw new \RuntimeException( 'Google access needs review. Ask an administrator to test the connection.', 403 );
		}
		if ( ! $force && $cache && $cache['time'] + $cfg['hours'] * HOUR_IN_SECONDS > $now ) {
			return $cache;
		}
        if ( $cached_only ) {
            if ( $cache ) { return $cache + array( 'stale' => true ); }
            throw new \RuntimeException( 'Open the full report to refresh Google data.' );
        }
		$limit = 'wi_limit_' . $scope;
		$usage = (int) get_transient( $limit );
		$pause = 'wi_pause_' . $scope . (int) $search;
		try {
			if ( $usage >= 12 || get_transient( $pause ) || get_transient( $key . '_lock' ) ) {
				throw new \RuntimeException( 'Refresh paused. Try again in a few minutes.', 429 );
			}
			set_transient( $limit, $usage + 1, 60 );
			set_transient( $key . '_lock', 1, 60 );
			try {
				$api  = new Google( $cfg, $search );
				$data = $search ? $api->search( $dates ) : $api->analytics( self::specs( $cfg, $dates, $tab ) );
			} finally {
				delete_transient( $key . '_lock' );
			}
			delete_transient( $denied );
			$data['time']   = $now;
			$data['events'] = $data['current_events'] ?? array();
			set_transient( $key, $data, ( $cfg['hours'] + 24 ) * HOUR_IN_SECONDS );
			return $data;
		} catch ( \RuntimeException $e ) {
			if ( in_array( $e->getCode(), array( 401, 403 ), true ) ) {
				set_transient( $denied, 1, ( $cfg['hours'] + 24 ) * HOUR_IN_SECONDS );
				delete_transient( $key );
			}
			if ( 429 === $e->getCode() && ! get_transient( $pause ) ) {
				set_transient( $pause, 1, 120 );
			}
			if ( $cache && in_array( $e->getCode(), array( 429, 503 ), true ) ) {
				return $cache + array( 'stale' => $e->getMessage() );
			}
			throw $e;
		}
	}
}
