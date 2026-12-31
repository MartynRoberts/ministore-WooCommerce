<?php
/**
 * Optional structured content and its administrative settings.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const MODULE_OPTION  = 'sme_core_modules';
const REWRITE_OPTION = 'sme_core_refresh_routes';

require_once dirname( __DIR__ ) . '/modules/registry.php';

/**
 * Reject malformed settings instead of silently disabling other records.
 *
 * @param mixed $value Native settings form selection.
 */
function sanitize_modules( mixed $value ): array {
	if ( is_array( $value ) && '' === ( $value[0] ?? null ) ) {
		array_shift( $value );
	}
	$result = resolve_modules( is_array( $value ) ? $value : array( null ), module_types() );
	if ( is_wp_error( $result ) ) {
		add_settings_error( MODULE_OPTION, $result->get_error_code(), $result->get_error_message() );
		return enabled_modules();
	}
	return $result;
}

/** Read the active site selection without changing storage. */
function enabled_modules(): array {
	$selection = get_option( MODULE_OPTION, array() );
	$result    = resolve_modules( is_array( $selection ) ? $selection : array(), module_types() );
	return is_wp_error( $result ) ? array() : $result;
}

/**
 * Register a native record with a core block template and no archive.
 *
 * @param array $definition Selected module.
 */
function register_module_record( array $definition ): void {
	register_post_type(
		$definition['type'],
		array(
			'labels'          => $definition['labels'],
			'public'          => $definition['public'],
			'has_archive'     => false,
			'rewrite'         => $definition['public'] ? array(
				'slug'       => $definition['slug'],
				'with_front' => false,
				'feeds'      => false,
			) : false,
			'show_ui'         => true,
			'show_in_rest'    => true,
			'capability_type' => $definition['cap'],
			'map_meta_cap'    => true,
			'supports'        => $definition['supports'],
			'template'        => $definition['template'],
		)
	);
}

/** Supply labels for the theme's optional Query Loop patterns. */
function module_listings(): array {
	$listings = array();
	foreach ( enabled_modules() as $id ) {
		$definition = module_types()[ $id ];
		if ( $definition['public'] && isset( $definition['listing'] ) ) {
			$listings[ $definition['type'] ] = $definition['listing'];
		}
	}
	return $listings;
}

/** Register selected modules and refresh stale routes once. */
function register_content_modules(): void {
	foreach ( enabled_modules() as $id ) {
		$definition = module_types()[ $id ];
		if ( isset( $definition['block'] ) ) {
			require_once __DIR__ . '/shared.php';
		}
		if ( 'events' === $id ) {
			require_once __DIR__ . '/events.php';
		}
		if ( 'menus' === $id ) {
			require_once __DIR__ . '/menus.php';
		}
		$definition['register']( $definition );
	}
	if ( get_option( REWRITE_OPTION ) ) {
		add_action(
			'wp_loaded',
			static function (): void {
				flush_rewrite_rules( false );
				delete_option( REWRITE_OPTION );
			}
		);
	}
}
add_action( 'init', __NAMESPACE__ . '\register_content_modules' );

/**
 * Mark the rewrite rules for refresh after the new module state loads.
 */
function schedule_module_routes(): void {
	update_option( REWRITE_OPTION, true, false );
}
add_action( 'add_option_' . MODULE_OPTION, __NAMESPACE__ . '\schedule_module_routes', 10, 0 );
add_action( 'update_option_' . MODULE_OPTION, __NAMESPACE__ . '\schedule_module_routes', 10, 0 );
add_action( 'delete_option_' . MODULE_OPTION, __NAMESPACE__ . '\schedule_module_routes', 10, 0 );

/**
 * A cached permalink rule can outlive its post type during a module change.
 * Core drops the unknown variable and can redirect the single to the homepage.
 *
 * @param \WP $request Parsed WordPress request.
 */
function reject_stale_module_route( \WP $request ): void {
	if ( preg_match( '/^(sme_service|sme_project|sme_event)=/', $request->matched_query, $match ) && ! post_type_exists( $match[1] ) ) {
		$request->query_vars = array( 'error' => '404' );
	}
}
add_action( 'parse_request', __NAMESPACE__ . '\reject_stale_module_route' );

/**
 * Suppress saved core Query Loops for a disabled type.
 *
 * @param array     $query Query Loop parameters.
 * @param \WP_Block $block Block that consumes the query.
 */
function hide_disabled_module_query( array $query, \WP_Block $block ): array {
	$type = $block->context['query']['postType'] ?? '';
	if ( in_array( $type, array( 'sme_menu_item', 'sme_event', 'sme_testimonial', 'sme_accreditation', 'sme_faq' ), true ) || ( in_array( $type, array_column( module_types(), 'type' ), true ) && ! post_type_exists( $type ) ) ) {
		// Core falls back to blog posts when the requested type is unregistered.
		$query['post__in']            = array( 0 );
		$query['ignore_sticky_posts'] = true;
	}
	return $query;
}
add_filter( 'query_loop_block_query_vars', __NAMESPACE__ . '\hide_disabled_module_query', 10, 2 );

add_action(
	'admin_init',
	static function (): void {
		register_setting(
			'sme_content_modules',
			MODULE_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => __NAMESPACE__ . '\sanitize_modules',
				'default'           => array(),
			)
		);
	}
);

add_action(
	'admin_menu',
	static function (): void {
		$hook = add_options_page( __( 'Content modules', 'sme-core' ), __( 'Content modules', 'sme-core' ), 'manage_options', 'sme-modules', __NAMESPACE__ . '\module_settings_screen' );
		add_action(
			'load-' . $hook,
			static function (): void {
				enqueue_overview_styles();
			}
		);
	}
);

/**
 * Render a labelled native checkbox with a visible state and help text.
 *
 * @param string $key Option identifier.
 * @param string $label Setting name.
 * @param string $help Effect of changing the setting.
 * @param bool   $checked Current selection.
 * @param string $icon Dashicon name.
 */
function module_control( string $key, string $label, string $help, bool $checked, string $icon ): void {
	$is_module = isset( module_types()[ $key ] );
	$name      = $is_module ? MODULE_OPTION . '[]' : 'sme_features[' . $key . ']';
	?>
	<div class="sme-option">
		<?php if ( ! $is_module ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
		<?php endif; ?>
		<label>
			<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
			<span class="sme-option-name"><?php echo esc_html( $label ); ?></span>
			<input class="sme-toggle" type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $is_module ? $key : '1' ); ?>" aria-describedby="sme-help-<?php echo esc_attr( $key ); ?>" <?php checked( $checked ); ?>>
			<span class="sme-state" aria-hidden="true"><span><?php esc_html_e( 'Off', 'sme-core' ); ?></span><span><?php esc_html_e( 'On', 'sme-core' ); ?></span></span>
		</label>
		<p id="sme-help-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $help ); ?></p>
	</div>
	<?php
}

/**
 * Display the administrator-only module selection.
 */
function module_settings_screen(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have access to these settings.', 'sme-core' ), '', array( 'response' => 403 ) );
	}
	$enabled  = enabled_modules();
	$features = features();
	$modules  = module_types();
	?>
	<div class="wrap sme-admin sme-home sme-modules">
		<div class="sme-heading">
			<div>
				<span class="sme-site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
				<h1><?php esc_html_e( 'Content modules', 'sme-core' ); ?></h1>
				<p><?php esc_html_e( 'Choose what your team can manage and how they start their day in WordPress.', 'sme-core' ); ?></p>
			</div>
		</div>
		<form action="options.php" method="post">
			<?php settings_fields( 'sme_content_modules' ); ?>
			<input type="hidden" name="<?php echo esc_attr( MODULE_OPTION ); ?>[]" value="">
			<div class="sme-module-grid">
				<section class="sme-card">
					<h2><?php esc_html_e( 'Structured content', 'sme-core' ); ?></h2>
					<?php
					foreach ( $modules as $id => $definition ) {
						module_control( $id, $definition['labels']['name'], $definition['help'], in_array( $id, $enabled, true ), $definition['icon'] );
					}
					?>
					<p class="sme-module-note"><strong><?php esc_html_e( 'Before switching off', 'sme-core' ); ?></strong> <?php esc_html_e( 'Check links to these pages. Their public pages and editing screens will disappear until you switch the module back on. Saved content stays intact.', 'sme-core' ); ?></p>
				</section>
				<section class="sme-card">
					<h2><?php esc_html_e( 'Publishing and discussion', 'sme-core' ); ?></h2>
					<?php
					module_control( 'posts', __( 'Posts', 'sme-core' ), __( 'Let editors write news and articles. When off, only administrators can edit posts. Published articles stay online.', 'sme-core' ), $features['posts'], 'admin-post' );
					module_control( 'comments', __( 'Comments', 'sme-core' ), __( 'Allow discussion where enabled on individual pages and posts. Switching off closes new comments and pings across the site. Existing comments are kept.', 'sme-core' ), $features['comments'], 'admin-comments' );
					?>
					<p class="sme-module-note"><?php esc_html_e( 'Switching either off hides its menu for everyone. Administrators can still use these links.', 'sme-core' ); ?></p>
					<div class="sme-admin-links">
						<a href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>"><?php esc_html_e( 'Manage posts', 'sme-core' ); ?></a>
						<a href="<?php echo esc_url( admin_url( 'edit-comments.php' ) ); ?>"><?php esc_html_e( 'Review comments', 'sme-core' ); ?></a>
					</div>
				</section>
				<section class="sme-card sme-default">
					<h2><?php esc_html_e( 'Default dashboard', 'sme-core' ); ?></h2>
					<?php module_control( 'overview', __( 'Website overview', 'sme-core' ), __( 'Start administrators and page editors on Website overview. Switch off to open the standard WordPress dashboard instead.', 'sme-core' ), $features['overview'], 'dashboard' ); ?>
				</section>
			</div>
			<div class="sme-save">
				<?php submit_button( __( 'Save changes', 'sme-core' ), 'primary', 'submit', false ); ?>
				<button type="reset" class="button"><?php esc_html_e( 'Undo unsaved changes', 'sme-core' ); ?></button>
			</div>
		</form>
	</div>
	<?php
}
