<?php
/**
 * Menu item editing and direct stock changes.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

add_action(
	'add_meta_boxes_sme_menu_item',
	static function () {
		add_meta_box( 'sme-menu', __( 'Menu details', 'sme-core' ), __NAMESPACE__ . '\menu_form', MENU_TYPE, 'normal', 'high' );
		wp_enqueue_script( 'sme-menu-admin', plugins_url( '../menu-admin.js', __FILE__ ), array(), '1', true );
	}
);

/**
 * Labelled choice.
 *
 * @param string $name Field path.
 * @param string $label Visible label.
 * @param array  $choices Options.
 * @param mixed  $value Selected value.
 */
function menu_select( string $name, string $label, array $choices, mixed $value ): void {
	echo '<label>' . esc_html( $label ) . ' <select name="' . esc_attr( $name ) . '">';
	foreach ( $choices as $key => $text ) {
		echo '<option value="' . esc_attr( $key ) . '" ' . selected( $value, $key, false ) . '>' . esc_html( $text ) . '</option>';
	}
	echo '</select></label> ';
}

/**
 * Render a single record.
 *
 * @param \WP_Post $post Current item.
 */
function menu_form( \WP_Post $post ): void {
	$data   = get_post_meta( $post->ID, MENU_META, true );
	$fields = $data['details'] ?? array();
	wp_nonce_field( 'menu-' . $post->ID, 'sme_nonce' );
	menu_select(
		'item[type]',
		__( 'Type', 'sme-core' ),
		array(
			'food'   => __( 'Food', 'sme-core' ),
			'beer'   => __( 'Beer', 'sme-core' ),
			'coffee' => __( 'Coffee', 'sme-core' ),
			'wine'   => __( 'Wine', 'sme-core' ),
		),
		$data['type'] ?? 'food'
	);
	menu_select( 'item[state]', __( 'Stock', 'sme-core' ), menu_states(), $data['state'] ?? 'available' );
	menu_select( 'item[service]', __( 'Schedule', 'sme-core' ), menu_services(), $data['service'] ?? '' );
	?>
	<label><input type="checkbox" name="item[featured]" value="1" <?php checked( ! empty( $data['featured'] ) ); ?>> <?php esc_html_e( 'Featured', 'sme-core' ); ?></label>
	<p><?php esc_html_e( 'Only available stock follows the schedule. Outside service it appears as Coming soon. Hidden items never appear.', 'sme-core' ); ?></p>
	<?php
	$types = menu_fields();
	foreach ( array(
		'description' => __( 'Description', 'sme-core' ),
		'label'       => __( 'Custom available label (optional)', 'sme-core' ),
	) + array_merge( ...array_values( $types ) ) as $key => $label ) {
		$show  = array_keys( array_filter( $types, static fn( $group ) => isset( $group[ $key ] ) ) );
		$value = $fields[ $key ] ?? '';
		echo '<p data-types="' . esc_attr( implode( ' ', $show ) ) . '">';
		if ( 'serve' === $key || 'guest' === $key ) {
			menu_select(
				'item[' . $key . ']',
				$label,
				'serve' === $key ? array(
					''     => '—',
					'Cask' => 'Cask',
					'Keg'  => 'Keg',
				) : array(
					''  => __( 'No', 'sme-core' ),
					'1' => __( 'Yes', 'sme-core' ),
				),
				$value
			);
		} else {
			echo '<label>' . esc_html( $label ) . '<input class="widefat" name="item[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"></label>';
		}
		echo '</p>';
	}
	echo '<h3>' . esc_html__( 'Menus and sections', 'sme-core' ) . '</h3><p>' . esc_html__( 'Create menus and sections under Menu items first. Select a section for each menu that includes this item. Lower numbers appear first.', 'sme-core' ) . '</p>';
	$sections = array( 0 => __( 'Not included', 'sme-core' ) ) + menu_terms( 'sme_section' );
	foreach ( menu_terms( 'sme_menu' ) as $id => $name ) {
		$row  = $data['placements'][ $id ] ?? array();
		$path = 'item[placements][' . $id . ']';
		echo '<p><input type="hidden" name="' . esc_attr( $path ) . '[menu]" value="' . esc_attr( $id ) . '">';
		menu_select( $path . '[section]', $name, $sections, $row['section'] ?? 0 );
		echo '<label>' . esc_html__( 'Order', 'sme-core' ) . ' <input type="number" min="0" max="9999" name="' . esc_attr( $path ) . '[order]" value="' . esc_attr( $row['order'] ?? 0 ) . '"></label></p>';
	}
	$code = menu_currency()[0];
	echo '<h3>' . esc_html__( 'Prices', 'sme-core' ) . ' (' . esc_html( $code ) . ')</h3><input type="hidden" name="item[currency]" value="' . esc_attr( $code ) . '">';
	echo '<p>' . esc_html__( 'Enter one price or give each price a unique size such as Pint. Leave blank for no price. Zero is shown.', 'sme-core' ) . '</p>';
	if ( ( $data['currency'] ?? $code ) !== $code ) {
		echo '<p>' . esc_html__( 'Currency changed. Re-enter all prices before saving.', 'sme-core' ) . '</p>';
		$data['prices'] = array();
	}
	for ( $i = 0; $i < 8; ++$i ) {
		$row = $data['prices'][ $i ] ?? array();
		?>
		<p><label><?php esc_html_e( 'Size', 'sme-core' ); ?> <input name="item[prices][<?php echo esc_attr( $i ); ?>][size]" value="<?php echo esc_attr( $row['size'] ?? '' ); ?>"></label>
		<label><?php esc_html_e( 'Amount', 'sme-core' ); ?> <input inputmode="decimal" name="item[prices][<?php echo esc_attr( $i ); ?>][amount]" value="<?php echo esc_attr( isset( $row['minor'] ) ? menu_money( $row['minor'], false ) : '' ); ?>"></label></p>
		<?php
	}
	echo '<input type="hidden" name="item[complete]" value="1">';
}

add_filter(
	'wp_insert_post_data',
	static function ( $post, $args ) {
		$id = (int) ( $args['ID'] ?? 0 );
		if ( MENU_TYPE !== $post['post_type'] || ! isset( $_POST['sme_nonce'] ) || wp_doing_ajax() ) {
			return $post;
		}
		check_admin_referer( 'menu-' . $id, 'sme_nonce' );
		if ( ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Access denied.', 'sme-core' ), '', 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every field validated by menu_parse.
		$input = isset( $_POST['item'] ) && is_array( $_POST['item'] ) ? wp_unslash( $_POST['item'] ) : array();
		$data  = ! empty( $input['complete'] ) ? menu_parse( $input ) : null;
		if ( ! $data ) {
			wp_die( esc_html__( 'Check menu sections, order (0 to 9999), plain text, unique sizes, amounts and currency decimals. Menu details were not updated.', 'sme-core' ), '', array( 'back_link' => true ) );
		}
		add_action(
			'save_post_sme_menu_item',
			static function ( $saved ) use ( $id, $data ) {
				if ( $saved === $id ) {
					update_post_meta( $id, MENU_META, wp_slash( $data ) );
					menu_index( $id );
				}
			}
		);
		return $post;
	},
	10,
	2
);

add_filter( 'manage_sme_menu_item_posts_columns', static fn( $columns ) => $columns + array( 'stock' => __( 'Stock', 'sme-core' ) ) );
add_action(
	'manage_sme_menu_item_posts_custom_column',
	static function ( $column, $id ) {
		$data = get_post_meta( $id, MENU_META, true );
		if ( 'stock' !== $column || ! $data || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		echo '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( menu_states()[ $data['state'] ] ) . '</a><br>';
		foreach ( menu_states() as $key => $label ) {
			if ( $key !== $data['state'] ) {
				echo '<button type="submit" class="button-link" form="stock-' . esc_attr( $id ) . '" name="stock" value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button> ';
			}
		}
		add_action(
			'admin_footer',
			static function () use ( $id ) {
				echo '<form method="post" id="stock-' . esc_attr( $id ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sme_stock"><input type="hidden" name="item_id" value="' . esc_attr( $id ) . '">';
				wp_nonce_field( 'stock-' . $id, '_stock_' . $id, false );
				echo '</form>';
			}
		);
	},
	10,
	2
);

add_action(
	'admin_post_sme_stock',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ID selects the record-specific nonce checked immediately below.
		$id = isset( $_POST['item_id'] ) && is_string( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		check_admin_referer( 'stock-' . $id, '_stock_' . $id );
		$state = isset( $_POST['stock'] ) && is_string( $_POST['stock'] ) ? sanitize_text_field( wp_unslash( $_POST['stock'] ) ) : '';
		if ( MENU_TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_pages' ) || ! current_user_can( 'edit_post', $id ) || ! isset( menu_states()[ $state ] ) ) {
			wp_die( esc_html__( 'Invalid stock request.', 'sme-core' ), '', 403 );
		}
		$data = get_post_meta( $id, MENU_META, true );
		if ( $data ) {
			$data['state'] = $state;
			update_post_meta( $id, MENU_META, wp_slash( $data ) );
			wp_save_post_revision( $id );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=sme_menu_item' ) );
		exit;
	}
);
