<?php
/**
 * Administrator-owned reservation policy.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		$hook = add_options_page( __( 'Reservations', 'sme-core' ), __( 'Reservations', 'sme-core' ), 'manage_options', 'sme-reservations', __NAMESPACE__ . '\reservation_screen' );
		add_action( 'load-' . $hook, __NAMESPACE__ . '\save_reservations' );
	}
);

/** Validate before replacing the complete option. */
function save_reservations(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'sme-core' ) );
	}
	$data = public_business();
	if ( isset( $_POST['policy'] ) ) {
		check_admin_referer( RESERVATIONS );
		$rules = wp_unslash( $_POST['policy'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict field validation before saving.
		if ( is_array( $rules ) ) {
			foreach ( array_keys( WINDOW_LIMITS ) as $key ) {
				if ( is_string( $rules[ $key ] ?? null ) && preg_match( '/^[0-9]{1,5}$/D', $rules[ $key ] ) ) {
					$rules[ $key ] = (int) $rules[ $key ];
				}
			}
		}
		if ( valid_reservations( $rules, $data ) ) {
			update_option( RESERVATIONS, $rules, false );
			add_settings_error( RESERVATIONS, 'saved', __( 'Reservations saved.', 'sme-core' ), 'success' );
		} else {
			add_settings_error( RESERVATIONS, 'invalid', __( 'No changes saved. Check the public HTTPS booking page URL, schedule and party limits.', 'sme-core' ) );
		}
	}
}

/** Show the saved policy and feedback only on this settings screen. */
function reservation_screen(): void {
	$data     = public_business();
	$rules    = reservation_settings();
	$modes    = array(
		'disabled' => __( 'Disabled', 'sme-core' ),
		'phone'    => __( 'Telephone', 'sme-core' ),
		'enquiry'  => __( 'Booking enquiry', 'sme-core' ),
		'external' => __( 'External link', 'sme-core' ),
	);
	$labels   = array(
		'minimum'  => __( 'Minimum guests', 'sme-core' ),
		'maximum'  => __( 'Maximum guests', 'sme-core' ),
		'interval' => __( 'Interval in minutes', 'sme-core' ),
		'notice'   => __( 'Minimum notice in minutes', 'sme-core' ),
		'days'     => __( 'Days ahead, inclusive', 'sme-core' ),
	);
	$services = array( 'primary' => __( 'Opening hours', 'sme-core' ) ) + array_column( $data['calendar']['services'] ?? array(), 'label', 'id' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Reservations', 'sme-core' ); ?></h1>
		<form method="post">
			<?php wp_nonce_field( RESERVATIONS ); ?>
			<h2><?php esc_html_e( 'Online bookings', 'sme-core' ); ?></h2>
			<label for="reservation-mode"><?php esc_html_e( 'Reservation mode', 'sme-core' ); ?></label>
			<select id="reservation-mode" name="policy[mode]" aria-describedby="booking-help">
				<?php foreach ( $modes as $id => $label ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $rules['mode'], $id ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<p id="booking-help"><?php esc_html_e( 'Starter can direct visitors to your booking provider. Choose External link and enter your provider’s booking page URL. Your provider manages availability, reservations and confirmations. Starter doesn’t take bookings or sync availability. A booking enquiry still needs confirmation from your team.', 'sme-core' ); ?></p>
			<p><label><?php esc_html_e( 'Booking page URL', 'sme-core' ); ?>
				<input type="url" class="regular-text" name="policy[url]" maxlength="300" placeholder="https://" value="<?php echo esc_attr( $rules['url'] ); ?>">
			</label></p>
			<?php if ( 'disabled' !== $rules['mode'] && ! reservation_link( $data ) ) : ?>
				<p><?php esc_html_e( 'Booking links are hidden. Check your public phone, contact page with active enquiry form, booking URL and service schedule.', 'sme-core' ); ?></p>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Service times', 'sme-core' ); ?></h2>
			<p><?php esc_html_e( 'These rules describe permitted starts only. They cannot limit a provider’s calendar or guarantee a table.', 'sme-core' ); ?></p>
			<label><?php esc_html_e( 'Schedule', 'sme-core' ); ?>
				<select name="policy[service]" required>
					<option value=""><?php esc_html_e( 'Choose schedule', 'sme-core' ); ?></option>
					<?php foreach ( $services as $id => $label ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $rules['service'], $id ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php foreach ( WINDOW_LIMITS as $key => [$low, $high] ) : ?>
				<p><label><?php echo esc_html( $labels[ $key ] ); ?>
					<input type="number" required name="policy[<?php echo esc_attr( $key ); ?>]" min="<?php echo (int) $low; ?>" max="<?php echo (int) $high; ?>" value="<?php echo (int) $rules[ $key ]; ?>">
				</label></p>
			<?php endforeach; ?>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
