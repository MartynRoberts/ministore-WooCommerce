<?php
/**
 * Client welcome screen using native WordPress navigation.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/** Share the same editable static page between the sidebar and overview. */
function homepage_editor_url(): string {
	$id = (int) get_option( 'page_on_front' );
	if ( 'page' !== get_option( 'show_on_front' ) || ! $id || 'page' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
		return '';
	}
	return current_user_can( 'edit_post', $id ) ? 'post.php?post=' . $id . '&action=edit' : '';
}

add_action(
	'admin_menu',
	static function (): void {
		$home = current_user_can( 'edit_pages' ) ? esc_url( homepage_editor_url() ) : '';
		if ( $home ) {
			$title = __( 'Home', 'sme-core' );
			add_menu_page( $title, $title, 'edit_pages', $home, '', 'dashicons-admin-home', 19 );
		}

		add_action(
			'admin_enqueue_scripts',
			static function (): void {
				wp_add_inline_style(
					'common',
					'@media (min-width:783px) {
						#adminmenu { display:flex; flex-direction:column; min-height:calc(100vh - var(--wp-admin--admin-bar--height,32px) - 24px); }
						#adminmenu #collapse-menu { margin-top:auto; }
					}'
				);
			}
		);

		// Match the native separator gap around Media unless a separator is already present.
		add_action(
			'admin_enqueue_scripts',
			static function (): void {
				wp_add_inline_style(
					'common',
					'#adminmenu li.menu-top + #menu-media, #adminmenu #menu-media + li.menu-top { margin-top:11px; }'
				);
			}
		);
		add_filter( 'custom_menu_order', '__return_true' );
		add_filter(
			'menu_order',
			static function ( array $order ) use ( $home ): array {
				$groups = array(
					'index.php',
					'website-insights',
					'separator1',
					$home,
					'edit.php?post_type=page',
					'edit.php',
					'edit-comments.php',
					'separator2',
				);
				foreach ( module_types() as $module ) {
					$groups[] = 'edit.php?post_type=' . $module['type'];
				}
				$groups[] = 'upload.php';
				$groups[] = 'sme-business';
				$groups[] = 'separator-last';
				$account  = array( 'profile.php', 'tools.php' );
				// Retain additional plugin screens in their existing relative order.
				return array_merge( array_intersect( $groups, $order ), array_diff( $order, $groups, $account ), array_intersect( $account, $order ) );
			}
		);
	},
	110
);

add_action(
	'admin_menu',
	static function (): void {
		$default = uses_overview_dashboard();
		$title   = $default ? __( 'Dashboard', 'sme-core' ) : __( 'Website overview', 'sme-core' );
		$hook    = add_dashboard_page( $title, $title, 'edit_pages', 'sme-website', __NAMESPACE__ . '\website_overview' );
		if ( ! $hook ) {
			return;
		}
		if ( $default ) {
			// WordPress needs the submenu to resolve the screen during its access check.
			add_action(
				'admin_head',
				static function (): void {
					global $submenu;
					remove_submenu_page( 'index.php', 'sme-website' );
					// Keep the native Dashboard target when other links such as Updates exist.
					if ( 1 === count( $submenu['index.php'] ?? array() ) ) {
						remove_submenu_page( 'index.php', 'index.php' );
					}
				}
			);
		}
		add_action(
			'load-' . $hook,
			static function (): void {
				$file = dirname( __DIR__ ) . '/sme-core.php';
				enqueue_overview_styles();
				wp_enqueue_script( 'sme-overview', plugins_url( 'overview.js', $file ), array(), (string) filemtime( dirname( $file ) . '/overview.js' ), true );
			}
		);
	}
);

/**
 * Draw a decorative line icon next to a text label.
 *
 * @param string $name Icon identifier.
 */
function overview_icon( string $name ): void {
	$paths = array(
		'external' => 'M14 4h6v6m0-6L10 14m0-9H5a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1v-5',
		'plus'     => 'M5 12h14M12 5v14',
		'home'     => 'M3 10l9-7 9 7v10H14v-6h-4v6H3z',
		'media'    => 'M3 4h18v16H3zM3 17l5-5 4 4 5-6 4 5M9 8a1 1 0 1 0 0 .1',
		'business' => 'M4 21V4l11-2v19m0-12h5v12H3m5-14h3M8 11h3m-3 4h3',
		'modules'  => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
		'help'     => 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0M9 9a3 3 0 1 1 4 3c-1 .5-1 1-1 2m0 3v.1',
		'page'     => 'M5 2h9l5 5v15H5zM13 2v6h6M9 12h6m-6 4h5',
		'next'     => 'M9 6l6 6-6 6',
		'edit'     => 'M4 16L17 3l4 4-13 13-5 1zM14 6l4 4',
		'check'    => 'M4 12l5 5L20 6',
		'alert'    => 'M12 5v9m0 4v.1',
	);
	?>
	<svg class="sme-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?php echo esc_attr( $paths[ $name ] ); ?>"/></svg>
	<?php
}

/**
 * Render shortcuts and tasks for the signed-in client.
 */
function website_overview(): void {
	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_die( esc_html__( 'You do not have access to this screen.', 'sme-core' ), '', array( 'response' => 403 ) );
	}
	$front    = homepage_editor_url();
	$business = public_business();
	$brief    = get_option( BRIEF_OPTION, array() );
	$has_form = get_option( FORM_OPTION ) || 'contact-form-7' === ( $brief['integrations']['enquiries'] ?? '' );
	$ready    = $has_form && active_form();
	$privacy  = privacy_url();
	$links    = array();
	$tasks    = array();
	$types    = array( 'page' => __( 'Edit pages', 'sme-core' ) );
	$shortcut = array( 'page', __( 'Add a page', 'sme-core' ) );
	$guides   = array();
	foreach ( enabled_modules() as $module ) {
		$definition = module_types()[ $module ];
		$type       = $definition['type'];
		$object     = get_post_type_object( $type );
		if ( $object && current_user_can( $object->cap->edit_posts ) ) {
			$types[ $type ] = $definition['labels']['name'];
			if ( isset( $definition['shortcut'] ) && current_user_can( $object->cap->create_posts ) ) {
				$shortcut = array( $type, $definition['shortcut'] );
			}
			if ( isset( $definition['guide'] ) ) {
				$guides[] = $definition['guide'];
			}
		}
	}
	if ( $front ) {
		$links['home'] = array( $front, __( 'Edit homepage', 'sme-core' ) );
	}
	if ( current_user_can( 'upload_files' ) ) {
		$links['media'] = array( 'upload.php', __( 'Open media library', 'sme-core' ) );
	}
	if ( may_edit_business() ) {
		$links['business'] = array( 'admin.php?page=sme-business', __( 'Update business details', 'sme-core' ) );
		if ( empty( $business['phone'] ) && empty( $business['email'] ) ) {
			$tasks['admin.php?page=sme-business'] = __( 'Add a public phone number or email address.', 'sme-core' );
		}
	}
	if ( current_user_can( 'manage_options' ) ) {
		$links['modules'] = array( 'options-general.php?page=sme-modules', __( 'Choose content modules', 'sme-core' ) );
		if ( ! $privacy && current_user_can( 'manage_privacy_options' ) ) {
			$tasks['options-privacy.php'] = __( 'Choose a published privacy notice.', 'sme-core' );
		}
		if ( $has_form && ! $ready ) {
			$tasks['admin.php?page=sme-business&review=form'] = __( 'Review the form, mail settings and privacy notice.', 'sme-core' );
		}
	}
	if ( current_user_can( 'manage_options' ) && 'disabled' !== reservation_settings()['mode'] && ! reservation_link( $business ) ) {
		$tasks['options-general.php?page=sme-reservations'] = __( 'Check the reservation destination and service.', 'sme-core' );
	}
	$counts = array();
	foreach ( $types as $type => $label ) {
		$count           = wp_count_posts( $type, 'readable' );
		$counts[ $type ] = $count->publish;
		$object          = get_post_type_object( $type );
		if ( $count->draft && current_user_can( $object->cap->edit_others_posts ) ) {
			/* translators: 1: Content type, 2: Number of drafts. */
			$tasks[ 'edit.php?post_status=draft&post_type=' . $type ] = sprintf( __( 'Review drafts in %1$s (%2$d)', 'sme-core' ), $object->labels->name, $count->draft );
		}
	}
	$recent = get_posts(
		array(
			'post_type'   => array_keys( $types ),
			'orderby'     => 'modified',
			'numberposts' => 4,
			'author'      => current_user_can( 'edit_others_pages' ) ? 0 : get_current_user_id(),
		)
	);
	$checks = array(
		array( __( 'Privacy notice', 'sme-core' ), (bool) $privacy, $privacy ? __( 'Published', 'sme-core' ) : __( 'Missing', 'sme-core' ) ),
	);
	if ( $has_form ) {
		$turnstile = class_exists( '\WPCF7_Turnstile' ) && \WPCF7_Turnstile::get_instance()->is_active();
		$checks[]  = array( __( 'Enquiry form', 'sme-core' ), $ready, $ready ? __( 'Configured', 'sme-core' ) : __( 'Check setup', 'sme-core' ) );
		$checks[]  = array( __( 'Spam protection', 'sme-core' ), $ready, $ready ? ( $turnstile ? __( 'Turnstile + local', 'sme-core' ) : __( 'Local checks', 'sme-core' ) ) : __( 'Check setup', 'sme-core' ) );
	}
	?>
	<div class="wrap sme-admin sme-home">
		<div class="sme-heading">
			<div>
				<span class="sme-site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
				<h1><?php echo uses_overview_dashboard() ? esc_html__( 'Dashboard', 'sme-core' ) : esc_html__( 'Website overview', 'sme-core' ); ?></h1>
			</div>
			<div class="sme-actions">
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View website', 'sme-core' ); ?><?php overview_icon( 'external' ); ?></a>
				<?php if ( current_user_can( get_post_type_object( $shortcut[0] )->cap->create_posts ) ) : ?>
					<a class="sme-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . $shortcut[0] ) ); ?>"><?php overview_icon( 'plus' ); ?><?php echo esc_html( $shortcut[1] ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( $tasks ) : ?>
			<section class="sme-card sme-review">
				<h2><?php esc_html_e( 'Needs attention', 'sme-core' ); ?></h2>
				<?php foreach ( $tasks as $path => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( $path ) ); ?>"><?php echo esc_html( $label ); ?><?php overview_icon( 'next' ); ?></a>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>
		<div class="sme-layout">
			<div class="sme-stack">
				<?php overview_operations( $types, $business ); ?>
				<?php do_action( 'sme_overview_insights' ); ?>
				<section class="sme-card sme-content">
					<h2><?php esc_html_e( 'Your content', 'sme-core' ); ?></h2>
					<div class="sme-types">
						<?php foreach ( $types as $type => $label ) : ?>
							<div>
								<span>
									<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $type ) ); ?>" aria-describedby="sme-count-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $label ); ?></a>
									<small id="sme-count-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( number_format_i18n( $counts[ $type ] ) . ' ' . __( 'published', 'sme-core' ) ); ?></small>
								</span>
								<?php overview_icon( 'next' ); ?>
							</div>
						<?php endforeach; ?>
					</div>
					<?php if ( $recent ) : ?>
						<h3><?php esc_html_e( 'Recently updated', 'sme-core' ); ?></h3>
						<?php foreach ( $recent as $item ) : ?>
							<?php if ( current_user_can( 'edit_post', $item->ID ) ) : ?>
								<a class="sme-item" href="<?php echo esc_url( get_edit_post_link( $item->ID ) ); ?>">
									<span class="sme-thumb">
										<?php
										if ( has_post_thumbnail( $item ) ) {
											echo get_the_post_thumbnail( $item, 'thumbnail', array( 'alt' => '' ) );
										} else {
											overview_icon( 'page' );
										}
										?>
									</span>
									<span><?php echo esc_html( get_the_title( $item ) ); ?></span>
									<small><?php echo esc_html( get_the_modified_date( 'j M', $item ) ); ?></small>
									<?php overview_icon( 'edit' ); ?>
								</a>
							<?php endif; ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</section>
			</div>
			<div class="sme-stack">
				<section class="sme-card sme-quick">
					<h2><?php esc_html_e( 'Quick actions', 'sme-core' ); ?></h2>
					<?php foreach ( $links as $icon => [ $path, $label ] ) : ?>
						<a href="<?php echo esc_url( admin_url( $path ) ); ?>"><span><?php overview_icon( $icon ); ?></span><?php echo esc_html( $label ); ?><?php overview_icon( 'next' ); ?></a>
					<?php endforeach; ?>
					<a href="#sme-editing-help"><span><?php overview_icon( 'help' ); ?></span><?php esc_html_e( 'Editing help', 'sme-core' ); ?><?php overview_icon( 'next' ); ?></a>
				</section>
				<section class="sme-card sme-health">
					<h2><?php esc_html_e( 'Website health', 'sme-core' ); ?></h2>
					<?php foreach ( $checks as [ $label, $ok, $status ] ) : ?>
						<div class="sme-check">
							<span class="<?php echo $ok ? 'sme-ok' : 'sme-warn'; ?>"><?php overview_icon( $ok ? 'check' : 'alert' ); ?></span>
							<?php echo esc_html( $label ); ?><small><?php echo esc_html( $status ); ?></small>
						</div>
					<?php endforeach; ?>
					<details>
						<summary><?php esc_html_e( 'What these checks cover', 'sme-core' ); ?></summary>
						<?php if ( $has_form ) : ?>
							<p><?php echo esc_html( $turnstile ? __( 'Turnstile is configured alongside local spam checks and rate limiting.', 'sme-core' ) : __( 'The form uses local spam checks and rate limiting. Turnstile is not connected.', 'sme-core' ) ); ?></p>
							<p><?php esc_html_e( 'Send a test enquiry and confirm it reaches the inbox to verify delivery.', 'sme-core' ); ?></p>
						<?php endif; ?>
						<p><?php esc_html_e( 'Review consent, retention and supplier disclosures whenever tracking changes.', 'sme-core' ); ?></p>
					</details>
				</section>
				<?php // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Dedicated Website Insights capability.
				if ( $has_form && ( current_user_can( 'manage_options' ) || current_user_can( 'view_website_insights' ) ) ) :
					$activity = get_transient( 'sme_activity_' . wp_date( 'Y-m' ) );
					?>
					<section class="sme-card">
						<div class="sme-row"><h2><?php esc_html_e( 'Form activity', 'sme-core' ); ?></h2><small><?php echo esc_html( wp_date( 'F Y' ) ); ?></small></div>
						<div class="sme-activity">
							<?php
							foreach ( array(
								'mail_sent'   => __( 'Accepted', 'sme-core' ),
								'spam'        => __( 'Spam blocked', 'sme-core' ),
								'limited'     => __( 'Rate limited', 'sme-core' ),
								'mail_failed' => __( 'Mail failures', 'sme-core' ),
							) as $status => $label ) :
								?>
								<div><small><?php echo esc_html( $label ); ?></small><b><?php echo esc_html( number_format_i18n( $activity[ $status ] ?? 0 ) ); ?></b></div>
							<?php endforeach; ?>
						</div>
						<small><?php esc_html_e( 'Approximate local counts since monitoring began this month. Excludes analytics clicks.', 'sme-core' ); ?></small>
					</section>
				<?php endif; ?>
			</div>
		</div>
		<details class="sme-card sme-guide" id="sme-editing-help">
			<summary><?php esc_html_e( 'Editing help', 'sme-core' ); ?></summary>
			<?php if ( may_edit_business() ) : ?>
				<p><?php esc_html_e( 'Check today’s hours when you sign in. Reload after a change or at the start of a new shift. Open the public page to confirm the result.', 'sme-core' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $guides as $guide ) : ?>
				<h3><?php echo esc_html( $guide[0] ); ?></h3>
				<p><?php echo esc_html( $guide[1] ); ?></p>
			<?php endforeach; ?>
			<p><?php esc_html_e( 'Open a page or record to edit its text and images. Add alternative text to meaningful images, preview the page and publish when it is ready. Use Revisions to compare earlier versions.', 'sme-core' ); ?></p>
		</details>
	</div>
	<?php
}

/**
 * Use the public clock and the stock handler from the list screen.
 *
 * @param array $types Authorised types.
 * @param array $business Public settings.
 */
function overview_operations( array $types, array $business ): void {
	if ( may_edit_business() ) {
		foreach ( array_merge( array( $business ), $business['branches'] ?? array() ) as $place ) {
			$hours = hours_snapshot( $place );
			if ( ! $hours ) {
				continue;
			}
			?>
			<section class="sme-card sme-shift">
				<h2><?php echo esc_html( $place['name'] ?? get_bloginfo( 'name' ) ); ?></h2>
				<?php foreach ( $hours as $row ) : ?>
					<p><strong><?php echo esc_html( $row['label'] ); ?></strong> · <?php echo esc_html( $row['today'] ); ?><br><?php echo esc_html( $row['status'] ); ?></p>
				<?php endforeach; ?>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=sme-business' ) ); ?>"><?php esc_html_e( 'Edit hours or add a dated exception', 'sme-core' ); ?></a></p>
			</section>
			<?php
		}
	}
	if ( isset( $types['sme_event'] ) ) {
		$args = array(
			'event'  => 0,
			'layout' => 'list',
			'days'   => 30,
			'limit'  => 4,
		);
		$rows = array_filter( event_rows( $args, '' ), static fn( $row ) => current_user_can( 'edit_post', $row['id'] ) );
		if ( $rows ) {
			?>
			<section class="sme-card sme-shift">
				<h2><?php esc_html_e( 'Next 30 days', 'sme-core' ); ?></h2>
				<?php foreach ( $rows as $row ) : ?>
					<p><?php echo esc_html( wp_date( 'D j M H:i', $row['from']->getTimestamp() ) ); ?> ·
						<a href="<?php echo esc_url( get_edit_post_link( $row['id'] ) ); ?>"><?php echo esc_html( get_the_title( $row['id'] ) ); ?></a>
						<?php echo $row['cancelled'] ? esc_html__( 'Cancelled', 'sme-core' ) : ''; ?>
					</p>
				<?php endforeach; ?>
				<p><?php esc_html_e( 'To change just one date, open the event and enter its original date under exceptions.', 'sme-core' ); ?></p>
			</section>
			<?php
		}
	}
	if ( ! isset( $types['sme_menu_item'] ) ) {
		return;
	}
	$items = get_posts(
		array(
			'post_type'    => MENU_TYPE,
			'has_password' => false,
			'orderby'      => 'modified',
			'numberposts'  => 5,
		)
	);
	$stock = array();
	foreach ( $items as $item ) {
		$data = get_post_meta( $item->ID, MENU_META, true );
		if ( isset( $data['state'] ) && current_user_can( 'edit_post', $item->ID ) ) {
			$stock[ $item->ID ] = $data['state'];
		}
	}
	if ( $stock ) {
		?>
		<section class="sme-card sme-shift">
			<h2><?php esc_html_e( 'Quick stock changes', 'sme-core' ); ?></h2>
			<p><?php esc_html_e( 'Saving updates every menu immediately. Open Menu items for the full list.', 'sme-core' ); ?></p>
			<?php foreach ( $stock as $id => $state ) : ?>
				<form class="sme-row" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="sme_stock">
					<input type="hidden" name="item_id" value="<?php echo esc_attr( $id ); ?>">
					<?php wp_nonce_field( 'stock-' . $id, '_stock_' . $id, false ); ?>
					<label><?php echo esc_html( get_the_title( $id ) ); ?>
						<select name="stock">
							<?php foreach ( menu_states() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $state ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<button class="button"><?php esc_html_e( 'Save stock', 'sme-core' ); ?></button>
				</form>
			<?php endforeach; ?>
		</section>
		<?php
	}
}
