<?php
/**
 * Per-site editing and discussion controls.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/** Preserve WordPress behaviour on upgrades without an explicit choice. */
function features(): array {
	$defaults = apply_filters( 'sme_feature_defaults', get_option( BRIEF_OPTION, array() )['features'] ?? array() );
	return get_option( 'sme_features', array() ) + $defaults + array(
		'posts'    => true,
		'comments' => true,
		'overview' => false,
	);
}

add_action(
	'admin_init',
	static function (): void {
		register_setting(
			'sme_content_modules',
			'sme_features',
			array(
				'type'              => 'array',
				'sanitize_callback' => static function ( $input ): array {
					$output = get_option( 'sme_features', array() );
					if ( ! is_array( $input ) ) {
						return $output;
					}
					foreach ( array( 'posts', 'comments', 'overview' ) as $key ) {
						if ( array_key_exists( $key, $input ) && in_array( $input[ $key ], array( '0', '1', false, true ), true ) ) {
							$output[ $key ] = (bool) $input[ $key ];
						}
					}
					return $output;
				},
			)
		);
	}
);

add_action(
	'init',
	static function (): void {
		if ( ! features()['comments'] ) {
			add_filter( 'comments_open', '__return_false', 100 );
			add_filter( 'pings_open', '__return_false', 100 );
			add_filter( 'feed_links_show_comments_feed', '__return_false' );
			add_filter( 'pre_comment_approved', static fn() => new \WP_Error( 'discussion_closed', __( 'Discussion is closed.', 'sme-core' ), 403 ), 100 );
			foreach ( get_post_types() as $type ) {
				remove_post_type_support( $type, 'comments' );
				remove_post_type_support( $type, 'trackbacks' );
			}
		}
	},
	100
);

// Restrict the native post type without revoking shared media and block capabilities.
add_filter(
	'register_post_type_args',
	static function ( array $args, string $type ): array {
		if ( 'post' === $type && ! features()['posts'] ) {
			foreach ( array( 'edit_posts', 'create_posts', 'publish_posts', 'delete_posts', 'edit_others_posts', 'edit_published_posts', 'delete_others_posts', 'delete_published_posts', 'edit_private_posts', 'delete_private_posts' ) as $cap ) {
				$args['capabilities'][ $cap ] = 'manage_options';
			}
		}
		return $args;
	},
	20,
	2
);

add_action(
	'admin_menu',
	static function (): void {
		if ( ! features()['posts'] ) {
			global $menu;
			foreach ( $menu as $entry ) {
				if ( 'menu-posts' === ( $entry[5] ?? '' ) ) {
					remove_menu_page( $entry[2] );
				}
			}
		}
		if ( ! features()['comments'] ) {
			remove_menu_page( 'edit-comments.php' );
			// Administrators can still moderate existing comments from Content modules.
			if ( current_user_can( 'manage_options' ) ) {
				return;
			}
			foreach ( array( 'load-edit-comments.php', 'load-comment.php' ) as $hook ) {
				add_action( $hook, static fn() => wp_die( esc_html__( 'Discussion is closed.', 'sme-core' ), '', 403 ) );
			}
		}
	},
	100
);

add_action(
	'admin_bar_menu',
	static function ( \WP_Admin_Bar $bar ): void {
		if ( ! features()['posts'] ) {
			$bar->remove_node( 'new-post' );
		}
		if ( ! features()['comments'] ) {
			$bar->remove_node( 'comments' );
		}
	},
	100
);

/** Whether the current user lands on Website overview instead of Dashboard Home. */
function uses_overview_dashboard(): bool {
	return features()['overview'] && current_user_can( 'edit_pages' );
}

add_action(
	'load-index.php',
	static function (): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only dashboard navigation.
		if ( uses_overview_dashboard() && ! isset( $_GET['page'] ) ) {
			wp_safe_redirect( admin_url( 'index.php?page=sme-website' ) );
			exit;
		}
	}
);

add_action(
	'wp_dashboard_setup',
	static function (): void {
		if ( ! features()['posts'] ) {
			remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
		}
		if ( ! features()['posts'] || ! features()['comments'] ) {
			remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
		}
	}
);
