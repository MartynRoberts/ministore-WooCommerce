<?php
/**
 * Administrator-only configuration.
 *
 * @package WebsiteInsights
 */

namespace WebsiteInsights;

defined( 'ABSPATH' ) || exit;

/** Site configuration and onboarding. */
final class Settings {
	public const FORMS    = array(
		'cf7'       => 'Contact Form 7',
		'wp'        => 'WPForms AJAX',
		'gravity'   => 'Gravity Forms AJAX confirmation',
		'fluent'    => 'Fluent Forms AJAX',
		'elementor' => 'Elementor Pro AJAX',
	);
	public const NAMES    = array(
		'enquiry'  => 'Accepted enquiry',
		'phone'    => 'Telephone click',
		'email'    => 'Email click',
		'whatsapp' => 'WhatsApp click',
		'booking'  => 'Completed booking',
		'reserve'  => 'Booking click',
		'route'    => 'Directions click',
		'menu'     => 'Menu view',
		'download' => 'Menu download click',
		'event'    => 'Event detail view',
		'ticket'   => 'Ticket click',
		'quote'    => 'Quote request',
		'custom'   => 'Custom event',
	);
	public const SECTIONS = array(
		'summary' => 'Headline metrics',
		'events'  => 'Conversions',
		'pages'   => 'Pages',
		'sources' => 'Sources',
		'search'  => 'Google Search',
	);
	public const LABELS   = array(
		'property'   => 'Numeric GA4 property ID',
		'timezone'   => 'GA4 time zone (e.g. Europe/London)',
		'site'       => 'Search Console property (URL or sc-domain:example.org)',
		'hours'      => 'Cache hours (1–24)',
		'title'      => 'Dashboard name',
		'logo'       => 'Local logo URL',
		'accent'     => 'Email report accent colour',
		'agency'     => 'Agency',
		'support'    => 'Support URL',
		'contact'    => 'Support email',
		'recipients' => 'Report recipients, separated by commas',
	);

	/** Whether the local reporting fixture is installed. */
	private static function has_demo(): bool {
		return 'local' === wp_get_environment_type() && class_exists( Demo::class, false );
	}

	/**
	 * Merge saved site preferences with installation defaults.
	 */
	public static function read(): array {
		$defaults = array(
			'title'      => 'Website Insights',
			'roles'      => array(),
			'mode'       => 'off',
			'property'   => '',
			'site'       => '',
			'timezone'   => wp_timezone_string(),
			'events'     => array(
				'enquiry'  => 'enquiry_success',
				'phone'    => 'phone_click',
				'email'    => 'email_click',
				'whatsapp' => '',
				'booking'  => '',
				'reserve'  => 'booking_click',
				'route'    => 'directions_click',
				'menu'     => 'menu_view',
				'download' => 'menu_download',
				'event'    => 'event_view',
				'ticket'   => 'ticket_click',
				'quote'    => '',
				'custom'   => '',
			),
			'hours'      => 12,
			'track'      => false,
			'forms'      => array(),
			'accent'     => '#075e58',
			'agency'     => '',
			'contact'    => '',
			'logo'       => '',
			'support'    => '',
			'frequency'  => 'off',
			'recipients' => '',
			'sections'   => array_keys( self::SECTIONS ),
			'generation' => 'first',
		);
		$config   = get_option( 'wi_config', array() ) + apply_filters( 'wi_defaults', $defaults );
		// Leave new events off on configured installations until explicitly selected.
		$config['events'] += array_fill_keys( array_keys( self::NAMES ), '' );
		if ( 'demo' === $config['mode'] && ! self::has_demo() ) {
			$config['mode'] = 'off';
		}
		return $config;
	}


	/**
	 * Render a labelled configuration field.
	 *
	 * @param string $id Field identifier.
	 * @param array  $cfg Site settings.
	 */
	public static function field( string $id, array $cfg ): void {
		$type = match ( $id ) {
			'hours'=>'number', 'accent'=>'color', 'support', 'logo'=>'url', 'contact'=>'email', default=>'text'};
		echo '<label>' . esc_html( self::LABELS[ $id ] ) . '<input name="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" maxlength="300" value="' . esc_attr( $cfg[ $id ] ) . '"></label>';
	}

	/**
	 * Render allowlisted checkboxes.
	 *
	 * @param string $name Input name.
	 * @param array  $options Available choices.
	 * @param array  $selected Selected values.
	 */
	public static function choices( string $name, array $options, array $selected ): void {
		foreach ( $options as $id => $label ) {
			echo '<label class="wi-check"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $id ) . '" ' . checked( in_array( $id, $selected, true ), true, false ) . '> ' . esc_html( translate_user_role( $label ) ) . '</label>';
		}
	}

	/**
	 * Render the administrator setup steps.
	 *
	 * @param array $cfg Site settings.
	 */
	public static function screen( array $cfg ): void {
		?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="wi-settings">
		<input type="hidden" name="action" value="wi_save">
		<?php wp_nonce_field( 'wi_save' ); ?>
		<section><h2>1 · Welcome</h2><p>Connect an existing property. This plugin installs no Google tag. Use a separate service account per site and grant viewer access only.</p>
		<h2>2 · Connect Google Analytics</h2>
		<p>Set WEBSITE_INSIGHTS_SERVICE_ACCOUNT in the hosting environment. Enable the Analytics Data API. Never paste a private key here.</p>
		<label>Data source<select name="mode">
		<?php
		foreach ( array(
			'off'  => 'Disconnect',
			'live' => 'Google APIs',
			'demo' => 'Simulated data (non-production only)',
		) as $key => $label ) {
			if ( 'demo' === $key && ! self::has_demo() ) {
				continue;
			}
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $cfg['mode'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		?>
		</select></label>
		<h2>3 · Choose your property</h2>
		<?php
		foreach ( array( 'property', 'timezone', 'hours' ) as $field ) {
			self::field( $field, $cfg );
		}
		?>
		<h2>4 · Search Console</h2><p>Optional. Enable the Search Console API and grant restricted access to the same account.</p>
		<?php self::field( 'site', $cfg ); ?></section>
		<section><h2>5 · Map conversions</h2>
		<p>Use existing GA4 event names. Empty fields disable reporting for that event. Map each name only once.</p>
		<?php foreach ( self::NAMES as $id => $label ) { ?>
		<label><?php echo esc_html( $label ); ?><input type="text" name="<?php echo esc_attr( 'event_' . $id ); ?>" maxlength="40" value="<?php echo esc_attr( $cfg['events'][ $id ] ); ?>"></label>
		<?php } ?>
		<label class="wi-check"><input type="checkbox" name="track" value="1" <?php checked( $cfg['track'] ); ?>> Send mapped views, clicks and selected form successes via an existing Google tag</label>
		<p>Requires a consent bridge. Leave off if your tag manager already tracks these events. Completed booking, quote and custom events are report-only.</p>
		<?php self::choices( 'forms', self::FORMS, $cfg['forms'] ); ?>
		<h2>Report access</h2><p>Administrators always have access. Selected roles can read and export reports.</p>
		<?php self::choices( 'roles', array_diff_key( wp_roles()->get_names(), array( 'administrator' => 1 ) ), $cfg['roles'] ); ?></section>
		<section><h2>6 · Branding and reports</h2>
		<?php
		foreach ( array( 'title', 'logo', 'accent', 'agency', 'support', 'contact', 'recipients' ) as $field ) {
			self::field( $field, $cfg );
		}
		?>
		<label>Email schedule<select name="frequency">
		<?php
		foreach ( array(
			'off'     => 'Disabled',
			'monthly' => 'Previous month',
			'weekly'  => 'Previous seven days on Monday',
		) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $cfg['frequency'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		?>
		</select></label>
		<?php self::choices( 'sections', self::SECTIONS, $cfg['sections'] ); ?>
		<p><?php echo esc_html( get_option( 'wi_delivery', 'No background delivery recorded.' ) ); ?></p>
		<h2>7 · Test integrations</h2><p>Save, then test the configured Google connections with a fresh read. Disconnecting stops tracking and delivery. Revoke access in Google to retire a key.</p>
		<button class="button button-primary">Save settings</button> <button class="button" name="test" value="1">Save and test</button>
		<h2>8 · View dashboard</h2><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . SLUG ) ); ?>">Open overview</a></section>
		</form>
		<?php
	}


	/**
	 * Validate settings and optionally test both connections.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', 403 );
		}
		check_admin_referer( 'wi_save' );
		$input = wp_unslash( $_POST );
		$get   = static fn( $id )=>isset( $input[ $id ] ) && is_string( $input[ $id ] ) ? sanitize_text_field( substr( $input[ $id ], 0, 300 ) ) : '';
		$cfg   = self::read();
		foreach ( array_keys( self::LABELS ) as $id ) {
			$cfg[ $id ] = $get( $id );
		}
		$cfg['mode']      = $get( 'mode' );
		$cfg['hours']     = max( 1, min( 24, (int) $cfg['hours'] ) );
		$cfg['frequency'] = $get( 'frequency' );
		$cfg['track']     = '1' === $get( 'track' );
		$cfg['accent']    = sanitize_hex_color( $cfg['accent'] ) ? $cfg['accent'] : '#075e58';
		$cfg['title']     = $cfg['title'] ? $cfg['title'] : 'Website Insights';
		foreach ( array(
			'forms'    => self::FORMS,
			'roles'    => wp_roles()->get_names(),
			'sections' => self::SECTIONS,
		) as $key => $list ) {
			$cfg[ $key ] = array_values( array_intersect( array_keys( $list ), array_filter( (array) ( $input[ $key ] ?? array() ), 'is_string' ) ) );
		}
		foreach ( self::NAMES as $id => $label ) {
			$name = $get( 'event_' . $id );
			if ( $name && ! preg_match( '/^[A-Za-z]\w{0,39}$/D', $name ) ) {
				wp_die( 'Invalid event name.' );
			}
			$cfg['events'][ $id ] = $name;
		}
		$events = array_filter( $cfg['events'] );
		if ( 'booking_click' === $cfg['events']['booking'] || count( $events ) !== count( array_unique( $events ) ) ) {
			wp_die( 'Choose distinct events.' );
		}
		if ( ! in_array( $cfg['mode'], array( 'live', 'off', 'demo' ), true ) || ( 'demo' === $cfg['mode'] && ! self::has_demo() ) || ( 'live' === $cfg['mode'] && ! preg_match( '/^\d{1,20}$/D', $cfg['property'] ) ) ) {
			wp_die( 'Choose a permitted mode and enter a numeric property ID for live reporting.' );
		}
		if ( ! in_array( $cfg['timezone'], timezone_identifiers_list( \DateTimeZone::ALL_WITH_BC ), true ) && ! preg_match( '/^[+-](?:0\d|1[0-4]):[0-5]\d$/D', $cfg['timezone'] ) ) {
			wp_die( 'Choose a valid time zone.' );
		}
		if ( $cfg['site'] && ! preg_match( '~^(sc-domain:[a-z0-9.-]+|https?://[a-z0-9.-]+/[^?#\s]*)$~iD', $cfg['site'] ) ) {
			wp_die( 'Check the Search Console property.' );
		}
		foreach ( array( 'logo', 'support' ) as $id ) {
			if ( $cfg[ $id ] && ( ! wp_http_validate_url( $cfg[ $id ] ) || ( 'logo' === $id && wp_parse_url( $cfg[ $id ], PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ) {
				wp_die( 'Use a valid support link and a same-site logo.' );
			}
		}
		foreach ( array_filter( array_merge( array( $cfg['contact'] ), explode( ',', $cfg['recipients'] ) ) ) as $address ) {
			if ( ! is_email( trim( $address ) ) ) {
				wp_die( 'Check the email addresses.' );
			}
		}
		if ( 'live' !== $cfg['mode'] ) {
			$cfg['frequency'] = 'off';
			$cfg['track']     = false;
		}
		if ( ! $cfg['sections'] || ! in_array( $cfg['frequency'], array( 'off', 'weekly', 'monthly' ), true ) || ( 'off' !== $cfg['frequency'] && ( ! $cfg['recipients'] || 'live' !== $cfg['mode'] ) ) ) {
			wp_die( 'Choose report sections. Scheduling requires live data and a recipient.' );
		}
		$old = self::read();
		if ( array_intersect_key( $old, array_flip( array( 'mode', 'property', 'site', 'timezone', 'events' ) ) ) !== array_intersect_key( $cfg, array_flip( array( 'mode', 'property', 'site', 'timezone', 'events' ) ) ) ) {
			$cfg['generation'] = wp_generate_uuid4();
		}
		update_option( 'wi_config', $cfg, false );
		$msg = 'Settings saved.';
		if ( $get( 'test' ) && 'live' === $cfg['mode'] ) {
			foreach ( $cfg['site'] ? array( 'overview', 'search' ) : array( 'overview' ) as $tab ) {
				try {
					Reports::get( $cfg, Reports::dates( $cfg['timezone'], '30' ), $tab, true );
					$msg .= ' ' . $tab . ' connected.';
				} catch ( \RuntimeException $e ) {
					$msg .= ' ' . $tab . ' — ' . $e->getMessage(); }
			}
		}
		self::back( 'settings', $msg );
	}


	/**
	 * Return to the admin page with a private, temporary notice.
	 *
	 * @param string $tab Report section.
	 * @param string $msg Status text.
	 */
	public static function back( string $tab, string $msg ): void {
		set_transient( 'wi_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . SLUG . '&tab=' . $tab ) );
		exit;
	}
}
