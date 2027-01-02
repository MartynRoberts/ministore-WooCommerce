<?php
/**
 * Export and private report delivery.
 *
 * @package WebsiteInsights
 */

namespace WebsiteInsights;

defined( 'ABSPATH' ) || exit;

/** Private report distribution. */
final class Delivery {

	/**
	 * Stream the current tables with formula protection.
	 */
	public static function csv(): void {
		if ( ! current_user_can( CAP ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		check_admin_referer( 'wi_export' );
		$cfg = Settings::read();
		$tab = Dashboard::input( 'tab' );
		if ( ! isset( Reports::GROUPS[ $tab ] ) && 'search' !== $tab ) {
			wp_die( 'Unknown report.' );
		}
		try {
			$dates = Dashboard::dates( $cfg );
			$data  = Reports::get( $cfg, $dates, $tab );
		} catch ( \RuntimeException $e ) {
			wp_die( esc_html( $e->getMessage() ) );}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . ( isset( $data['demo'] ) ? 'demo-' : '' ) . 'insights-' . $tab . '.csv"' );
		$stream = fopen( 'php://output', 'w' );
		$write  = static function ( $row ) use ( $stream ) {
			fputcsv( $stream, array_map( static fn( $v )=>is_string( $v ) && preg_match( '/^[\s\x00-\x20]*[=+@-]/u', $v ) ? "'" . $v : $v, $row ), ',', '"', '' );
		};
		$write( array( isset( $data['demo'] ) ? 'DEMO DATA' : $cfg['title'], $dates[0], $dates[1] ) );
		if ( isset( $data['current'] ) ) {
			$write( Dashboard::METRICS );
			$write( Reports::totals( $data, $cfg ) );
		}
		foreach ( 'search' === $tab ? array( 'trend', 'queries', 'pages' ) : array_merge( array( 'trend' ), Reports::GROUPS[ $tab ] ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$write( Dashboard::headers( $key, 'search' === $tab ) );
				foreach ( $data[ $key ] as $row ) {
					$write( $row );
				}
			}
		}
		exit;
	}


	/**
	 * Build a compact HTML report for mail or preview.
	 *
	 * @param array $cfg Site settings.
	 * @param array $dates Calendar dates.
	 * @param array $data Normalised results.
	 */
	private static function html( array $cfg, array $dates, array $data ): string {
		$html = '<div style="max-width:600px;margin:auto;padding:18px;font:16px/1.6 Arial,sans-serif;color:#192c38;background:white;border-top:5px solid ' . esc_attr( $cfg['accent'] ) . '">';
		if ( $cfg['logo'] ) {
			$html .= '<img alt="" width="110" src="' . esc_url( $cfg['logo'] ) . '">';}
		$html .= '<h2>' . esc_html( $cfg['title'] ) . '</h2><p>' . esc_html( get_bloginfo( 'name' ) . ' · ' . $dates[0] . ' – ' . $dates[1] ) . '</p>';
		if ( isset( $data['demo'] ) ) {
			$html .= '<strong>Simulated report · Demo data</strong>';}
		foreach ( $cfg['sections'] as $id ) {
			if ( 'summary' === $id ) {
				$now    = Reports::totals( $data, $cfg );
				$then   = Reports::totals( $data, $cfg, 'previous' );
				$change = $then[0] ? sprintf( ' (%+.1f%% compared with the previous period)', 100 * ( $now[0] / $then[0] - 1 ) ) : '';
				$html  .= '<p>' . esc_html( $now[0] . ' visitors' . $change . ' generated ' . $now[1] . ' views across ' . $now[2] . ' sessions.' ) . '</p>';
			} elseif ( 'search' === $id ) {
				if ( ! $cfg['site'] && ! isset( $data['demo'] ) ) {
					continue;
				}
				try {
					$s     = Reports::get( $cfg, $dates, 'search' );
					$html .= '<p>' . ( ! empty( $s['summary'] ) && ! isset( $s['stale'] ) ? esc_html( $s['summary'][0][1] . ' Google Search clicks from ' . $s['summary'][0][2] . ' impressions.' ) : 'Search data unavailable.' ) . '</p>';
				} catch ( \RuntimeException $e ) {
					$html .= '<p>Search data unavailable.</p>';}
			} else {
				$html .= '<h3>' . esc_html( Settings::SECTIONS[ $id ] ) . '</h3>';
				if ( 'events' === $id ) {
					$html .= '<p>' . esc_html( array_sum( array_column( $data['events'], 1 ) ) . ' configured events including clicks. Accepted enquiries: ' . ( $cfg['events']['enquiry'] ? Reports::totals( $data, $cfg )[3] : 'not mapped' ) ) . '</p>';
				}
				foreach ( array_slice( $data[ $id ], 0, 5 ) as [$name, $value] ) {
					$html .= '<div>' . esc_html( $name . ' · ' . $value ) . '</div>';
				}
			}
		}
		return $html . '<p>Consent choices and blockers can affect these figures.</p>' . esc_html( $cfg['agency'] ) . '</div>';
	}


	/**
	 * Show the report and authorised delivery controls.
	 *
	 * @param array $cfg Site settings.
	 * @param array $dates Calendar dates.
	 * @param array $data Normalised results.
	 */
	public static function preview( array $cfg, array $dates, array $data ): void {
		echo '<h2>Report preview</h2>' . wp_kses_post( self::html( $cfg, $dates, $data ) );
		if ( current_user_can( 'manage_options' ) && 'live' === $cfg['mode'] && $cfg['recipients'] && ! isset( $data['stale'] ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wi_send">';
			wp_nonce_field( 'wi_send' );
			echo '<input type="hidden" name="from" value="' . esc_attr( $dates[0] ) . '"><input type="hidden" name="to" value="' . esc_attr( $dates[1] ) . '"><button class="button">Send to configured recipients</button></form>';
		}
	}


	/**
	 * Hand each recipient a separate email using live results.
	 *
	 * @param array $cfg Site settings.
	 * @param array $dates Calendar dates.
	 * @throws \RuntimeException Report delivery fails or is disabled.
	 */
	private static function deliver( array $cfg, array $dates ): void {
		if ( 'live' !== $cfg['mode'] || ! $cfg['recipients'] ) {
			throw new \RuntimeException( 'Live reporting and recipients are required.' );
		}
		$data = Reports::get( $cfg, $dates, 'reports' );
		if ( isset( $data['stale'] ) ) {
			throw new \RuntimeException( 'Refresh the report before sending.' );
		}
		$html = self::html( $cfg, $dates, $data );
		foreach ( array_unique( array_map( 'trim', explode( ',', $cfg['recipients'] ) ) ) as $email ) {
			if ( ! is_email( $email ) || ! wp_mail( $email, $cfg['title'] . ' · ' . $dates[0] . ' – ' . $dates[1], $html, array( 'Content-Type: text/html; charset=UTF-8' ) ) ) {
				throw new \RuntimeException( 'Delivery incomplete. Check mail settings before retrying.' );
			}
		}
	}


	/**
	 * Handle an administrator-initiated send.
	 */
	public static function send(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		check_admin_referer( 'wi_send' );
		$cfg = Settings::read();
		try {
			$dates = Reports::dates( $cfg['timezone'], 'custom', sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) ) );
			self::deliver( $cfg, $dates );
			$msg = 'Report accepted by the mail handler.';
		} catch ( \RuntimeException $e ) {
			$msg = $e->getMessage();}
		Settings::back( 'reports', $msg );
	}


	/**
	 * Warm the default report and handle scheduled delivery.
	 */
	public static function scheduled(): void {
		$cfg = Settings::read();
		if ( 'live' !== $cfg['mode'] ) {
			return;
		}
		$now = new \DateTimeImmutable( 'now', new \DateTimeZone( $cfg['timezone'] ) );
		try {
			Reports::get( $cfg, Reports::dates( $cfg['timezone'], '30' ), 'overview' );
			$monthly = 'monthly' === $cfg['frequency'];
			if ( 'off' === $cfg['frequency'] || 1 !== (int) $now->format( $monthly ? 'j' : 'N' ) ) {
				return;
			}
			$dates = Reports::dates( $cfg['timezone'], $monthly ? 'last' : '7' );
			$key   = 'wi_sent_' . $dates[0] . '_' . $dates[1];
			if ( ! get_transient( $key ) ) {
				set_transient( $key, 1, 2 * DAY_IN_SECONDS );
				self::deliver( $cfg, $dates );
				update_option( 'wi_delivery', 'Last report accepted by mail handler on ' . $now->format( 'Y-m-d' ), false );
			}
		} catch ( \RuntimeException $e ) {
			update_option( 'wi_delivery', 'Background task failed on ' . $now->format( 'Y-m-d' ) . ' — ' . $e->getMessage(), false );}
	}
}
