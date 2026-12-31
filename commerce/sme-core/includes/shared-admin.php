<?php
/**
 * Native manager forms and expiry reminders.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/**
 * Add a single panel below the name or question.
 *
 * @param \WP_Post $item Current record.
 */
function shared_box( \WP_Post $item ): void {
	add_meta_box( 'sme-shared', __( 'Publication details', 'sme-core' ), __NAMESPACE__ . '\shared_form', $item->post_type, 'normal', 'high' );
}

add_filter(
	'enter_title_here',
	static fn( $hint, $item ) => match ( $item->post_type ) {
		'sme_testimonial' => __( 'Display name', 'sme-core' ),
		'sme_accreditation' => __( 'Accreditation name', 'sme-core' ),
		'sme_faq' => __( 'Question', 'sme-core' ),
		default => $hint,
	},
	10,
	2
);

/**
 * Render a private editor panel. Preserve dormant associations on edit.
 *
 * @param \WP_Post $item Current record.
 */
function shared_form( \WP_Post $item ): void {
	wp_nonce_field( 'shared-' . $item->ID, 'sme_shared_nonce' );
	$data = get_post_meta( $item->ID, SHARED_META, true );
	foreach ( shared_fields( $item->post_type ) as $key => [ $label, $type, $length ] ) {
		$value = $data[ $key ] ?? ( in_array( $type, array( 'number', 'checkbox', 'select' ), true ) ? '0' : '' );
		$name  = 'shared[' . $key . ']';
		?>
		<p><label for="shared-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
		<?php if ( 'textarea' === $type ) : ?>
			<textarea class="widefat" rows="4" id="shared-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name ); ?>" maxlength="<?php echo esc_attr( $length ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
		<?php elseif ( 'select' === $type ) : ?>
			<select id="shared-related" name="shared[related]">
				<option value="0"><?php esc_html_e( 'None', 'sme-core' ); ?></option>
				<?php if ( $value && ! shared_related( (int) $value ) ) : ?>
					<option selected value="<?php echo esc_attr( $value ); ?>"><?php esc_html_e( 'Keep unavailable record', 'sme-core' ); ?></option>
				<?php endif; ?>
				<?php foreach ( array( 'sme_service', 'sme_project' ) as $target ) : ?>
					<?php
					if ( ! post_type_exists( $target ) ) {
						continue;
					}
					foreach ( shared_posts( $target ) as $entry ) :
						?>
						<option value="<?php echo esc_attr( $entry->ID ); ?>" <?php selected( $value, $entry->ID ); ?>><?php echo esc_html( get_post_type_object( $target )->labels->singular_name . ' — ' . $entry->post_title ); ?></option>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</select>
		<?php elseif ( 'checkbox' === $type ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
			<input id="shared-<?php echo esc_attr( $key ); ?>" type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $value, '1' ); ?>>
		<?php else : ?>
			<input class="regular-text" id="shared-<?php echo esc_attr( $key ); ?>" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" maxlength="<?php echo esc_attr( $length ); ?>" <?php echo 'number' === $type ? 'min="0" max="9999" required' : ''; ?>>
		<?php endif; ?>
		</p>
		<?php
	}
}

add_filter(
	'wp_insert_post_data',
	static function ( $post, $args ) {
		$type = $post['post_type'];
		if ( ! in_array( $type, array( 'sme_testimonial', 'sme_accreditation', 'sme_faq' ), true ) || ! isset( $_POST['shared'] ) || wp_doing_ajax() ) {
			return $post;
		}
		$id = (int) ( $args['ID'] ?? 0 );
		check_admin_referer( 'shared-' . $id, 'sme_shared_nonce' );
		if ( ! current_user_can( 'edit_pages' ) || ! current_user_can( 'edit_post', $id ) || get_post_type( $id ) !== $type ) {
			wp_die( esc_html__( 'Access denied.', 'sme-core' ), '', 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Complete validation in shared_parse.
		$data    = shared_parse( $type, wp_unslash( $_POST['shared'] ) );
		$related = $data['related'] ?? '0';
		if ( ! $data || ( $related && ! shared_related( (int) $related ) && ( get_post_meta( $id, SHARED_META, true )['related'] ?? '' ) !== $related ) ) {
			wp_die( esc_html__( 'Record not saved. Check the field lengths, order (0–9999), date, related record and HTTPS link.', 'sme-core' ), '', array( 'back_link' => true ) );
		}
		add_action(
			'save_post_' . $type,
			static function ( $saved ) use ( $id, $data ) {
				if ( $saved === $id ) {
					update_post_meta( $id, SHARED_META, wp_slash( $data ) );
				}
			}
		);
		return $post;
	},
	10,
	2
);

add_action(
	'admin_notices',
	static function () {
		if ( ! post_type_exists( 'sme_accreditation' ) || ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		$today = shared_today();
		$soon  = ( new \DateTimeImmutable( $today, wp_timezone() ) )->modify( '+30 days' )->format( 'Y-m-d' );
		foreach ( shared_posts( 'sme_accreditation' ) as $item ) {
			$data = get_post_meta( $item->ID, SHARED_META, true );
			if ( empty( $data['approved'] ) || empty( $data['expiry'] ) || $data['expiry'] > $soon || ! current_user_can( 'edit_post', $item->ID ) ) {
				continue;
			}
			$message = $data['expiry'] < $today ? __( 'Expired and hidden', 'sme-core' ) : __( 'Expiring soon', 'sme-core' );
			printf( '<div class="notice notice-warning"><p>%s · <a href="%s">%s</a> (%s)</p></div>', esc_html( $message ), esc_url( get_edit_post_link( $item ) ), esc_html( $item->post_title ), esc_html( $data['expiry'] ) );
		}
	}
);
