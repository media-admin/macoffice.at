<?php
/**
 * WooCommerce Theme Integration
 * 
 * @package Custom_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

// Gesamte Datei nur laden wenn WooCommerce aktiv ist
if ( ! class_exists( 'WooCommerce' ) ) return;

/**
 * Disable default WooCommerce styles
 */
add_filter('woocommerce_enqueue_styles', '__return_empty_array');

/**
 * Custom WooCommerce wrapper
 */
remove_action('woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10);
remove_action('woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10);

add_action('woocommerce_before_main_content', function() {
    echo '<div class="container"><div class="woocommerce-wrapper">';
});

add_action('woocommerce_after_main_content', function() {
    echo '</div></div>';
});

/**
 * Customize products per page
 */
add_filter('loop_shop_per_page', function($cols) {
    return 12; // 12 products per page
}, 20);

/**
 * Customize products per row
 */
add_filter('loop_shop_columns', function($cols) {
    return 5; // 5 columns (das Raster in woocommerce/_woocommerce.scss reduziert je nach Breite auf 4, 3 und 2)
});

/**
 * Customize related products
 */
add_filter('woocommerce_output_related_products_args', function($args) {
    $args['posts_per_page'] = 3;
    $args['columns'] = 3;
    return $args;
});

/**
 * Breadcrumbs ("Startseite > Produkte") wie auf der bisherigen Seite, vor dem Seiteninhalt (Priorität 5: vor dem Wrapper).
 * Die Funktion medialab_breadcrumbs() des Kits gibt es in diesem Projekt nicht, deshalb die WooCommerce-Brotkrumen.
 */
remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);

/**
 * Brotkrumen-Zeile im Container. Auch von woocommerce/single-product.php genutzt (dort läuft woocommerce_before_main_content nicht).
 */
function macoffice_wc_breadcrumb() {
    echo '<div class="breadcrumb-bar"><div class="container">';
    woocommerce_breadcrumb(array(
        'delimiter'   => '<span class="woocommerce-breadcrumb__sep" aria-hidden="true">&gt;</span>',
        'wrap_before' => '<nav class="woocommerce-breadcrumb breadcrumbs" aria-label="' . esc_attr__('Brotkrumen', 'macoffice') . '">',
        'wrap_after'  => '</nav>',
        'home'        => __('Startseite', 'macoffice'),
    ));
    echo '</div></div>';
}
add_action('woocommerce_before_main_content', 'macoffice_wc_breadcrumb', 5);

/**
 * "Produkte" nach "Startseite" auf Produkt-, Kategorie- und Schlagwortseiten. WooCommerce ergänzt die Shop-Seite nur,
 * wenn die Permalink-Basis der Produkte ihren Slug enthält, und das hängt von den Einstellungen der Installation ab.
 */
add_filter( 'woocommerce_get_breadcrumb', function ( $crumbs ) {
    if ( ! is_product() && ! is_product_category() && ! is_product_tag() ) {
        return $crumbs;
    }

    $page    = get_page_by_path( 'produkte' );
    $page_id = $page ? $page->ID : wc_get_page_id( 'shop' );
    if ( $page_id <= 0 ) {
        return $crumbs;
    }

    $title = get_the_title( $page_id );
    $url   = get_permalink( $page_id );
    foreach ( $crumbs as $crumb ) {
        if ( ( $crumb[0] ?? '' ) === $title || untrailingslashit( $crumb[1] ?? '' ) === untrailingslashit( $url ) ) {
            return $crumbs;
        }
    }

    array_splice( $crumbs, 1, 0, array( array( $title, $url ) ) );
    return $crumbs;
} );

/**
 * Unterkategorien auf Kategorieseiten (wie auf der bisherigen Seite): Kacheln mit den direkten Unterkategorien
 * über Ergebnisanzahl, Sortierung und Produktliste. Die Produkte der Unterkategorien stehen weiterhin in der Liste
 * (WooCommerce schließt sie in die Abfrage ein). Nur auf der ersten Seite der Liste.
 *
 * WooCommerce selbst gibt Unterkategorien nur aus, wenn die Einstellung "Anzeige der Kategorieseite" auf
 * "Unterkategorien" oder "Beides" steht, dann als Kacheln mitten im Produktraster. Der Filter schaltet das ab,
 * damit sie nicht doppelt erscheinen.
 */
add_filter( 'pre_option_woocommerce_category_archive_display', '__return_empty_string' );

function macoffice_wc_subcategories() {
    if ( ! is_product_category() || is_paged() ) {
        return;
    }

    $current = get_queried_object();
    if ( ! $current || empty( $current->term_id ) ) {
        return;
    }

    $terms = get_terms( array(
        'taxonomy'   => 'product_cat',
        'parent'     => (int) $current->term_id,
        'hide_empty' => true,
        'pad_counts' => true, // zählt die Produkte tieferer Ebenen mit
        'orderby'    => 'name',
        'order'      => 'ASC',
    ) );

    if ( is_wp_error( $terms ) || empty( $terms ) ) {
        return;
    }

    echo '<nav class="product-subcategories" aria-label="' . esc_attr__( 'Unterkategorien', 'macoffice' ) . '"><ul class="product-subcategories__list">';
    foreach ( $terms as $term ) {
        $link = get_term_link( $term );
        if ( is_wp_error( $link ) ) {
            continue;
        }
        printf(
            '<li class="product-subcategories__item"><a class="product-subcategories__link" href="%s"><span class="product-subcategories__title">%s</span></a></li>',
            esc_url( $link ),
            esc_html( $term->name )
        );
    }
    echo '</ul></nav>';
}
add_action( 'woocommerce_before_shop_loop', 'macoffice_wc_subcategories', 5 );

/**
 * Custom Add to Cart button text
 */
add_filter('woocommerce_product_single_add_to_cart_text', function($text) {
    return __('In den Warenkorb', 'macoffice');
});
add_filter('woocommerce_product_add_to_cart_text', function($text, $product) {
    if (!$product || !is_a($product, 'WC_Product')) {
        return $text;
    }
    
    if ($product->is_type('simple')) {
        return __('Kaufen', 'macoffice');
    }
    
    return $text;
}, 10, 2);

/**
 * Custom sale badge
 */
add_filter('woocommerce_sale_flash', function($html, $post, $product) {
    $percentage = '';
    
    if ($product->is_type('variable')) {
        $percentages = array();
        
        $prices = $product->get_variation_prices();
        
        foreach ($prices['price'] as $key => $price) {
            if ($prices['regular_price'][$key] !== $price) {
                $percentages[] = round((($prices['regular_price'][$key] - $price) / $prices['regular_price'][$key]) * 100);
            }
        }
        
        if (!empty($percentages)) {
            $percentage = max($percentages) . '%';
        }
    } elseif ($product->is_on_sale()) {
        $regular_price = $product->get_regular_price();
        $sale_price = $product->get_sale_price();
        
        if ($regular_price && $sale_price) {
            $percentage = round((($regular_price - $sale_price) / $regular_price) * 100) . '%';
        }
    }
    
    return $percentage ? '<span class="onsale">-' . $percentage . '</span>' : $html;
}, 10, 3);

/**
 * Custom currency symbol
 */
add_filter('woocommerce_currency_symbol', function($currency_symbol, $currency) {
    switch ($currency) {
        case 'EUR':
            $currency_symbol = '€';
            break;
    }
    return $currency_symbol;
}, 10, 2);

/**
 * Remove default sorting dropdown (we'll add custom)
 */
remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);

/**
 * Remove result count
 */
remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);

/**
 * Custom pagination
 */
remove_action('woocommerce_after_shop_loop', 'woocommerce_pagination', 10);

add_action( 'woocommerce_after_shop_loop', function () {
    global $wp_query;

    if ( $wp_query->max_num_pages <= 1 ) return;

    echo '<nav class="woocommerce-pagination" aria-label="' . esc_attr__( 'Seitennavigation', 'macoffice' ) . '">';

    echo paginate_links( [
        'base'      => esc_url_raw( str_replace( 999999999, '%#%', get_pagenum_link( 999999999, false ) ) ),
        'format'    => '?paged=%#%',
        'add_args'  => false,
        'current'   => max( 1, get_query_var( 'paged' ) ),
        'total'     => $wp_query->max_num_pages,
        // ✅ WCAG 2.4.4: Screenreader-Text für Pfeil-Links
        'prev_text' => '<span aria-hidden="true">&larr;</span><span class="screen-reader-text">' . __( 'Vorherige Seite', 'macoffice' ) . '</span>',
        'next_text' => '<span aria-hidden="true">&rarr;</span><span class="screen-reader-text">' . __( 'Nächste Seite', 'macoffice' ) . '</span>',
        'type'      => 'list',
        'end_size'  => 3,
        'mid_size'  => 3,
    ] );

    echo '</nav>';
} );

/**
 * Disable WooCommerce scripts on non-shop pages
 */
add_action('wp_enqueue_scripts', function() {
    if (function_exists("is_woocommerce") && !is_woocommerce() && !is_cart() && !is_checkout()) {
        // Dequeue WooCommerce styles
        wp_dequeue_style('woocommerce-general');
        wp_dequeue_style('woocommerce-layout');
        wp_dequeue_style('woocommerce-smallscreen');
        
        // Dequeue WooCommerce scripts
        wp_dequeue_script('wc-cart-fragments');
        wp_dequeue_script('woocommerce');
        wp_dequeue_script('wc-add-to-cart');
    }
}, 99);

/**
 * Optimize cart fragments
 */
add_filter('woocommerce_add_to_cart_fragments', function($fragments) {
    // Only update what's necessary
    ob_start();
    ?>
    <span class="cart-count"><?php echo WC()->cart->get_cart_contents_count(); ?></span>
    <?php
    $fragments['.cart-count'] = ob_get_clean();
    
    return $fragments;
});

/**
 * Disable cart fragments on non-WC pages
 */
add_action('wp_enqueue_scripts', function() {
    if (function_exists("is_woocommerce") && !is_woocommerce() && !is_cart() && !is_checkout()) {
        wp_dequeue_script('wc-cart-fragments');
    }
}, 100);

// Kein Standard-Sidebar-Fallback unter den WooCommerce-Archiven (Shop, Kategorie, Produktsuche):
// WooCommerce ruft get_sidebar('shop') auf, und ohne sidebar.php im Theme laedt WordPress theme-compat/sidebar.php
// (Suchfeld, "Seiten", "Archiv", "Kategorien" ungestylt unter den Produktlisten, dazu eine "deprecated"-Meldung).
// Eigene Sidebar-Systeme des Themes: ajax-filters__sidebar, media-lab-woocommerce filter-bar.php.
add_action( 'wp', function () {
    // Eigene sidebar.php des Themes (nicht locate_template: das findet auch wp-includes/theme-compat/sidebar.php)
    if ( ! file_exists( get_stylesheet_directory() . '/sidebar.php' ) && ! file_exists( get_template_directory() . '/sidebar.php' ) ) {
        remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
    }
} );


// Produktgalerie: kein automatisches Vergrößern beim Darüberfahren (Hover-Zoom).
// Vergrößert wird nur über die Lupe oben rechts (Lightbox, Theme-Support wc-product-gallery-lightbox bleibt).
// Der Theme-Support wird auch vom Plugin media-lab-woocommerce gesetzt (after_setup_theme, Priorität 10), daher später entfernen.
add_action( 'after_setup_theme', function () {
    remove_theme_support( 'wc-product-gallery-zoom' );
}, 99 );
add_filter( 'woocommerce_single_product_zoom_enabled', '__return_false' );
