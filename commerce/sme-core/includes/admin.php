<?php
/**
 * Business details settings.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function (): void {
		if ( ! may_edit_business() ) {
			return;
		}
		$capability = current_user_can( 'manage_options' ) ? 'manage_options' : BUSINESS_CAP;
		$page_hook  = add_menu_page(
			__( 'Business details', 'sme-core' ),
			__( 'Business details', 'sme-core' ),
			$capability,
			'sme-business',
			__NAMESPACE__ . '\\business_screen',
			'dashicons-store'
		);
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) use ( $page_hook ): void {
				if ( $hook === $page_hook ) {
					business_assets();
				}
			}
		);
		add_action( 'load-' . $page_hook, __NAMESPACE__ . '\\save_business_on_load' );
	}
);

/**
 * Validate and save settings before WordPress renders the admin header.
 */
function save_business_on_load(): void {
	if ( ! isset( $_POST['sme_save_business'] ) ) {
		return;
	}
	if ( ! may_edit_business() ) {
		wp_die( esc_html__( 'You do not have access to these settings.', 'sme-core' ), '', array( 'response' => 403 ) );
	}
	if ( ! isset( $_POST['sme_nonce'] ) || ! is_string( $_POST['sme_nonce'] ) ) {
		wp_die( esc_html__( 'Reload this page and try saving again.', 'sme-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sme_save_business' . business_option(), 'sme_nonce' );

	// Validate the complete document before writing either option. One JSON field
	// avoids PHP truncating larger schedules at max_input_vars.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed and validated below.
	$payload = isset( $_POST['business_json'] ) && is_string( $_POST['business_json'] ) ? json_decode( wp_unslash( $_POST['business_json'] ), true, 12 ) : null;
	if ( ! is_array( $payload ) || ! isset( $payload['business'] ) || ! is_array( $payload['business'] ) ) {
		wp_send_json_error( array( 'message' => __( 'Could not read these details. Reload and try again.', 'sme-core' ) ) );
	}
	$stored = stored_business();
	$clean  = sanitize_business( $payload['business'] + $stored, $stored );
	if ( is_wp_error( $clean ) ) {
		wp_send_json_error(
			array(
				'message' => $clean->get_error_message(),
				'field'   => $clean->get_error_data(),
			)
		);
	}
	if ( current_user_can( 'manage_options' ) && isset( $payload['form'] ) ) {
		$id = $payload['form'];
		if ( ! is_int( $id ) || $id < 0 || ( $id && ! enquiry_form( $id ) ) ) {
			wp_send_json_error(
				array(
					'field'   => 'form',
					'message' => __( 'Choose an existing contact form.', 'sme-core' ),
				)
			);
		}
		update_option( FORM_OPTION, $id, false );
	}
	update_option( business_option(), $clean );
	wp_send_json_success( stored_business() );
}

/** Load the shared components before screen-specific rules. */
function enqueue_overview_styles(): void {
	$url = plugin_dir_url( __DIR__ );
	wp_enqueue_style( 'sme-admin-ui', $url . 'admin-ui.css', array(), (string) filemtime( dirname( __DIR__ ) . '/admin-ui.css' ) );
	wp_enqueue_style( 'sme-overview', $url . 'overview.css', array( 'sme-admin-ui' ), (string) filemtime( dirname( __DIR__ ) . '/overview.css' ) );
}

/**
 * Load editor assets on this settings page only.
 */
function business_assets(): void {
	$url = plugin_dir_url( __DIR__ );
	enqueue_overview_styles();
	wp_enqueue_style( 'sme-business', $url . 'admin.css', array( 'sme-overview' ), (string) filemtime( dirname( __DIR__ ) . '/admin.css' ) );
	wp_enqueue_script( 'sme-business', $url . 'admin.js', array( 'wp-element', 'wp-i18n' ), (string) filemtime( dirname( __DIR__ ) . '/admin.js' ), true );
	wp_set_script_translations( 'sme-business', 'sme-core' );
}

/**
 * Supply only public settings and authorised form choices.
 */
function business_screen(): void {
	if ( ! may_edit_business() ) {
		wp_die( esc_html__( 'You do not have access to these settings.', 'sme-core' ), '', array( 'response' => 403 ) );
	}
	$config = array(
		'nonce'     => wp_create_nonce( 'sme_save_business' . business_option() ),
		'business'  => stored_business(),
		'fields'    => business_fields(),
		'types'     => business_catalogue(),
		'countries' => explode( ' ', COUNTRIES ),
		'zone'      => wp_timezone_string(),
		'always'    => ALWAYS_OPEN,
		'pages'     => array(),
		'paths'     => array(),
		'approved'  => approved_action_urls(),
	);
	foreach ( get_pages() as $page ) {
		if ( '' === $page->post_password ) {
			$config['pages'][ $page->ID ]             = $page->post_title;
			$config['paths'][ get_page_uri( $page ) ] = $page->post_title;
		}
	}
	if ( current_user_can( 'manage_options' ) ) {
		$config['form']  = (int) get_option( FORM_OPTION );
		$config['forms'] = wp_list_pluck(
			get_posts(
				array(
					'post_type'   => 'wpcf7_contact_form',
					'post_status' => 'publish',
					'numberposts' => -1,
				)
			),
			'post_title',
			'ID'
		);
	}
	?>
	<div class="wrap sme-admin sme-home" id="sme-settings" data-site="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" data-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
		<noscript><?php esc_html_e( 'Enable JavaScript to edit locations and opening hours.', 'sme-core' ); ?></noscript>
	</div>
	<?php
}

/**
 * Ordinary pages can describe a service even when the Services module is off.
 */
add_action(
	'add_meta_boxes_page',
	static function (): void {
		add_meta_box(
			'sme-service-schema',
			__( 'Service details', 'sme-core' ),
			static function ( \WP_Post $post ): void {
				wp_nonce_field( 'sme_service_' . $post->ID, 'sme_service_nonce' );
				?>
				<label><input type="checkbox" name="sme_single_service" value="1" <?php checked( '1', get_post_meta( $post->ID, '_sme_single_service', true ) ); ?>>
					<?php esc_html_e( 'This page describes one service. Include Service structured data with The SEO Framework.', 'sme-core' ); ?>
				</label>
				<?php
			},
			'page',
			'side'
		);
	}
);

add_action(
	'save_post_page',
	static function ( int $id ): void {
		if ( wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		if ( ! isset( $_POST['sme_service_nonce'] ) || ! is_string( $_POST['sme_service_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sme_service_nonce'] ) ), 'sme_service_' . $id ) ) {
			return;
		}
		if ( isset( $_POST['sme_single_service'] ) && '1' === $_POST['sme_single_service'] ) {
			update_post_meta( $id, '_sme_single_service', '1' );
		} else {
			delete_post_meta( $id, '_sme_single_service' );
		}
	}
);
