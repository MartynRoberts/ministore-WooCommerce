<?php
/**
 * Read-only report UI and accessible chart data.
 *
 * @package WebsiteInsights
 */

namespace WebsiteInsights;

defined( 'ABSPATH' ) || exit;

/** Report screens and presentation helpers. */
final class Dashboard {
	public const TABS    = array(
		'overview'    => 'Overview',
		'traffic'     => 'Traffic',
		'content'     => 'Content',
		'conversions' => 'Conversions',
		'search'      => 'Search Performance',
		'reports'     => 'Reports',
		'settings'    => 'Settings',
	);
	public const METRICS = array( 'Unique visitors', 'Page views', 'Sessions', 'Enquiries', 'Phone clicks', 'Email clicks', 'Enquiry rate', 'Engagement' );
	public const HELP    = array( 'People who visited your site', 'Total views, including repeats', 'Visits, including return visits', 'Forms accepted, delivery unconfirmed', 'Intent to call, not completed calls', 'Intent to email, not sent messages', 'Enquiry events per 100 sessions', 'Average active time per visitor' );
	public const SEARCH  = array( 'Clicks', 'Impressions', 'Click-through rate', 'Average position' );


	/**
	 * Enqueue assets on the authorised report screen only.
	 */
	public static function load(): void {
		if ( 'settings' === self::input( 'tab' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		wp_enqueue_style( 'sme-admin-ui', plugins_url( 'admin-ui.css', FILE ), array(), (string) filemtime( __DIR__ . '/admin-ui.css' ) );
		wp_enqueue_style( 'wi-ui', plugins_url( 'style.css', FILE ), array( 'sme-admin-ui' ), (string) filemtime( __DIR__ . '/style.css' ) );
		wp_enqueue_script( 'wi-ui', plugins_url( 'dashboard.js', FILE ), array(), (string) filemtime( __DIR__ . '/dashboard.js' ), true );
	}

	/**
	 * Read a scalar navigation parameter.
	 *
	 * @param string $key Lookup key.
	 * @param string $fallback Default value.
	 */
	public static function input( string $key, string $fallback = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only date and tab selection.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $fallback;
	}

	/**
	 * Keep the selected period when changing tabs.
	 *
	 * @param string $tab Report section.
	 */
	public static function url( string $tab ): string {
		return add_query_arg(
			array(
				'page'  => SLUG,
				'tab'   => $tab,
				'range' => self::input( 'range', '30' ),
				'from'  => self::input( 'from' ),
				'to'    => self::input( 'to' ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Resolve calendar dates and the comparison interval.
	 *
	 * @param array $cfg Site settings.
	 */
	public static function dates( array $cfg ): array {
		return Reports::dates( $cfg['timezone'], self::input( 'range', '30' ), self::input( 'from' ), self::input( 'to' ) );
	}

	/**
	 * Format a card value with its unit.
	 *
	 * @param mixed $n Metric value.
	 * @param int   $i Metric index.
	 */
	public static function value( $n, int $i ): string {
		if ( null === $n ) {
			return '—';
		}
		if ( 7 === $i ) {
			return sprintf( '%dm %02ds', intdiv( (int) $n, 60 ), $n % 60 );
		}
		return number_format_i18n( $n, 6 === $i ? 2 : 0 ) . ( 6 === $i ? '%' : '' );
	}

	/**
	 * Compare headline metrics against the previous period.
	 *
	 * @param array $data Normalised results.
	 * @param array $cfg Site settings.
	 * @param array $indices Metrics in display order.
	 */
	public static function cards( array $data, array $cfg, array $indices ): void {
		$before = Reports::totals( $data, $cfg, 'previous' );
		$totals = Reports::totals( $data, $cfg );
		echo '<div class="wi-grid">';
		foreach ( $indices as $i ) {
			$n     = $totals[ $i ];
			$delta = $before[ $i ] && null !== $n ? round( ( $n / $before[ $i ] - 1 ) * 100, 1 ) : null;
			$cls   = null === $delta || ! $delta ? '' : ( $delta > 0 ? 'up' : 'down' );
			$text  = null === $delta ? 'No comparison' : ( $delta > 0 ? '+' : '' ) . number_format_i18n( $delta, 1 ) . '%';
			echo '<section><h2>' . esc_html( self::METRICS[ $i ] ) . '</h2><strong>' . esc_html( self::value( $n, $i ) ) . '</strong> <span class="' . esc_attr( $cls ) . '">' . esc_html( $text ) . '</span><small>' . esc_html( self::HELP[ $i ] ) . '</small></section>';
		}
		echo '</div>';
	}

	/**
	 * Map API fields to readable headings.
	 *
	 * @param string $key Lookup key.
	 * @param bool   $search Whether to use Search Console.
	 */
	public static function headers( string $key, bool $search ): array {
		if ( $search ) {
			return array_merge( array( 'trend' === $key ? 'Date' : ( 'pages' === $key ? 'Page' : 'Query' ) ), self::SEARCH );
		}
		if ( 'trend' === $key ) {
			return array( 'Date', 'Visitors', 'Views' );
		}
		return array(
			Reports::TABLES[ $key ][0],
			match ( Reports::TABLES[ $key ][2] ) {
							'eventCount'=>'Events', 'screenPageViews'=>'Views', 'totalUsers'=>'Users', default=>'Sessions'},
		);
	}

	/**
	 * Render sortable rows with a usable no-script fallback.
	 *
	 * @param string $key Lookup key.
	 * @param array  $rows Report rows.
	 * @param bool   $search Whether to use Search Console.
	 */
	public static function table( string $key, array $rows, bool $search ): void {
		$labels = self::headers( $key, $search );
		if ( ! $search && 'trend' !== $key ) {
			$labels[0] = match ( $key ) {
				'sources', 'origin' => 'Source',
				'pages', 'landings', 'entry' => 'Page',
				'events' => 'Action',
				'audience' => 'Visitor type',
				'channels' => 'Channel',
				'referrals' => 'Website',
				'campaigns' => 'Campaign',
				'devices' => 'Device',
				'countries' => 'Country',
				default => Reports::TABLES[ $key ][0],
			};
		}
		$peak = ! $search && 'trend' !== $key && $rows ? max( array_column( $rows, 1 ) ) : 0;
		echo '<div class="wi-table"><table><thead><tr>';
		foreach ( $labels as $name ) {
			echo '<th scope="col">' . esc_html( $name ) . '</th>';}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$bar = $peak ? '--width:' . round( 100 * $row[1] / $peak, 2 ) . '%' : '';
			echo '<tr style="' . esc_attr( $bar ) . '">';
			foreach ( $row as $i => $cell ) {
				$value = $i ? number_format_i18n( $cell, $search && $i >= 3 ? 2 : 0 ) . ( $search && 3 === $i ? '%' : '' ) : $cell;
				echo '<td' . ( $i ? ' data-value="' . esc_attr( $cell ) . '"' : '' ) . '>' . esc_html( $value ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		if ( ! $rows ) {
			echo '<p>No recorded activity for these dates.</p>';}
	}

	/**
	 * Render the same interactive plot on the client dashboard and full reports.
	 *
	 * @param array  $rows Daily report rows.
	 * @param string $tab  Report section.
	 */
	public static function trend( array $rows, string $tab = 'overview', array $labels = array(), array $comparison = array() ): void {
		$search = 'search' === $tab;
		$shade  = wp_unique_id( 'sme-shade-' );
		wp_enqueue_script( 'wi-trend', plugins_url( 'trend.js', FILE ), array(), (string) filemtime( __DIR__ . '/trend.js' ), true );
		?>
		<div class="sme-trend" hidden data-previous="<?php echo esc_attr( wp_json_encode( $comparison ) ); ?>" data-series="<?php echo esc_attr( wp_json_encode( $rows ) ); ?>">
			<div class="sme-trend-controls">
				<select aria-label="Daily trend">
					<?php if ( $labels ) : foreach ( $labels as $i => $label ) : ?>
                    <option value="<?php echo (int) $i + 1; ?>"><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; else : ?>
                    <option value="1"><?php echo $search ? 'Daily clicks' : 'Daily visitors'; ?></option>
					<option value="2" <?php selected( $tab, 'content' ); ?>><?php echo $search ? 'Daily impressions' : 'Daily page views'; ?></option>
                    <?php endif; ?>
				</select>
				<output></output>
			</div>
			<div class="sme-plot">
				<div class="sme-scale" aria-hidden="true"></div>
				<svg aria-hidden="true" viewBox="0 0 600 150" preserveAspectRatio="none">
					<defs><linearGradient id="<?php echo esc_attr( $shade ); ?>" x1="0" x2="0" y1="0" y2="1"><stop stop-color="currentColor" stop-opacity=".22"/><stop offset="1" stop-color="currentColor" stop-opacity=".015"/></linearGradient></defs>
					<path stroke="#dfe8ed" stroke-dasharray="4 4" d="M0 0H600M0 50H600M0 100H600M0 150H600"/>
					<polygon fill="url(#<?php echo esc_attr( $shade ); ?>)"/>
					<polyline fill="none" stroke="currentColor" stroke-width="2.6" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
				</svg>
				<span class="sme-marker"></span>
				<input type="range" min="0" aria-label="Explore daily figures">
			</div>
			<div class="sme-axis" aria-hidden="true"></div>
		</div>
		<?php
	}

	/**
	 * Provide the daily table enhanced by the local chart script.
	 *
	 * @param array  $rows Report rows.
	 * @param string $tab Report section.
	 */
	public static function chart( array $rows, string $tab ): void {
		$search = 'search' === $tab;
		if ( ! $rows ) {
			echo '<section>No daily data for these dates.</section>';
			return;
		}
		sort( $rows );
		foreach ( $rows as &$r ) {
			if ( ! $search ) {
				$r[0] = substr( $r[0], 0, 4 ) . '-' . substr( $r[0], 4, 2 ) . '-' . substr( $r[0], 6, 2 );
			}
		}
		unset( $r );
		echo '<section class="wi-chart"><h2>' . ( $search ? 'Search trend' : 'Daily activity' ) . '</h2>';
		self::trend( $rows, $tab );
		echo '<details><summary>Daily figures</summary>';
		self::table( 'trend', $rows, $search );
		echo '</details></section>';
	}

	/**
	 * Dispatch an authorised screen.
	 */
	public static function page(): void {
		$cfg  = Settings::read();
		$tabs = self::TABS;
		if ( ! current_user_can( 'manage_options' ) ) {
			unset( $tabs['settings'] );
		}
		$tab = self::input( 'tab', 'overview' );
		if ( ! current_user_can( CAP ) || ! isset( $tabs[ $tab ] ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		?>
		<div class="wrap wi sme-admin">
		<header class="sme-heading" role="presentation">
		<?php
		if ( $cfg['logo'] ) {
			echo '<img alt="" src="' . esc_url( $cfg['logo'] ) . '">';}
		?>
		<div><small class="sme-site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></small><h1><?php echo esc_html( $cfg['title'] ); ?></h1></div>
		<?php if ( 'demo' === $cfg['mode'] ) : ?>
			<p class="wi-demo"><b>Demo data</b> · Simulated figures. Google and email are off.</p>
		<?php endif; ?>
		</header>
		<nav class="sme-nav" aria-label="Insights">
		<?php
		foreach ( $tabs as $id => $label ) {
			echo '<a ' . ( $tab === $id ? 'aria-current="page"' : '' ) . ' href="' . esc_url( self::url( $id ) ) . '">' . esc_html( $label ) . '</a>';
		}
		?>
		</nav>
		<?php
		$key = 'wi_notice_' . get_current_user_id();
		if ( get_transient( $key ) ) {
			echo '<p role="status">' . esc_html( get_transient( $key ) ) . '</p>';
			delete_transient( $key );
		}
		$tips = array(
			'overview'    => 'Compare visits and enquiries to see whether they rose or fell together.',
			'traffic'     => 'See which websites and channels bring you visits to help plan your next promotion.',
			'content'     => 'Compare popular pages with the pages people visit first. Make it easy to get in touch on both.',
			'conversions' => 'Track enquiries separately from phone and email clicks. One visitor can take several actions.',
			'search'      => 'Look for searches with many impressions but few clicks. Check whether the page title matches what people need.',
			'reports'     => 'Preview the email summary for your chosen dates or download the figures for your own records.',
			'settings'    => 'Connect your data, choose which actions to measure and manage who can view or receive reports.',
		);
		echo '<div class="wi-intro"><div><h2>' . esc_html( $tabs[ $tab ] ) . '</h2><p>' . esc_html( $tips[ $tab ] ) . '</p></div>';
		if ( 'settings' === $tab ) {
			echo '</div>';
			Settings::screen( $cfg );
		} else {
			try {
				self::report( $cfg, $tab );
			} catch ( \RuntimeException $e ) {
				echo '<section role="alert"><h2>Report unavailable</h2><p>' . esc_html( $e->getMessage() ) . '</p></section>';
			}
		}
		echo '<footer role="presentation">' . esc_html( $cfg['agency'] ) . ' ';
		if ( $cfg['support'] ) {
			echo '<a href="' . esc_url( $cfg['support'] ) . '">Support</a> ';}
		if ( $cfg['contact'] ) {
			echo '<a href="mailto:' . esc_attr( $cfg['contact'] ) . '">' . esc_html( $cfg['contact'] ) . '</a>';}
		echo '</footer></div>';
	}


	/**
	 * Render period controls and the selected reporting section.
	 *
	 * @param array  $cfg Site settings.
	 * @param string $tab Report section.
	 * @throws \RuntimeException A report cannot be refreshed.
	 */
	private static function report( array $cfg, string $tab ): void {
		$range  = self::input( 'range', '30' );
		$search = 'search' === $tab;
		?>
		<form class="wi-range" method="get">
		<input type="hidden" name="page" value="website-insights"><input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
		<label>Period<select name="range">
		<?php
		foreach ( Reports::RANGES as $id => $name ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $range, $id, false ) . '>' . esc_html( $name ) . '</option>';}
		?>
		</select></label>
		<label>From<input type="date" name="from" value="<?php echo esc_attr( self::input( 'from' ) ); ?>"></label>
		<label>To<input type="date" name="to" value="<?php echo esc_attr( self::input( 'to' ) ); ?>"></label>
		<button class="button button-primary">Apply dates</button>
		</form></div>
		<?php
		$dates = self::dates( $cfg );
		$force = isset( $_POST['wi_refresh'] );
		if ( $force ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Forbidden', '', 403 );
			}
			check_admin_referer( 'wi_refresh' );
			$key = 'wi_manual_' . get_current_blog_id();
			if ( get_transient( $key ) ) {
				throw new \RuntimeException( 'Wait one minute before refreshing.' );
			}
			set_transient( $key, 1, 60 );
		}
		$data   = Reports::get( $cfg, $dates, $tab, $force );
		$labels = array_map( static fn( $date ) => gmdate( 'j M Y', strtotime( $date . ' UTC' ) ), $dates );
		echo '<div class="wi-meta"><b>' . esc_html( $labels[0] . ' – ' . $labels[1] ) . '</b> ';
		if ( in_array( $tab, array( 'overview', 'conversions', 'reports' ), true ) ) {
			echo 'compared with ' . esc_html( $labels[2] . ' – ' . $labels[3] );
		}
		if ( isset( $data['time'] ) ) {
			echo ' · Last synced ' . esc_html( wp_date( 'j M Y H:i T', $data['time'] ) );
			if ( current_user_can( 'manage_options' ) ) {
				echo '<form method="post">';
				wp_nonce_field( 'wi_refresh' );
				echo '<button class="button" name="wi_refresh">Refresh</button></form>';
			}
		}
		$url = add_query_arg(
			array(
				'action' => 'wi_export',
				'tab'    => $tab,
				'range'  => $range,
				'from'   => self::input( 'from' ),
				'to'     => self::input( 'to' ),
			),
			admin_url( 'admin-post.php' )
		);
		echo '<a class="wi-export" href="' . esc_url( wp_nonce_url( $url, 'wi_export' ) ) . '">Download tables as CSV</a>';
		echo '</div>';
		if ( isset( $data['stale'] ) ) {
			echo '<p role="alert">Saved results · ' . esc_html( $data['stale'] ) . '</p>';}
		if ( isset( $data['limited'] ) ) {
			echo '<p>Some rows were grouped, limited or withheld. Tables show up to 400 results.</p>';}
		if ( 'reports' === $tab ) {
			echo '<section class="wi-preview">';
			Delivery::preview( $cfg, $dates, $data );
			echo '</section>';
		} elseif ( 'overview' === $tab ) {
			self::cards( $data, $cfg, array( 0, 2, 3, 6 ) );
		} elseif ( 'conversions' === $tab ) {
			if ( ! array_filter( $cfg['events'] ) ) {
				echo '<section>No conversion events are mapped. Ask an administrator to set up tracking in Settings.</section>';
				return;
			}
			self::cards( $data, $cfg, array( 3, 6, 4, 5 ) );
		} elseif ( $search && ! empty( $data['summary'] ) ) {
			$help = array( 'Clicks from Google search results', 'Times your site appeared in results', 'Share of impressions that led to clicks', 'A lower number means a higher ranking' );
			echo '<div class="wi-grid">';
			foreach ( self::SEARCH as $i => $label ) {
				$value = number_format_i18n( $data['summary'][0][ $i + 1 ], $i >= 2 ? 2 : 0 );
				echo '<section><h2>' . esc_html( $label ) . '</h2><strong>' . esc_html( $value . ( 2 === $i ? '%' : '' ) ) . '</strong><small>' . esc_html( $help[ $i ] ) . '</small></section>';
			}
			echo '</div>';
		}
		if ( 'overview' === $tab ) {
			self::chart( $data['trend'] ?? array(), $tab );
			self::cards( $data, $cfg, array( 1, 7, 4, 5 ) );
		}
		echo '<div class="wi-two wi-' . esc_attr( $tab ) . '">';
		foreach ( ( $search ? array( 'queries', 'pages' ) : Reports::GROUPS[ $tab ] ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$heading = $search ? ( 'queries' === $key ? 'Google search terms' : 'Pages found on Google' ) : Reports::TABLES[ $key ][0];
				echo '<section><h2>' . esc_html( $heading ) . '</h2>';
				if ( 'landings' === $key ) {
					echo '<p>The first page people saw on each visit.</p>';
				} elseif ( 'pages' === $key && 'content' === $tab ) {
					echo '<p>All page views, including repeat views.</p>';
				}
				$rows = $data[ $key ];
				if ( 'events' === $key ) {
					foreach ( $rows as $i => $row ) {
						$event         = array_search( $row[0], $cfg['events'], true );
						$rows[ $i ][0] = Settings::NAMES[ $event ] ?? $row[0];
					}
				}
				self::table( $key, $rows, $search );
				if ( 'overview' === $tab ) {
					$target = array(
						'sources' => 'traffic',
						'pages'   => 'content',
						'events'  => 'conversions',
					)[ $key ];
					echo '<a class="wi-link" href="' . esc_url( self::url( $target ) ) . '">View ' . esc_html( strtolower( self::TABS[ $target ] ) ) . ' →</a>';
				}
				echo '</section>';
			}
		}
		echo '</div>';
		if ( in_array( $tab, array( 'traffic', 'content', 'search' ), true ) ) {
			self::chart( $data['trend'] ?? array(), $tab );
		}
		if ( 'traffic' === $tab ) {
			$labels  = array(
				'human'   => 'Likely human',
				'crawler' => 'Verified crawlers',
				'bot'     => 'Other automation',
				'unknown' => 'Unclassified',
			);
			$quality = isset( $data['demo'] ) ? $data['quality'] : apply_filters( 'wi_request_counts', array(), $dates[0], $dates[1], $cfg['timezone'] );
			echo '<section><h2>Traffic quality</h2><p>These are server requests. A single visitor can make many requests.</p>';
			$valid = is_array( $quality ) && ! array_diff_key( $labels, $quality );
			foreach ( $labels as $id => $label ) {
				$valid = $valid && is_int( $quality[ $id ] ) && $quality[ $id ] >= 0;
			}
			if ( $valid ) {
				echo '<div class="wi-grid">';
				foreach ( $labels as $id => $label ) {
					echo '<div>' . esc_html( $label ) . '<strong>' . esc_html( number_format_i18n( $quality[ $id ] ) ) . '</strong></div>';
				}
				echo '</div>';
			} else {
				echo '<p>Request classification unavailable. Connect a hosting or firewall report to see automated traffic.</p>';
			}
			echo '</section>';
		}
		echo '<details><summary>How these figures are measured</summary>';
		if ( $search ) {
			echo '<p>Google Search Console uses Pacific dates. Final figures can lag several days. Search clicks and Analytics sessions measure different actions.</p>';
		} else {
			echo '<p>GA4 · ' . esc_html( $cfg['timezone'] ) . ' · Known bots are filtered. Google provides no rejected count. Consent choices and blockers can reduce recorded traffic. A dash means the figure is unavailable.</p>';
		}
		echo '</details>';
	}
}
