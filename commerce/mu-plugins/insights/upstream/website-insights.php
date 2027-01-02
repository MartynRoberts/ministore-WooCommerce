<?php
/**
 * Plugin Name: Website Insights
 * Description: Read-only Google Analytics and Search Console reporting.
 * Version: 0.2.0-dev
 * Requires PHP: 8.2
 * Requires at least: 6.6
 * License: GPL-2.0-or-later
 * Text Domain: website-insights
 *
 * @package WebsiteInsights
 */

namespace WebsiteInsights;

defined( 'ABSPATH' ) || exit;

const CAP  = 'view_website_insights';
const SLUG = 'website-insights';
const FILE = __FILE__;
foreach ( array( 'google', 'reports', 'settings', 'delivery', 'dashboard' ) as $component ) {
	require_once __DIR__ . '/class-' . $component . '.php';
}

if ( defined( 'MINISTORE_INSIGHTS' ) ) { return; }

add_filter(
	'user_has_cap',
	static function ( $caps, $required, $args, $user ) {
		if ( in_array( CAP, $required, true ) ) {
			$cfg = Settings::read();
			if ( ! empty( $caps['manage_options'] ) || array_intersect( $cfg['roles'], $user->roles ) ) {
				$caps[ CAP ] = true;
			}
		}
		return $caps;
	},
	10,
	4
);

add_action(
	'sme_overview_insights',
	static function () {
		if ( ! current_user_can( CAP ) ) {
			return;}
		$cfg = Settings::read();
		if ( 'off' === $cfg['mode'] ) {
			return;}
		$dates = Reports::dates( $cfg['timezone'], '30' );
		$url   = admin_url( 'admin.php?page=' . SLUG );
		?>
		<section class="sme-card sme-performance">
			<div class="sme-row">
				<h2><?php echo esc_html( $cfg['title'] ); ?></h2>
				<a href="<?php echo esc_url( $url ); ?>">View full report <span aria-hidden="true">→</span></a>
			</div>
			<?php
			try {
				$data     = Reports::get( $cfg, $dates, 'overview' );
				$values   = Reports::totals( $data, $cfg );
				$previous = Reports::totals( $data, $cfg, 'previous' );
				?>
				<div class="sme-period">
					<?php if ( isset( $data['demo'] ) ) : ?>
						<span>Demo data</span>
					<?php endif; ?>
					Last 30 completed days · vs previous 30 days
				</div>
				<?php if ( isset( $data['stale'] ) ) : ?>
					<p role="status">Saved results · Refresh pending</p>
				<?php endif; ?>
				<div class="sme-stats">
					<?php
					foreach ( array( 0, 1, 3 ) as $i ) :
						$change = $previous[ $i ] && null !== $values[ $i ] ? round( 100 * ( $values[ $i ] / $previous[ $i ] - 1 ), 1 ) : null;
						?>
						<div>
							<small><?php echo esc_html( Dashboard::METRICS[ $i ] ); ?></small>
							<b><?php echo esc_html( Dashboard::value( $values[ $i ], $i ) ); ?></b>
							<?php if ( null !== $change ) : ?>
								<span class="<?php echo $change < 0 ? 'sme-loss' : 'sme-gain'; ?>"><?php echo esc_html( ( $change > 0 ? '+' : '' ) . number_format_i18n( $change, 1 ) . '%' ); ?></span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
				<?php if ( ! empty( $data['trend'] ) ) : ?>
					<?php Dashboard::trend( $data['trend'] ); ?>
				<?php else : ?>
					<p>No daily activity recorded.</p>
				<?php endif; ?>
				<div class="sme-secondary">
					<?php foreach ( array( 4, 5, 6 ) as $i ) : ?>
						<a href="<?php echo esc_url( $url . '&tab=conversions' ); ?>"><small><?php echo esc_html( Dashboard::METRICS[ $i ] ); ?></small><b><?php echo esc_html( Dashboard::value( $values[ $i ], $i ) ); ?></b></a>
					<?php endforeach; ?>
				</div>
				<?php
			} catch ( \RuntimeException $e ) {
				echo '<p>' . esc_html( $e->getMessage() ) . '</p>';
			}
			?>
		</section>
		<?php
	}
);

add_action(
	'admin_menu',
	static function () {
		$title = Settings::read()['title'];
		$hook  = add_menu_page( $title, $title, CAP, SLUG, array( Dashboard::class, 'page' ), 'dashicons-chart-area', 3 );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( Dashboard::class, 'load' ) );
		}
	}
);
add_action( 'admin_post_wi_save', array( Settings::class, 'save' ) );
add_action( 'admin_post_wi_export', array( Delivery::class, 'csv' ) );
add_action( 'admin_post_wi_send', array( Delivery::class, 'send' ) );
add_action( 'wi_refresh', array( Delivery::class, 'scheduled' ) );
register_activation_hook(
	FILE,
	static function () {
		if ( ! wp_next_scheduled( 'wi_refresh' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'wi_refresh' );
		}
	}
);
register_deactivation_hook(
	FILE,
	static function () {
		wp_clear_scheduled_hook( 'wi_refresh' );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function () {
		$cfg = Settings::read();
		if ( 'live' !== $cfg['mode'] || ! $cfg['property'] || ! $cfg['track'] || is_user_logged_in() ) {
			return;
		}
		$events = array_intersect_key( array_filter( $cfg['events'] ), array_flip( array( 'enquiry', 'phone', 'email', 'whatsapp', 'reserve', 'route', 'menu', 'download', 'event', 'ticket' ) ) );
		if ( ! $events ) {
			return;
		}
		wp_enqueue_script( 'wi-events', plugins_url( 'events.js', FILE ), array(), '0.3.0', true );
		wp_add_inline_script(
			'wi-events',
			'window.wiEvents = ' . wp_json_encode(
				array(
					'names' => $events,
					'forms' => $cfg['forms'],
				)
			) . ';',
			'before'
		);
	}
);
