<?php
namespace MiniStoreSEO;
defined( 'ABSPATH' ) || exit;

const GROUPS = [
    'General' => [ 'site' => 'Website name', 'defaultTitle' => 'Default title', 'description' => 'Default description',
        'locale' => 'Language and region (for example en_GB)' ],
    'Search appearance' => [ 'separator' => 'Separator', 'homeTemplate' => 'Homepage', 'pageTemplate' => 'Standard pages',
        'shopTemplate' => 'Catalogue', 'productTemplate' => 'Products', 'categoryTemplate' => 'Product categories' ],
    'Social sharing' => [ 'socialTitle' => 'Default sharing title', 'socialDescription' => 'Default sharing description', 'image' => 'Default sharing image' ],
    'Organisation' => [ 'logo' => 'Organisation logo' ],
    'Structured data' => [ 'country' => 'Policy country (two letters)', 'days' => 'Free postal returns window in days',
        'rate' => 'Universal delivery charge (£)', 'handling' => 'Handling days', 'transit' => 'Transit days' ],
    'Indexing and sitemaps' => [ 'hidden' => 'Exclude the entire storefront from search and sitemap' ],
];

function storefront() {
    return 'http://localhost:8898' === home_url() ? 'http://localhost:3000' : home_url();
}

function defaults() {
    $title = '%page_title% %separator% %site_name%';
    return [
        'site' => 'Mini Store', 'defaultTitle' => 'Ecommerce Portfolio Demo', 'locale' => 'en_GB', 'separator' => '|',
        'homeTemplate' => '%site_name% %separator% %page_title%', 'pageTemplate' => $title, 'shopTemplate' => $title,
        'productTemplate' => $title, 'categoryTemplate' => $title,
    ];
}

function clean( $key, $raw ) {
    if ( str_ends_with( $key, 'Template' ) && is_string( $raw ) ) {
        return mb_substr( trim( wp_strip_all_tags( $raw, true ) ), 0, 600 );
    }
    $value = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
    if ( '' === $value ) {
        return '';
    }
    if ( in_array( $key, [ 'image','logo' ], true ) ) {
        return ctype_digit( $value ) && image( $value ) ? $value : '';
    }
    if ( 'hidden' === $key ) {
        return '1' === $value ? '1' : '';
    }
    return mb_substr( $value, 0, 600 );
}

function validate( $data ) {
    foreach ( $data as $key => $value ) {
        if ( str_ends_with( $key, 'Template' ) ) {
            $tokens = [ '%site_name%', '%page_title%', '%separator%' ];
            if ( 'productTemplate' === $key ) {
                $tokens[] = '%product_name%';
            } elseif ( 'categoryTemplate' === $key ) {
                $tokens[] = '%category_name%';
            }
            if ( str_contains( str_replace( $tokens, '', $value ), '%' ) ||
                ! preg_match( '/%(page_title|site_name|product_name|category_name)%/', $value ) ) {
                return 'Use the listed title variables for the matching page type.';
            }
        }
    }
    if ( ! preg_match( '/^[a-z]{2,3}_[A-Z]{2}$/D', $data['locale'] ?? 'en_GB' ) ) {
        return 'Enter a locale such as en_GB.';
    }
    if ( ! in_array( $data['separator'] ?? '|', [ '|','–','-','·',':' ], true ) ) {
        return 'Choose a listed title separator.';
    }
    if ( isset( $data['country'] ) && ! isset( WC()->countries->get_countries()[ $data['country'] ] ) ) {
        return 'Choose a valid country code, for example GB.';
    }
    foreach ( [ 'days','handling','transit','rate' ] as $key ) {
        if ( isset( $data[$key] ) && ( empty( $data['country'] ) ||
            ! preg_match( 'rate' === $key ? '/^\d{1,4}(\.\d{1,2})?$/D' : '/^\d{1,3}$/D', $data[$key] )
            || ( 'days' === $key && (int) $data[$key] < 1 ) ) ) {
            return 'Supply a country, positive whole return days, whole delivery days and a non-negative charge where applicable.';
        }
    }
    $shipping = count( array_intersect( array_keys( $data ), [ 'rate','handling','transit' ] ) );
    if ( $shipping && ( 3 !== $shipping || get_option( 'ministore_rates' ) ) ) {
        return 'Only enter all three delivery values for an unconditional rate.';
    }
    return '';
}

function controls( $labels, $data ) {
    foreach ( $labels as $key => $label ) {
        if ( 'hidden' === $key && ! current_user_can( 'manage_options' ) ) {
            continue;
        }
        $value = esc_attr( $data[$key] ?? '' );
        $id = 'mini-' . $key;
        $attrs = 'id="' . $id . '" name="mini[' . $key . ']"';
        $target = in_array( $key, [ 'image','logo' ], true ) ? $id . '-choose' : $id;
        echo '<p><label for="' . $target . '"><strong>' . esc_html( $label ) . '</strong></label><br>';
        if ( in_array( $key, [ 'image','logo' ], true ) ) {
            echo '<input type="hidden" ' . $attrs . ' value="' . $value . '"><button type="button" id="' . $id . '-choose" class="button mini-pick" aria-label="Choose ' . esc_attr( $label ) . '">Choose image</button> ';
            echo '<button type="button" class="button-link mini-clear">Clear</button> <span role="status">' . esc_html( $value ? get_the_title( (int) $value ) : 'Automatic' ) . '</span>';
        } elseif ( 'hidden' === $key ) {
            echo '<input type="checkbox" ' . $attrs . ' value="1" ' . checked( $value, '1', false ) . '> Leave unticked to inherit the site policy.';
        } elseif ( 'separator' === $key ) {
            echo '<select ' . $attrs . '>';
            foreach ( [ '' => 'Automatic (|)', '|' => '|', '–' => '–', '-' => '-', '·' => '·', ':' => ':' ] as $symbol => $name ) {
                echo '<option value="' . esc_attr( $symbol ) . '" ' . selected( $value, $symbol, false ) . '>' . esc_html( $name ) . '</option>';
            }
            echo '</select>';
        } elseif ( str_contains( strtolower( $key ), 'description' ) ) {
            echo '<textarea rows="3" class="large-text" maxlength="600" ' . $attrs . ' placeholder="Automatic">' . esc_textarea( $data[$key] ?? '' ) . '</textarea>';
        } else {
            echo '<input class="large-text" maxlength="600" ' . $attrs . ' value="' . $value . '" placeholder="' . esc_attr( defaults()[$key] ?? 'Automatic' ) . '">';
        }
        echo '</p>';
    }
}

function url( $tab ) {
    return admin_url( 'admin.php?page=ministore-seo&section=' . $tab );
}

add_action( 'admin_menu', static function () {
    $hook = add_submenu_page( 'sme-business', 'Storefront SEO', 'SEO', 'manage_options', 'ministore-seo', __NAMESPACE__ . '\screen' );
    add_action( 'load-' . $hook, static function () {
        if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['mini'] ) || ! is_array( $_POST['mini'] ) ) {
            return;
        }
        $tab = sanitize_key( $_GET['section'] ?? '' );
        check_admin_referer( 'mini_' . $tab );
        if ( ! in_array( $tab, [ 'general','shop','help' ], true ) ) {
            wp_die( 'Invalid section.' );
        }
        $options = get_option( OPTION, [] );
        $labels = 'general' === $tab ? array_merge( ...array_values( GROUPS ) ) : FIELDS;
        $data = $options[$tab] ?? [];
        foreach ( $labels as $key => $label ) {
            if ( 'hidden' !== $key && ! isset( $_POST['mini'][$key] ) ) {
                continue;
            }
            unset( $data[$key] );
            $raw = wp_unslash( $_POST['mini'][$key] ?? '' );
            $value = clean( $key, $raw );
            if ( '' !== $value ) {
                $data[$key] = $value;
            } elseif ( $raw && in_array( $key, [ 'image','logo' ], true ) ) {
                add_settings_error( OPTION, 'image', 'Choose a public JPEG, PNG or WebP image.' );
                return;
            }
        }
        $error = validate( $data );
        if ( $error ) {
            add_settings_error( OPTION, 'invalid', $error );
            return;
        }
        $options[$tab] = $data;
        update_option( OPTION, $options, false );
        wp_safe_redirect( url( $tab ) . '&saved=1' );
        exit;
    } );
}, 30 );

function overview( $options ) {
    $business = organisation();
    echo '<h2>Store health</h2><ul class="ul-disc">';
    $raw = function_exists( 'SMECore\\public_business' ) ? \SMECore\public_business() : [];
    if ( ! empty( $raw['local_type'] ) && empty( $business['locations'] ) ) {
        echo '<li>Warning ? <a href="admin.php?page=sme-business">Complete the visiting address or remove the local business type</a>.</li>';
    }
    $items = [
        [ empty( $options['general'] ) ? 'Automatic defaults in use' : 'Custom settings saved', url( 'general' ) ],
        [ ! empty( $business['name'] ) && ( ! empty( $business['email'] ) || ! empty( $business['phone'] ) ) ? 'Public contact supplied' : 'Review your name and contact details', admin_url( 'admin.php?page=sme-business' ) ],
        [ image( $options['general']['image'] ?? 0 ) ? 'Custom sharing image' : 'Automatic sharing image • optionally add your own', url( 'general' ) . '#mini-image-choose' ],
        [ 'Check the storefront sitemap', storefront() . '/sitemap.xml' ],
    ];
    echo '<li>' . ( ! empty( $options['general']['hidden'] ) || 'production' !== wp_get_environment_type() ? 'Indexing restricted' : 'Check the deployment indexing gate in robots.txt' ) . '</li>';
    foreach ( $items as [$label,$href] ) {
        echo '<li><a href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a></li>';
    }
    echo '</ul><h2>Content checks</h2><p>Review these suggestions from up to 20 recently edited products and 20 active categories.</p>';
    $issues = [];
    foreach ( get_posts( [ 'post_type' => 'product', 'numberposts' => 20, 'orderby' => 'modified' ] ) as $post ) {
        $missing = [];
        if ( ! trim( wp_strip_all_tags( $post->post_excerpt . $post->post_content ) ) ) {
            $missing[] = 'description';
        }
        if ( ! has_post_thumbnail( $post ) ) {
            $missing[] = 'image';
        }
        if ( $missing ) {
            $issues[get_edit_post_link( $post->ID )] = $post->post_title . ' • add ' . implode( ' and ', $missing );
        }
    }
    $terms = get_terms( [ 'taxonomy' => 'product_cat', 'number' => 20 ] );
    foreach ( is_wp_error( $terms ) ? [] : $terms as $term ) {
        if ( ! $term->description ) {
            $issues[get_edit_term_link( $term->term_id )] = $term->name . ' • optional category introduction';
        }
    }
    if ( $issues ) {
        echo '<details><summary style="cursor:pointer">' . count( $issues ) . ' optional improvements</summary><ul class="ul-disc">';
    }
    foreach ( $issues as $link => $label ) {
        echo '<li><a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a></li>';
    }
    echo $issues ? '</ul></details>' : '<p>No gaps found in this sample.</p>';
}

function screen() {
    $tabs = [ 'overview' => 'Overview', 'general' => 'Settings', 'home' => 'Homepage', 'shop' => 'Catalogue', 'help' => 'Help page' ];
    $tab = sanitize_key( $_GET['section'] ?? 'overview' );
    $options = get_option( OPTION, [] );
    echo '<div class="wrap" style="max-width:780px"><h1>Storefront SEO</h1>';
    if (function_exists('MiniInsights\url') && current_user_can('view_website_insights') && \MiniInsights\allow('search')) {
        echo '<p><a href="'.esc_url(\MiniInsights\url('search')).'">View search performance</a></p>';
    }
    settings_errors( OPTION );
    if ( isset( $_GET['saved'] ) && empty( $_POST ) ) {
        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
    }
    echo '<nav aria-label="SEO sections" class="nav-tab-wrapper">';
    foreach ( $tabs as $key => $label ) {
        echo '<a class="nav-tab' . ( $tab === $key ? ' nav-tab-active" aria-current="page' : '' ) . '" href="' . esc_url( url( $key ) ) . '">' . esc_html( $label ) . '</a>';
    }
    echo '</nav><p>Leave a field blank to use automatic values. Clear a single field and save to restore its default.</p>';
    if ( 'home' === $tab ) {
        echo '<p>Use the Search appearance panel in the Home editor. Changes publish with the page.</p><a class="button button-primary" href="' . esc_url( get_edit_post_link( \MiniStoreContent\home_id() ) ) . '">Edit homepage SEO</a>';
    } elseif ( in_array( $tab, [ 'general','shop','help' ], true ) ) {
        echo '<form method="post">';
        wp_nonce_field( 'mini_' . $tab );
        $groups = GROUPS;
        if ( 'general' !== $tab ) {
            $groups = [ $tabs[$tab] => FIELDS ];
        }
        foreach ( $groups as $name => $labels ) {
            echo '<section class="card" style="max-width:none"><h2>' . esc_html( $name ) . '</h2>';
            if ( 'Search appearance' === $name ) {
                echo '<p>Use %site_name%, %separator% and %page_title%. The product page title includes price. Use %product_name% or %category_name% in the matching template for just the name.</p>';
            } elseif ( 'Organisation' === $name ) {
                echo '<p><a href="admin.php?page=sme-business">Business details</a> supplies the public name, contacts, profiles and verified premises. Only choose a local type if customers visit.</p>';
            } elseif ( 'Structured data' === $name ) {
                echo '<p>Optional store-wide policies. Enter only verified terms that apply to every product. These will appear on Help. Leave blank for exceptions or variable times. Checkout is unaffected.</p>';
                if ( get_option( 'ministore_rates' ) ) {
                    echo '<p>Delivery depends on basket value. A flat price cannot be published.</p>';
                    unset( $labels['rate'], $labels['handling'], $labels['transit'] );
                }
            } elseif ( 'Indexing and sitemaps' === $name ) {
                echo '<p>Search engines are asked to skip local and preview sites. Production also needs deployment approval. WordPress itself stays excluded.</p>';
            } elseif ( 'Catalogue' === $name ) {
                echo '<p>Edit individual <a href="edit.php?post_type=product">products</a> or <a href="edit-tags.php?taxonomy=product_cat&amp;post_type=product">categories</a> for specific overrides.</p>';
            }
            controls( $labels, $options[$tab] ?? [] );
            echo '</section>';
        }
        submit_button();
        echo '</form>';
    } else {
        overview( $options );
    }
    echo '</div>';
}
