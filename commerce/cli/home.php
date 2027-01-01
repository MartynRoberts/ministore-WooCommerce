<?php
if ( ! ministore_local_shop() || ! get_option( 'ministore_fixture_v1' ) ) {
    WP_CLI::error( 'Expected a local MiniStore fixture.' );
}
$page = \MiniStoreContent\provision_home();
if ( is_wp_error( $page ) ) {
    WP_CLI::error( $page );
}
WP_CLI::success( 'MiniStore Home page ' . $page );
