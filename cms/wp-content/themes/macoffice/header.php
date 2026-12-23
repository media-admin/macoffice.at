<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php wp_head(); ?>
    <style id="ml-header-height">
        /*
         * --header-height: CSS-Variable für Hero-Offset und ähnliche Layouts.
         * Fallback-Wert greift bis JS nach window.load die exakte Höhe setzt.
         * Layouts die diese Variable nutzen: Hero-Image, Sticky-Elemente etc.
         */
        :root {
            --header-height: 80px;
        }

        /* Hero: margin-top mit Variable – überschreibt fixen Wert im Theme */
        .hero-image {
            margin-top: calc(-1 * var(--header-height));
        }

        /* site-main: kein overflow-clipping wenn Hero direkt darunter liegt */
        .site-main:has(> .hero-image:first-child) {
            padding-top: 0 !important;
            overflow: visible !important;
        }

        /* Hero-Content: Padding-top = Header-Höhe, damit Inhalt nicht dahinter verschwindet */
        .hero-image--vpos-bottom .hero-image__content {
            padding-top: var(--header-height);
            box-sizing: border-box;
        }
    </style>
    <style id="ml-cf7-fixes">
        /*
         * CF7 Select-Fix: Theme-Bug – padding:24px 32px + height:48px (border-box)
         * ergibt 0px Content-Bereich → Select-Text wird nicht dargestellt.
         * Fix: vertikales Padding entfernen, Text per line-height zentrieren.
         */
        .wpcf7-form-control.wpcf7-select,
        .wpcf7 select {
            -webkit-appearance:      none !important;
            appearance:              none !important;
            color:                   var(--color-text) !important;
            -webkit-text-fill-color: var(--color-text) !important;
            padding-top:             0 !important;
            padding-bottom:          0 !important;
            line-height:             44px !important;
        }

        /* CF7 Datumsfeld: Format-Platzhalter lesbar in iOS/Safari */
        .wpcf7 input[type="date"]::-webkit-datetime-edit {
            color:                   var(--color-text-muted) !important;
            -webkit-text-fill-color: var(--color-text-muted) !important;
        }
    </style>
    <script>
        // Theme sofort setzen – verhindert Flash of wrong theme
        (function() {
            var stored = localStorage.getItem('theme-preference');
            var theme = stored
                ? stored
                : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', theme);
        })();
    </script>
    <script>
        /*
         * --header-height dynamisch setzen.
         * Läuft nach window.load (nicht DOMContentLoaded), damit Fonts und
         * das ACF-Logo vollständig geladen sind und offsetHeight korrekt ist.
         * Auch bei Resize neu berechnen (Orientierungswechsel, Admin-Bar).
         */
        (function() {
            function setHeaderHeight() {
                var h = document.querySelector('.site-header');
                if (h) {
                    document.documentElement.style.setProperty(
                        '--header-height', h.offsetHeight + 'px'
                    );
                }
            }
            window.addEventListener('load', setHeaderHeight);
            window.addEventListener('resize', setHeaderHeight, { passive: true });
        })();
    </script>
</head>
<body <?php body_class(); ?>>

<?php wp_body_open(); ?>

<a class="skip-link" href="#main-content">
    <?php esc_html_e( 'Zum Inhalt springen', 'macoffice' ); ?>
</a>

<div id="page" class="site">

<?php
// ── Scroll Progress Bar ───────────────────────────────────────────────────
// Sichtbarkeit per ACF gesteuert (Agency Core → Logo / Globale Einstellungen)
if ( function_exists('get_field') && get_field('scroll_progress_enabled', 'option') ) :
    $scope = get_field('scroll_progress_scope', 'option') ?: 'single';
    $show_progress = match($scope) {
        'singular' => is_singular(),
        'all'      => true,
        default    => is_single(),
    };
    if ( $show_progress ) : ?>
<div
    class="scroll-progress"
    role="progressbar"
    aria-valuemin="0"
    aria-valuemax="100"
    aria-valuenow="0"
    aria-label="<?php esc_attr_e('Lesefortschritt', 'macoffice'); ?>"
></div>
<?php endif; endif; ?>

<?php
/**
 * Top Header (über dem Main Header)
 * Wird nur ausgegeben, wenn in Agency Core Settings aktiviert.
 */
if ( function_exists( 'get_field' ) && get_field( 'top_header_enable', 'option' ) ) :
    $th_address = get_field( 'top_header_address', 'option' );
    $th_hours   = get_field( 'top_header_hours',   'option' );
    $th_phone   = get_field( 'top_header_phone',   'option' );
    $th_email   = get_field( 'top_header_email',   'option' );
    $th_social  = get_field( 'top_header_social',  'option' );
    $th_style   = get_field( 'top_header_style',   'option' );

    // Adresse und Öffnungszeiten führen auf „Über uns“ (Slug ueber-uns; per Filter änderbar)
    $th_about_page = get_page_by_path( 'ueber-uns' );
    $th_about_url  = apply_filters( 'macoffice_about_url', $th_about_page ? get_permalink( $th_about_page ) : home_url( '/ueber-uns/' ) );

    $bg_class     = 'top-header--' . esc_attr( $th_style['background'] ?? 'primary' );
    $mobile_class = 'top-header--mobile-' . esc_attr( $th_style['mobile'] ?? 'toggle' );

    // ── Kontakt-Render-Map ────────────────────────────────────────────────────
    $th_renderers = [

        'address' => function () use ( $th_address, $th_about_url ) {
            if ( empty( $th_address['enable'] ) || ( empty( $th_address['street'] ) && empty( $th_address['city'] ) ) ) return;
            ?>
            <span class="top-header__item top-header__address">
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <a href="<?php echo esc_url( $th_about_url ); ?>">
                    <?php echo esc_html( trim( ( $th_address['street'] ?? '' ) . ', ' . ( $th_address['city'] ?? '' ), ', ' ) ); ?>
                </a>
            </span>
            <?php
        },

        'hours' => function () use ( $th_hours, $th_about_url ) {
            if ( empty( $th_hours['enable'] ) || empty( $th_hours['text'] ) ) return;

            // Status-Punkt (grün / orange / rot): Startzustand serverseitig, danach laufend per JS (opening-hours.js)
            $slots  = macoffice_parse_opening_hours( (string) $th_hours['text'] );
            $closed = $slots ? macoffice_closed_dates() : array();
            $labels = macoffice_opening_labels();
            $status = $slots ? macoffice_opening_status( $slots, $closed ) : '';
            $data   = $slots ? wp_json_encode( array( 'slots' => $slots, 'closed' => $closed, 'labels' => $labels, 'tz' => MACOFFICE_HOURS_TZ, 'soon' => (int) apply_filters( 'macoffice_opening_soon_minutes', 15 ) ) ) : '';
            ?>
            <span class="top-header__item top-header__hours"<?php echo $slots ? ' data-opening-hours="' . esc_attr( $data ) . '"' : ''; ?>>
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <a href="<?php echo esc_url( $th_about_url ); ?>">
                    <?php echo esc_html( $th_hours['text'] ); ?>
                    <?php if ( $slots ) : ?>
                        <span class="opening-status opening-status--<?php echo esc_attr( $status ); ?>" role="img" aria-label="<?php echo esc_attr( $labels[ $status ] ); ?>" title="<?php echo esc_attr( $labels[ $status ] ); ?>" data-opening-status></span>
                    <?php endif; ?>
                </a>
            </span>
            <?php
        },

        'phone' => function () use ( $th_phone ) {
            if ( empty( $th_phone['enable'] ) || empty( $th_phone['number'] ) ) return;
            ?>
            <span class="top-header__item top-header__phone">
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.53 2 2 0 0 1 3.6 1.37h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                <a href="tel:<?php echo esc_attr( preg_replace( '/\s+/', '', $th_phone['number'] ) ); ?>">
                    <?php echo esc_html( ! empty( $th_phone['display'] ) ? $th_phone['display'] : $th_phone['number'] ); ?>
                </a>
            </span>
            <?php
        },

        'email' => function () use ( $th_email ) {
            if ( empty( $th_email['enable'] ) || empty( $th_email['address'] ) ) return;
            ?>
            <span class="top-header__item top-header__email">
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                <a href="mailto:<?php echo esc_attr( $th_email['address'] ); ?>" data-modal-trigger="email-info-modal">
                    <?php echo esc_html( $th_email['address'] ); ?>
                </a>
            </span>
            <?php
        },

    ];

    // ── Social-Link-Map (Daten) ───────────────────────────────────────────────
    $social_links = [
        'facebook'  => [ 'label' => 'Facebook',   'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>' ],
        'instagram' => [ 'label' => 'Instagram',  'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>' ],
        'linkedin'  => [ 'label' => 'LinkedIn',   'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/></svg>' ],
        'twitter'   => [ 'label' => 'X / Twitter','icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>' ],
        'youtube'   => [ 'label' => 'YouTube',    'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M22.54 6.42a2.78 2.78 0 0 0-1.95-1.96C18.88 4 12 4 12 4s-6.88 0-8.59.46a2.78 2.78 0 0 0-1.95 1.96A29 29 0 0 0 1 12a29 29 0 0 0 .46 5.58A2.78 2.78 0 0 0 3.41 19.54C5.12 20 12 20 12 20s6.88 0 8.59-.46a2.78 2.78 0 0 0 1.95-1.96A29 29 0 0 0 23 12a29 29 0 0 0-.46-5.58z"/><polygon points="9.75,15.02 15.5,12 9.75,8.98 9.75,15.02" style="fill:var(--color-white)"/></svg>' ],
        'xing'      => [ 'label' => 'Xing',       'icon' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M18.188 0c-.517 0-.741.325-.927.66 0 0-7.455 13.224-7.702 13.657.015.024 4.919 9.023 4.919 9.023.17.308.436.66.967.66h3.454c.211 0 .375-.078.463-.22.089-.151.089-.346-.009-.536l-4.879-8.916c-.004-.006-.004-.016 0-.022L22.139.756c.095-.191.097-.387.006-.535C22.056.078 21.894 0 21.686 0h-3.498zM3.648 4.74c-.211 0-.385.074-.473.216-.09.149-.078.339.02.531l2.34 4.05c.004.01.004.016 0 .021L1.86 16.051c-.099.188-.093.381 0 .529.085.142.239.234.45.234h3.461c.518 0 .766-.348.945-.667l3.734-6.609-2.378-4.155c-.172-.315-.434-.659-.962-.659H3.648v.016z"/></svg>' ],
    ];

    // ── Reihenfolgen aus Plugin-Settings ─────────────────────────────────────
    $th_order     = function_exists( 'medialab_get_top_header_order' )
        ? medialab_get_top_header_order()
        : array_keys( $th_renderers );

    $social_order = function_exists( 'medialab_get_top_header_social_order' )
        ? medialab_get_top_header_social_order()
        : array_keys( $social_links );
?>
<div class="top-header <?php echo $bg_class . ' ' . $mobile_class; ?>" role="complementary" aria-label="Kontaktinformationen">
    <div class="top-header__inner container">

        <div class="top-header__contact">
            <?php foreach ( $th_order as $key ) {
                if ( isset( $th_renderers[ $key ] ) ) $th_renderers[ $key ]();
            } ?>
            <?php $mo_extras = macoffice_contact_extras(); ?>
            <?php if ( ! empty( $mo_extras['emergency_email'] ) ) : ?>
            <span class="top-header__item top-header__emergency">
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <a href="mailto:<?php echo esc_attr( $mo_extras['emergency_email'] ); ?>" data-modal-trigger="email-emergency-modal"><?php esc_html_e( 'Notfall', 'macoffice' ); ?></a>
            </span>
            <?php endif; ?>
            <?php if ( ! empty( $mo_extras['remote_support_url'] ) ) : ?>
            <span class="top-header__item top-header__remote">
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                <a href="<?php echo esc_url( $mo_extras['remote_support_url'] ); ?>"><?php esc_html_e( 'Fernwartung', 'macoffice' ); ?></a>
            </span>
            <?php endif; ?>
        </div><!-- .top-header__contact -->

        <?php if ( ! empty( $th_social['enable'] ) ) : ?>
        <div class="top-header__social">
            <?php foreach ( $social_order as $key ) :
                if ( empty( $social_links[ $key ] ) || empty( $th_social[ $key ] ) ) continue;
                $data = $social_links[ $key ]; ?>
            <a href="<?php echo esc_url( $th_social[ $key ] ); ?>"
               class="top-header__social-link top-header__social-<?php echo esc_attr( $key ); ?>"
               target="_blank" rel="noopener noreferrer"
               aria-label="<?php echo esc_attr( $data['label'] ); ?>">
                <?php echo $data['icon']; ?>
            </a>
            <?php endforeach; ?>
        </div><!-- .top-header__social -->
        <?php endif; ?>

    </div><!-- .top-header__inner -->
</div><!-- .top-header -->
<?php endif; // top_header_enable ?>



<header class="site-header" role="banner">
    <nav class="site-navigation" role="navigation" aria-label="Primary Navigation">
        <!-- Logo -->
        <a href="<?php echo esc_url(home_url('/')); ?>" class="site-logo" aria-label="<?php bloginfo('name'); ?>">
            <?php
            $logo_desktop       = function_exists('get_field') ? get_field('logo_desktop', 'option')       : null;
            $logo_mobile        = function_exists('get_field') ? get_field('logo_mobile', 'option')        : null;
            $logo_desktop_width = function_exists('get_field') ? get_field('logo_desktop_width', 'option') : 180;
            $logo_mobile_width  = function_exists('get_field') ? get_field('logo_mobile_width', 'option')  : 120;
            // Ohne gespeicherten Wert liefert ACF null: dann gelten die Standardbreiten
            $logo_desktop_width = $logo_desktop_width ?: 180;
            $logo_mobile_width  = $logo_mobile_width ?: 120;

            // Dunkelmodus-Logos (optional). Nur wenn der Dunkelmodus eingeschaltet ist, ohne gespeicherten Wert gilt: an.
            $dark_mode_on      = function_exists('get_field') ? get_field('dark_mode_enabled', 'option') : null;
            $dark_mode_on      = ($dark_mode_on === null || $dark_mode_on === '') ? true : (bool) $dark_mode_on;
            $logo_desktop_dark = ($dark_mode_on && function_exists('get_field')) ? get_field('logo_desktop_dark', 'option') : null;
            $logo_mobile_dark  = ($dark_mode_on && function_exists('get_field')) ? get_field('logo_mobile_dark', 'option')  : null;

            if ($logo_desktop) :
                // Für jede Kombination aus Modus (hell/dunkel) und Bildschirm (Desktop/Mobil) gilt ein Logo:
                //   hell/Desktop (ld) = Desktop-Logo
                //   hell/Mobil   (lm) = Mobile-Logo, sonst Desktop-Logo
                //   dunkel/Desktop (dd) = dunkles Desktop-Logo, sonst Desktop-Logo
                //   dunkel/Mobil   (dm) = dunkles Mobile-Logo, sonst dunkles Desktop-Logo, sonst Mobile-Logo, sonst Desktop-Logo
                // Gleiche Bilder werden nur einmal ausgegeben. Das CSS (layout/_header.scss) zeigt nur das Bild, das zur
                // Kombination passt (Klassen is-ld, is-lm, is-dd, is-dm).
                $logo_choice = array(
                    'ld' => $logo_desktop,
                    'lm' => $logo_mobile ?: $logo_desktop,
                    'dd' => $logo_desktop_dark ?: $logo_desktop,
                    'dm' => $logo_mobile_dark ?: ($logo_desktop_dark ?: ($logo_mobile ?: $logo_desktop)),
                );
                $logo_images = array();
                foreach ($logo_choice as $combo => $logo_img) :
                    $logo_key = $logo_img['url'];
                    if (!isset($logo_images[$logo_key])) :
                        $logo_images[$logo_key] = array('img' => $logo_img, 'combos' => array());
                    endif;
                    $logo_images[$logo_key]['combos'][] = $combo;
                endforeach;

                foreach ($logo_images as $logo_item) :
                    $for_desktop = (bool) array_intersect($logo_item['combos'], array('ld', 'dd'));
                    $logo_classes = 'site-logo__img site-logo__img--' . ($for_desktop ? 'desktop' : 'mobile');
                    foreach ($logo_item['combos'] as $combo) :
                        $logo_classes .= ' is-' . $combo;
                    endforeach;

                    echo '<img src="' . esc_url($logo_item['img']['url']) . '"'
                       . ' alt="' . esc_attr($logo_item['img']['alt'] ?: get_bloginfo('name')) . '"'
                       . ' width="' . esc_attr($for_desktop ? $logo_desktop_width : $logo_mobile_width) . '"'
                       . ' class="' . esc_attr($logo_classes) . '"'
                       . ' loading="eager">';
                endforeach;

            else :
                // Fallback: Seitenname als Text
                echo '<span class="site-logo__text">' . esc_html(get_bloginfo('name')) . '</span>';
            endif;
            ?>
        </a>

        <!-- Apple-Zertifikate (hell/dunkel je nach Modus) -->
        <a href="<?php echo esc_url( home_url( '/produkte' ) ); ?>" class="site-header__certificates" aria-label="<?php esc_attr_e( 'Apple Autorisierter Händler und Service Provider', 'macoffice' ); ?>">
            <img src="<?php echo esc_url( macoffice_branding_url( 'apple-certificates-light.svg' ) ); ?>" alt="<?php esc_attr_e( 'Apple Autorisierter Händler und Service Provider', 'macoffice' ); ?>" width="220" height="32" class="site-header__certificates-img site-header__certificates-img--light">
            <img src="<?php echo esc_url( macoffice_branding_url( 'apple-certificates-dark.svg' ) ); ?>" alt="" width="220" height="32" class="site-header__certificates-img site-header__certificates-img--dark" aria-hidden="true">
        </a>

        <!-- Desktop Menu -->
        <div class="primary-menu">
            <?php
            wp_nav_menu(array(
                'theme_location' => 'primary',
                'container'      => false,
                'menu_class'     => '',
                'fallback_cb'    => false,
                'depth'          => 4,
            ));
            ?>
        </div>

        <!-- Aktionen: Suche und Hell/Dunkel-Umschalter -->
        <div class="site-header__actions">
            <button type="button" class="header-action header-action--search" data-modal-trigger="site-search-modal" aria-label="<?php esc_attr_e( 'Suche öffnen', 'macoffice' ); ?>">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            </button>
            <?php if ( $dark_mode_on ) : ?>
            <button type="button" class="header-action header-action--theme" data-theme-toggle aria-label="<?php esc_attr_e( 'Zum dunklen Modus wechseln', 'macoffice' ); ?>">
                <svg class="header-action__icon header-action__icon--to-dark" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                <svg class="header-action__icon header-action__icon--to-light" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
            </button>
            <?php endif; ?>
        </div>

        <?php
        // Button in der mobilen Kopfzeile: Ziel ist der Menüpunkt mit der CSS-Klasse "menu-item--cta"
        // im Hauptmenü, die Adresse wird also nur dort gepflegt.
        $cta_locations = get_nav_menu_locations();
        $cta_items     = ! empty( $cta_locations['primary'] ) ? (array) wp_get_nav_menu_items( $cta_locations['primary'] ) : array();
        foreach ( $cta_items as $cta_item ) :
            if ( ! in_array( 'menu-item--cta', (array) $cta_item->classes, true ) ) :
                continue;
            endif;
            ?>
            <a class="header-cta" href="<?php echo esc_url( $cta_item->url ); ?>" aria-label="<?php echo esc_attr( wp_strip_all_tags( $cta_item->title ) ); ?>"><?php esc_html_e( 'Termin', 'macoffice' ); ?></a>
            <?php
            break;
        endforeach;
        ?>

        <!-- Mobile Toggle -->
        <button class="mobile-menu-toggle" aria-label="Toggle Menu" aria-expanded="false">
            <span></span>
        </button>
    </nav>
</header>

<?php
// Mobile Kontaktleiste unter dem Header (nur unter lg): Telefon, E-Mail, Notfall, Suche, Umschalter.
// Fernwartung gibt es hier bewusst nicht (am Handy wird sie in der Regel nicht genutzt); sie steht in der Top-Leiste am Desktop.
// Liegt bewusst außerhalb des sticky Headers: sie scrollt mit, und das Vollbild-Menü deckt sie beim Öffnen ab.
$mb_phone  = function_exists( 'get_field' ) ? get_field( 'top_header_phone', 'option' ) : null;
$mb_email  = function_exists( 'get_field' ) ? get_field( 'top_header_email', 'option' ) : null;
$mb_extras = macoffice_contact_extras();
$mb_phone_ok = ! empty( $mb_phone['enable'] ) && ! empty( $mb_phone['number'] );
$mb_email_ok = ! empty( $mb_email['enable'] ) && ! empty( $mb_email['address'] );
?>
<div class="site-header__mobile-bar" role="complementary" aria-label="<?php esc_attr_e( 'Kontakt', 'macoffice' ); ?>">
    <div class="site-header__mobile-bar-inner">
        <?php if ( $mb_phone_ok ) : ?>
        <a class="mobile-bar__item" href="tel:<?php echo esc_attr( preg_replace( '/\s+/', '', $mb_phone['number'] ) ); ?>">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.53 2 2 0 0 1 3.6 1.37h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
            <span><?php echo esc_html( ! empty( $mb_phone['display'] ) ? $mb_phone['display'] : $mb_phone['number'] ); ?></span>
        </a>
        <?php endif; ?>
        <?php if ( $mb_email_ok ) : ?>
        <a class="mobile-bar__item" href="mailto:<?php echo esc_attr( $mb_email['address'] ); ?>" data-modal-trigger="email-info-modal">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
            <span><?php echo esc_html( $mb_email['address'] ); ?></span>
        </a>
        <?php endif; ?>
        <?php if ( ! empty( $mb_extras['emergency_email'] ) ) : ?>
        <a class="mobile-bar__item" href="mailto:<?php echo esc_attr( $mb_extras['emergency_email'] ); ?>" data-modal-trigger="email-emergency-modal">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <span><?php esc_html_e( 'Notfall', 'macoffice' ); ?></span>
        </a>
        <?php endif; ?>
        <div class="mobile-bar__actions">
            <button type="button" class="header-action header-action--search" data-modal-trigger="site-search-modal" aria-label="<?php esc_attr_e( 'Suche öffnen', 'macoffice' ); ?>">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            </button>
            <?php if ( $dark_mode_on ) : ?>
            <button type="button" class="header-action header-action--theme" data-theme-toggle aria-label="<?php esc_attr_e( 'Zum dunklen Modus wechseln', 'macoffice' ); ?>">
                <svg class="header-action__icon header-action__icon--to-dark" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                <svg class="header-action__icon header-action__icon--to-light" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Mobile Menu -->
<div class="mobile-menu" role="navigation" aria-label="Mobile Navigation">
    <?php
    wp_nav_menu(array(
        'theme_location' => 'primary',
        'container'      => false,
        'menu_class'     => '',
        'fallback_cb'    => false,
        'depth'          => 4,
    ));
    ?>
</div>

<!-- Mobile Overlay -->
<div class="mobile-menu-overlay"></div>

<!-- Such-Modal -->
<div class="modal modal--search" id="site-search-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Suche', 'macoffice' ); ?>">
    <div class="modal__dialog">
        <button type="button" class="modal__close" data-modal-close aria-label="<?php esc_attr_e( 'Schließen', 'macoffice' ); ?>">&times;</button>
        <div class="modal__body">
            <?php echo do_shortcode( '[ajax_search post_types="product,page,post"]' ); ?>
        </div>
    </div>
</div>

<main id="main-content" class="site-main" tabindex="-1">
