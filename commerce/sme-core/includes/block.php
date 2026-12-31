<?php
/**
 * Reusable business information block.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/hours-display.php';

add_action(
	'init',
	static function (): void {
		$block = register_block_type( __DIR__ . '/../block' );
		if ( $block && is_admin() ) {
			$actions = array_column( public_business()['actions'] ?? array(), 'label', 'id' );
			wp_add_inline_script( $block->editor_script_handles[0], 'window.smeActionChoices = ' . wp_json_encode( $actions, JSON_HEX_TAG ) . ';', 'before' );
			$choices = array();
			foreach ( hours_locations( public_business() ) as $id => $place ) {
				$choices[ $id ] = array(
					'name'     => $place['name'] ?? __( 'Main office', 'sme-core' ),
					'services' => array(
						'primary' => __( 'Primary', 'sme-core' ),
						'all'     => __( 'All schedules', 'sme-core' ),
					) + array_column( $place['calendar']['services'] ?? array(), 'label', 'id' ),
				);
			}
			wp_add_inline_script( $block->editor_script_handles[0], 'window.smeHoursChoices = ' . wp_json_encode( $choices, JSON_HEX_TAG ) . ';', 'before' );
		}
		if ( $block && is_admin() && may_edit_business() ) {
			wp_add_inline_script(
				$block->editor_script_handles[0],
				'window.smeBusinessEditorUrl = ' . wp_json_encode( admin_url( 'admin.php?page=sme-business' ) ) . ';',
				'before'
			);
		}
	}
);

/**
 * Render the best available call to action.
 *
 * @param array $data Public business settings.
 */
function public_action( array $data ): string {
	$url   = contact_url( $data );
	$label = __( 'Get in touch', 'sme-core' );
	if ( ! $url && ! empty( $data['phone'] ) ) {
		$url   = phone_url( $data['phone'] );
		$label = __( 'Call us', 'sme-core' );
	}
	if ( ! $url && ! empty( $data['email'] ) ) {
		$url   = 'mailto:' . $data['email'];
		$label = __( 'Email us', 'sme-core' );
	}
	return $url ? '<a class="wp-element-button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' : '';
}

/**
 * Print the configured public phone and email as list items.
 *
 * @param array $data Public business settings.
 */
function contact_details( array $data ): void {
	if ( ! empty( $data['phone'] ) ) :
		?>
		<li><a href="<?php echo esc_url( phone_url( $data['phone'] ) ); ?>"><?php echo esc_html( $data['phone'] ); ?></a></li>
		<?php
	endif;
	if ( ! empty( $data['email'] ) ) :
		?>
		<li><a href="<?php echo esc_url( 'mailto:' . $data['email'] ); ?>"><?php echo esc_html( $data['email'] ); ?></a></li>
		<?php
	endif;
}

/**
 * Render a populated business field within a description list.
 *
 * @param array  $data  Public business settings.
 * @param string $key   Field identifier.
 * @param string $label Localised field label.
 */
function print_public_field( array $data, string $key, string $label ): void {
	if ( ! empty( $data[ $key ] ) ) :
		?>
		<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $data[ $key ] ); ?></dd></div>
		<?php
	endif;
}

/**
 * Render the selected display of the Business information block.
 *
 * @param array $attributes Validated attributes supplied by WordPress.
 */
function render_business( array $attributes ): void {
	$view     = $attributes['view'] ?? 'details';
	$data     = public_business();
	$contact  = contact_url( $data );
	$privacy  = privacy_url();
	$access   = contact_url( array( 'contact_page' => $data['accessibility_page'] ?? 0 ) );
	$channels = ! empty( $data['phone'] ) || ! empty( $data['email'] );
	$preview  = defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_pages' );

	if ( 'reservations' === $view ) {
		render_reservations();
		return;
	}
	if ( 'branches' === $view ) {
		foreach ( $data['branches'] ?? array() as $branch ) {
			echo '<p><strong>' . esc_html( $branch['name'] ) . '</strong><br>' . esc_html( implode( ', ', visiting_address( $branch ) ) ) . '</p>';
		}
		return;
	}
	if ( in_array( $view, array( 'header', 'cta', 'mobile' ), true ) ) {
		$action = customer_action( $data, $attributes['actionId'] ?? 'primary' );
		if ( $action ) {
			?>
			<div <?php echo get_block_wrapper_attributes( array( 'class' => 'sme-action sme-' . $view . ( 'cta' === $view ? '' : '-cta' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes attributes. ?>>
				<?php echo wp_kses_post( $action ); ?>
			</div>
			<?php
		} elseif ( $preview ) {
			echo '<p>' . esc_html__( 'Hidden on site. Choose an action and check its published page, approved link, form or public contact details.', 'sme-core' ) . '</p>';
		}
		return;
	}

	if ( 'form' === $view ) {
		$form = active_form();
		if ( $preview ) {
			?>
			<p><?php echo $form ? esc_html__( 'The enquiry form appears here on the website.', 'sme-core' ) : esc_html__( 'An administrator needs to select an enquiry form and publish the privacy notice in Business details.', 'sme-core' ); ?></p>
			<?php
		} elseif ( $form ) {
			if ( did_action( 'wp_enqueue_scripts' ) ) {
				enqueue_enquiry_assets();
			} else {
				add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\enqueue_enquiry_assets', 30 );
			}
			?>
			<p><?php esc_html_e( 'We use these details to respond to your enquiry. Avoid sending sensitive information.', 'sme-core' ); ?> <a href="<?php echo esc_url( $privacy ); ?>"><?php esc_html_e( 'Read the privacy notice', 'sme-core' ); ?></a>.</p>
			<?php
			// CF7 constructs the HTML from an administrator-selected form.
			echo $form->form_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted maintained form handler output.
		} elseif ( $channels ) {
			?>
			<p><?php esc_html_e( 'Please get in touch using the contact details below.', 'sme-core' ); ?></p>
			<ul class="sme-contact-links"><?php contact_details( $data ); ?></ul>
			<?php
		}
		return;
	}

	if ( in_array( $view, array( 'hours', 'live', 'today' ), true ) ) {
		render_hours( $attributes, $data );
		return;
	}
	$live               = 'details' === $view && isset( $data['calendar'] );
	$business           = $data;
	$data['hours']      = $live ? '' : display_hours( $data['hours'] ?? '' );
	$data['registered'] = implode( ', ', array_filter( array( $data['registered'] ?? '', $data['registered_town'] ?? '', $data['registered_region'] ?? '', $data['registered_postcode'] ?? '', $data['registered_country'] ?? '' ) ) );
	$data['address']    = implode( ', ', visiting_address( $data ) );
	$fields             = 'footer' === $view
		? array(
			'address'      => __( 'Address', 'sme-core' ),
			'hours'        => __( 'Opening hours', 'sme-core' ),
			'legal_name'   => __( 'Legal business name', 'sme-core' ),
			'company_no'   => __( 'Company number', 'sme-core' ),
			'registered'   => __( 'Registered office', 'sme-core' ),
			'jurisdiction' => __( 'Registered in', 'sme-core' ),
			'vat'          => __( 'VAT number', 'sme-core' ),
			'disclaimer'   => __( 'Disclaimer', 'sme-core' ),
			'disclosure'   => __( 'Regulatory information', 'sme-core' ),
		)
		: array(
			'specialism' => __( 'Specialism', 'sme-core' ),
			'summary'    => __( 'About the business', 'sme-core' ),
			'address'    => __( 'Visiting address', 'sme-core' ),
			'hours'      => __( 'Opening hours', 'sme-core' ),
			'areas'      => __( 'Service areas', 'sme-core' ),
		);
	$links              = 'footer' === $view
		? array(
			'profile'   => 'Google Business Profile',
			'instagram' => 'Instagram',
			'facebook'  => 'Facebook',
			'linkedin'  => 'LinkedIn',
		)
		: array(
			'directions' => __( 'Get directions', 'sme-core' ),
			'profile'    => 'Google Business Profile',
		);

	if ( ! $live && empty( $data['branches'] ) && ! $channels && ! $access && ! $privacy && ! $contact && ! array_filter( array_intersect_key( $data, $fields + $links + array( 'name' => '' ) ) ) ) {
		return;
	}
	?>
	<div <?php echo get_block_wrapper_attributes( array( 'class' => 'sme-business-details' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes attributes. ?>>
		<?php if ( ! empty( $data['name'] ) ) : ?>
			<p><strong><?php echo esc_html( $data['name'] ); ?></strong></p>
		<?php endif; ?>
		<?php if ( array_filter( array_intersect_key( $data, $fields ) ) ) : ?>
			<dl class="sme-business-fields">
			<?php
			foreach ( $fields as $key => $label ) {
				print_public_field( $data, $key, $label ); }
			?>
			</dl>
		<?php endif; ?>
		<?php if ( 'footer' !== $view ) : ?>
			<?php
			if ( $live ) {
				render_hours(
					array(
						'view'    => 'live',
						'service' => 'all',
						'actions' => false,
					),
					$business
				);
			}
			?>
			<?php foreach ( $data['branches'] ?? array() as $branch ) : ?>
				<p><strong><?php echo esc_html( $branch['name'] ); ?></strong><br>
				<?php echo esc_html( implode( ', ', visiting_address( $branch ) ) ); ?>
				<?php if ( ! empty( $branch['phone'] ) ) : ?>
					<br><a href="<?php echo esc_url( phone_url( $branch['phone'] ) ); ?>"><?php echo esc_html( $branch['phone'] ); ?></a>
				<?php endif; ?>
				<?php if ( ! isset( $branch['calendar'] ) && ! empty( $branch['hours'] ) ) : ?>
					<br><?php echo esc_html( display_hours( $branch['hours'] ) ); ?>
				<?php endif; ?>
				</p>
				<?php
				if ( isset( $branch['calendar'] ) ) {
					render_hours(
						array(
							'view'     => 'live',
							'location' => $branch['calendar']['id'],
							'embedded' => true,
							'service'  => 'all',
							'actions'  => false,
						),
						$business
					);
				}
				?>
			<?php endforeach; ?>
		<?php endif; ?>
		<?php if ( $channels || ( 'footer' === $view && ( $contact || $privacy || $access ) ) || array_filter( array_intersect_key( $data, $links ) ) ) : ?>
			<ul class="sme-contact-links">
				<?php contact_details( $data ); ?>
				<?php if ( 'footer' === $view && $contact ) : ?>
					<li><a href="<?php echo esc_url( $contact ); ?>"><?php esc_html_e( 'Contact', 'sme-core' ); ?></a></li>
				<?php endif; ?>
				<?php if ( 'footer' === $view && $access ) : ?>
					<li><a href="<?php echo esc_url( $access ); ?>"><?php esc_html_e( 'Accessibility', 'sme-core' ); ?></a></li>
				<?php endif; ?>
				<?php if ( 'footer' === $view && $privacy ) : ?>
					<li><a href="<?php echo esc_url( $privacy ); ?>"><?php esc_html_e( 'Privacy notice', 'sme-core' ); ?></a></li>
				<?php endif; ?>
				<?php foreach ( $links as $key => $label ) : ?>
					<?php if ( ! empty( $data[ $key ] ) ) : ?>
						<li><a<?php echo 'directions' === $key ? ' data-wi-click="route"' : ''; ?> href="<?php echo esc_url( $data[ $key ], array( 'https' ) ); ?>"><?php echo esc_html( $label ); ?></a></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}
