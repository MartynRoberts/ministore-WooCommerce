<?php
/** Plugin Name: MiniStore admin navigation */
namespace MiniStoreNavigation;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', static function () {
    // SME Core adds a shortcut when the site has a static WordPress front page.
    if ( function_exists( 'SMECore\homepage_editor_url' ) ) {
        $shortcut = esc_url( \SMECore\homepage_editor_url() );
        if ( $shortcut ) {
            remove_menu_page( $shortcut );
        }
    }

    add_filter( 'custom_menu_order', '__return_true', 100 );
    add_filter( 'menu_order', __NAMESPACE__ . '\sidebar_order', 100 );
}, 120 );

function sidebar_order( array $order ): array {
    global $menu;

    // WordPress has already checked access. Keep the original rows and submenus.
    $separators = [];
    $visible = [];
    foreach ( $menu as $item ) {
        if ( str_contains( $item[4] ?? '', 'wp-menu-separator' ) ) {
            $separators[] = $item[2];
        } else {
            $visible[] = $item[2];
        }
    }
    $items = array_unique( array_merge( array_intersect( $order, $visible ), $visible ) );

    $modules = [ 'edit.php?post_type=sme_faq' ];
    if ( function_exists( 'SMECore\module_types' ) ) {
        foreach ( \SMECore\module_types() as $module ) {
            $modules[] = 'edit.php?post_type=' . $module['type'];
        }
    }

    $commerce = [ 'woocommerce', 'edit.php?post_type=product' ];
    foreach ( $items as $slug ) {
        if ( str_starts_with( $slug, 'admin.php?page=wc-settings&tab=checkout' ) ) {
            $commerce[] = $slug;
        }
    }
    $commerce[] = 'wc-admin&path=/analytics/overview';
    $commerce[] = 'woocommerce-marketing';

    $groups = [
        [ 'index.php', 'website-insights' ],
        [ 'mini-home', 'edit.php?post_type=page', 'edit.php', 'edit-comments.php' ],
        array_unique( $modules ),
        [ 'upload.php' ],
        [ 'sme-business' ],
    ];
    $admin = [ 'themes.php', 'plugins.php', 'users.php', 'profile.php', 'tools.php', 'options-general.php' ];
    // Keep extensions in their filtered order, between WooCommerce and administration.
    $extensions = array_diff( $items, $commerce, $admin, ...$groups );
    $groups[] = array_merge( $commerce, $extensions );
    $groups[] = $admin;

    $result = [];
    foreach ( $groups as $index => $group ) {
        $links = array_intersect( $group, $items );
        if ( ! $links ) {
            continue;
        }
        if ( $result ) {
            $separator = array_shift( $separators );
            if ( ! $separator ) {
                // WordPress has no registration helper for native separator rows.
                $separator = 'separator-ministore-' . $index;
                $menu[] = [ '', 'read', $separator, '', 'wp-menu-separator' ];
            }
            $result[] = $separator;
        }
        $result = array_merge( $result, $links );
    }
    foreach ( $separators as $unused ) {
        remove_menu_page( $unused );
    }
    return $result;
}
