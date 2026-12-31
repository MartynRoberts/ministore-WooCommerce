<?php
/**
 * Native event editor.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

add_action(
	'add_meta_boxes_sme_event',
	static function () {
		add_meta_box( 'sme-event', __( 'Event details', 'sme-core' ), __NAMESPACE__ . '\event_form', 'sme_event', 'normal', 'high' );
	}
);

/**
 * Render the complete definition in one revision.
 *
 * @param \WP_Post $post Current event.
 */
function event_form( \WP_Post $post ): void {
	global $wp_locale;
	$data = get_post_meta( $post->ID, EVENT_META, true );
	wp_nonce_field( 'event-' . $post->ID, 'sme_event_nonce' );
	?>
	<p><?php echo esc_html( wp_timezone_string() ); ?> &middot; <?php esc_html_e( 'An earlier finish means the next day. Leave the finish blank to list until midnight.', 'sme-core' ); ?></p>
	<?php
	foreach ( array(
		'date'        => array( __( 'First date', 'sme-core' ), 'date' ),
		'start'       => array( __( 'Start time', 'sme-core' ), 'time' ),
		'end'         => array( __( 'Finish time', 'sme-core' ), 'time' ),
		'until'       => array( __( 'Repeat through (inclusive)', 'sme-core' ), 'date' ),
		'repeat'      => array(
			__( 'Repeat', 'sme-core' ),
			array(
				'once'        => __( 'Once', 'sme-core' ),
				'weekly'      => __( 'Weekly', 'sme-core' ),
				'fortnightly' => __( 'Every two weeks', 'sme-core' ),
				'weekdays'    => __( 'Selected weekdays', 'sme-core' ),
			),
		),
		'location'    => array( __( 'Location', 'sme-core' ), event_locations() ),
		'host'        => array( __( 'Host', 'sme-core' ), 'text', 120 ),
		'description' => array( __( 'Description', 'sme-core' ), 'textarea', 2000 ),
		'admission'   => array( __( 'Admission', 'sme-core' ), 'text', 160 ),
		'tickets'     => array( __( 'Ticket information', 'sme-core' ), 'text', 300 ),
		'url'         => array( __( 'Booking link (HTTPS)', 'sme-core' ), 'url', 500 ),
		'featured'    => array( __( 'Featured event', 'sme-core' ), 'checkbox' ),
		'cancelled'   => array( __( 'Cancel the entire event', 'sme-core' ), 'checkbox' ),
		'exceptions'  => array( __( 'Changes to individual dates', 'sme-core' ), 'textarea', 2000 ),
	) as $key => $field ) {
		list( $label, $type ) = $field;
		$value                = $data[ $key ] ?? '';
		$name                 = 'event[' . $key . ']';
		?>
		<p><label><?php echo esc_html( $label ); ?>
		<?php if ( is_array( $type ) ) : ?>
			<select name="<?php echo esc_attr( $name ); ?>">
			<?php if ( $value && ! isset( $type[ $value ] ) ) : ?>
				<option value="" selected><?php esc_html_e( 'Choose a replacement', 'sme-core' ); ?></option>
			<?php endif; ?>
			<?php foreach ( $type as $id => $text ) : ?>
				<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $value, $id ); ?>><?php echo esc_html( $text ); ?></option>
			<?php endforeach; ?>
			</select>
		<?php elseif ( 'checkbox' === $type ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $value, '1' ); ?>>
		<?php elseif ( 'textarea' === $type ) : ?>
			<textarea class="widefat" rows="4" maxlength="2000" name="<?php echo esc_attr( $name ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
		<?php else : ?>
			<input type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" maxlength="<?php echo esc_attr( $field[2] ?? 10 ); ?>" <?php echo in_array( $key, array( 'date', 'start' ), true ) ? 'required' : ''; ?>>
		<?php endif; ?>
		</label></p>
		<?php if ( 'repeat' === $key ) : ?>
			<fieldset><legend><?php esc_html_e( 'For selected weekdays only', 'sme-core' ); ?></legend>
			<?php foreach ( range( 1, 7 ) as $day ) : ?>
				<label><input type="checkbox" name="event[days][]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( (string) $day, $data['days'] ?? array(), true ) ); ?>><?php echo esc_html( $wp_locale->get_weekday( $day % 7 ) ); ?></label>
			<?php endforeach; ?>
			</fieldset>
			<?php
		endif;
	}
	?>
	<p><?php esc_html_e( 'Up to 50 lines. Start with the original date. To cancel use 2027-04-07 cancel. To move use 2027-04-14 2027-04-15 19:30 22:00 (finish optional).', 'sme-core' ); ?></p>
	<?php
}

add_filter(
	'wp_insert_post_data',
	static function ( $post, $args ) {
		if ( 'sme_event' !== $post['post_type'] || ! isset( $_POST['event'] ) || wp_doing_ajax() ) {
			return $post;
		}
		$id = (int) ( $args['ID'] ?? 0 );
		check_admin_referer( 'event-' . $id, 'sme_event_nonce' );
		if ( ! current_user_can( 'edit_pages' ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Access denied.', 'sme-core' ), '', 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Complete field validation in event_parse.
		$data = is_array( $_POST['event'] ) ? event_parse( wp_unslash( $_POST['event'] ) ) : null;
		if ( ! $data ) {
			wp_die( esc_html__( 'Event not saved. Check dates, distinct start and finish times, weekday selection, location and HTTPS link. Use each original occurrence once and avoid conflicting times.', 'sme-core' ), '', array( 'back_link' => true ) );
		}
		add_action(
			'save_post_sme_event',
			static function ( $saved ) use ( $id, $data ) {
				if ( $saved === $id ) {
					update_post_meta( $id, EVENT_META, wp_slash( $data ) );
				}
			}
		);
		return $post;
	},
	10,
	2
);
