<?php
// ── Daten aus Agency Core → Top Header (gleiche Quelle wie der Header) ──────────
$ft_get      = function_exists( 'get_field' ) ? 'get_field' : null;
$ft_address  = $ft_get ? $ft_get( 'top_header_address', 'option' ) : null;
$ft_hours    = $ft_get ? $ft_get( 'top_header_hours',   'option' ) : null;
$ft_phone    = $ft_get ? $ft_get( 'top_header_phone',   'option' ) : null;
$ft_email    = $ft_get ? $ft_get( 'top_header_email',   'option' ) : null;
$ft_social   = $ft_get ? $ft_get( 'top_header_social',  'option' ) : null;
$ft_extras   = macoffice_contact_extras();
$ft_hours_lines = ( ! empty( $ft_hours['enable'] ) && ! empty( $ft_hours['text'] ) )
    ? array_filter( array_map( 'trim', preg_split( '/\s*[|\n]\s*/', $ft_hours['text'] ) ) )
    : array();
// Öffnungszeiten ausschreiben ("Mo - Fr 10 - 18 Uhr" → "Montag - Freitag von 10 - 18 Uhr"), andere Texte bleiben unverändert
$ft_hours_lines = array_map( function ( $line ) {
    $line = preg_replace( '/^Mo\s*-\s*Fr\s+/u', 'Montag - Freitag von ', $line );
    $line = preg_replace( '/^Sa\s+/u', 'Samstag von ', $line );
    return $line;
}, $ft_hours_lines );
// Linien-Symbole (Feather-Stil, wie in der Top-Leiste)
$ft_icon = function ( $paths ) {
    return '<svg class="site-footer__icon" aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>';
};
$ft_icons = array(
    'map'   => '<polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/>',
    'clock' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.53 2 2 0 0 1 3.6 1.37h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
    'mail'  => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
    'chat'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
);
$ft_social_icons = array(
    'facebook'  => array( 'Facebook',  '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>', 'fill' ),
    'instagram' => array( 'Instagram', '<rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/>', 'stroke' ),
    'linkedin'  => array( 'LinkedIn',  '<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/>', 'fill' ),
    'youtube'   => array( 'YouTube',   '<path d="M22.54 6.42a2.78 2.78 0 0 0-1.95-1.96C18.88 4 12 4 12 4s-6.88 0-8.59.46a2.78 2.78 0 0 0-1.95 1.96A29 29 0 0 0 1 12a29 29 0 0 0 .46 5.58 2.78 2.78 0 0 0 1.95 1.96C5.12 20 12 20 12 20s6.88 0 8.59-.46a2.78 2.78 0 0 0 1.95-1.96A29 29 0 0 0 23 12a29 29 0 0 0-.46-5.58z"/>', 'stroke' ),
);
?>
<?php
// „Fehler melden“: auf jeder Seite ganz unten, direkt vor dem Footer
get_template_part( 'template-parts/components/error-report' );
?>

<footer class="site-footer site-footer--macoffice">
    <div class="container">

        <div class="site-footer__main">

            <?php // ── Marke: Logo + Apple-Zertifikate ───────────────────────── ?>
            <div class="site-footer__brand">
                <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="site-footer__logo-link">
                    <img src="<?php echo esc_url( macoffice_branding_url( 'logo-footer.svg' ) ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" width="300" height="123" class="site-footer__logo" loading="lazy">
                </a>
                <a href="<?php echo esc_url( home_url( '/produkte' ) ); ?>" class="site-footer__certificates">
                    <img src="<?php echo esc_url( macoffice_branding_url( 'apple-certificates-footer.svg' ) ); ?>" alt="<?php esc_attr_e( 'Apple Autorisierter Händler und Service Provider', 'macoffice' ); ?>" width="100" height="59" loading="lazy">
                </a>
            </div>

            <?php // ── Kontaktblöcke ────────────────────────────────────────── ?>
            <div class="site-footer__contact">

                <?php if ( ! empty( $ft_address['enable'] ) && ( ! empty( $ft_address['street'] ) || ! empty( $ft_address['city'] ) ) ) : ?>
                <div class="site-footer__block">
                    <h2 class="site-footer__block-title"><?php echo $ft_icon( $ft_icons['map'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e( 'Adresse', 'macoffice' ); ?></span></h2>
                    <address class="site-footer__address">
                        <?php
                        $ft_addr_html = esc_html( $ft_address['street'] ?? '' ) . '<br>' . esc_html( $ft_address['city'] ?? '' );
                        if ( ! empty( $ft_address['country'] ) ) { $ft_addr_html .= '<br>' . esc_html( $ft_address['country'] ); }
                        if ( ! empty( $ft_address['maps_link'] ) ) : ?>
                            <a href="<?php echo esc_url( $ft_address['maps_link'] ); ?>" target="_blank" rel="noopener"><?php echo $ft_addr_html; // phpcs:ignore WordPress.Security.EscapeOutput -- Teile oben escaped ?></a>
                        <?php else : echo $ft_addr_html; // phpcs:ignore WordPress.Security.EscapeOutput
                        endif; ?>
                    </address>
                </div>
                <?php endif; ?>

                <div class="site-footer__block">
                    <h2 class="sr-only"><?php esc_html_e( 'Kontakt', 'macoffice' ); ?></h2>
                    <ul class="site-footer__list">
                        <?php if ( ! empty( $ft_phone['enable'] ) && ! empty( $ft_phone['number'] ) ) : ?>
                        <li class="site-footer__list-item--phone"><a href="tel:<?php echo esc_attr( preg_replace( '/\s+/', '', $ft_phone['number'] ) ); ?>"><?php echo $ft_icon( $ft_icons['phone'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php echo esc_html( ! empty( $ft_phone['display'] ) ? $ft_phone['display'] : $ft_phone['number'] ); ?></span></a></li>
                        <?php endif; ?>
                        <?php if ( ! empty( $ft_email['enable'] ) && ! empty( $ft_email['address'] ) ) : ?>
                        <li><a href="mailto:<?php echo esc_attr( $ft_email['address'] ); ?>" data-modal-trigger="email-info-modal"><?php echo $ft_icon( $ft_icons['mail'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php echo esc_html( $ft_email['address'] ); ?></span></a></li>
                        <?php endif; ?>
                        <?php if ( ! empty( $ft_extras['emergency_email'] ) ) : ?>
                        <li><a href="mailto:<?php echo esc_attr( $ft_extras['emergency_email'] ); ?>" data-modal-trigger="email-emergency-modal"><?php echo $ft_icon( $ft_icons['chat'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e( 'Notfall', 'macoffice' ); ?></span></a></li>
                        <?php endif; ?>
                    </ul>
                </div>

                <?php if ( $ft_hours_lines ) : ?>
                <div class="site-footer__block">
                    <h2 class="site-footer__block-title"><?php echo $ft_icon( $ft_icons['clock'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e( 'Öffnungszeiten', 'macoffice' ); ?></span></h2>
                    <p class="site-footer__hours"><?php echo implode( '<br>', array_map( 'esc_html', $ft_hours_lines ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
                </div>
                <?php endif; ?>

                <?php
                $ft_has_social = ! empty( $ft_social['enable'] ) || ! empty( $ft_extras['whatsapp_url'] );
                if ( $ft_has_social ) : ?>
                <div class="site-footer__block site-footer__block--social">
                    <h2 class="sr-only"><?php esc_html_e( 'Folgen Sie uns', 'macoffice' ); ?></h2>
                    <ul class="site-footer__social">
                        <?php foreach ( $ft_social_icons as $key => $icon ) :
                            if ( empty( $ft_social['enable'] ) || empty( $ft_social[ $key ] ) ) continue;
                            $attrs = $icon[2] === 'fill' ? 'fill="currentColor"' : 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'; ?>
                        <li><a href="<?php echo esc_url( $ft_social[ $key ] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $icon[0] ); ?>"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" <?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput ?>><?php echo $icon[1]; // phpcs:ignore WordPress.Security.EscapeOutput ?></svg></a></li>
                        <?php endforeach; ?>
                        <?php if ( ! empty( $ft_extras['whatsapp_url'] ) ) : ?>
                        <li><a href="<?php echo esc_url( $ft_extras['whatsapp_url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg></a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <?php endif; ?>

            </div><!-- .site-footer__contact -->

            <?php if ( ! empty( $ft_extras['vcard_url'] ) ) : ?>
            <a class="site-footer__vcard" href="<?php echo esc_url( $ft_extras['vcard_url'] ); ?>" target="_blank" rel="noopener" aria-label="<?php esc_attr_e( 'Visitenkarte (vCard) herunterladen', 'macoffice' ); ?>">
                <img src="<?php echo esc_url( macoffice_branding_url( 'vcard-qr.svg' ) ); ?>" alt="<?php esc_attr_e( 'QR-Code zur Visitenkarte', 'macoffice' ); ?>" width="96" height="96" loading="lazy">
            </a>
            <?php endif; ?>

            <?php // ── Rechtliches (AGBs, Impressum, Datenschutz, Fernwartung) als rechte Spalte ── ?>
            <?php
            if ( has_nav_menu( 'footer-legal' ) ) :
                wp_nav_menu( array(
                    'theme_location'       => 'footer-legal',
                    'menu_class'           => 'footer-legal__list',
                    'container'            => 'nav',
                    'container_class'      => 'site-footer__legal footer-legal',
                    'container_aria_label' => __( 'Rechtliche Links', 'macoffice' ),
                    'depth'                => 1,
                    'fallback_cb'          => false,
                ) );
            endif;
            ?>

            <?php
            if ( has_nav_menu( 'footer' ) ) :
                wp_nav_menu( array(
                    'theme_location'       => 'footer',
                    'menu_class'           => 'footer-nav__list',
                    'container'            => 'nav',
                    'container_class'      => 'site-footer__nav footer-nav',
                    'container_aria_label' => 'Footer Navigation',
                    'depth'                => 2,
                    'fallback_cb'          => false,
                ) );
            endif;
            ?>

        </div><!-- .site-footer__main -->

        <div class="site-footer__bottom">

            <p class="site-footer__copyright">
                &copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?>
                <?php if ( ! empty( $ft_extras['tagline'] ) ) : ?>
                    <span class="site-footer__tagline"><?php echo esc_html( $ft_extras['tagline'] ); ?></span>
                <?php endif; ?>
            </p>

        </div><!-- .site-footer__bottom -->

        <?php
        // Agentur-Credit: Standard an, abschaltbar unter Agency Core → Logo / Globale Einstellungen
        $footer_credit_on = function_exists( 'get_field' ) ? get_field( 'footer_credit_enabled', 'option' ) : null;
        $footer_credit_on = ( $footer_credit_on === null || $footer_credit_on === '' ) ? true : (bool) $footer_credit_on;
        if ( $footer_credit_on ) : ?>
        <div class="site-footer__credit">
            <p>
                <?php esc_html_e( 'Konzept und Programmierung:', 'macoffice' ); ?>
                <a href="https://www.media-lab.at" target="_blank" rel="noopener noreferrer">Media Lab Tritremmel GmbH</a>
            </p>
        </div>
        <?php endif; ?>

    </div><!-- .container -->
</footer>

</div><!-- #page -->

<?php
// Kontakt-Modals: Fehler melden, E-Mail an macoffice, Notfall-Support (Contact Form 7)
get_template_part( 'template-parts/components/contact-modals' );
?>

<?php
// ── Back-to-Top Button ────────────────────────────────────────────────────
if ( function_exists('get_field') && get_field('btt_enabled', 'option') ) : ?>
<button
    class="back-to-top"
    aria-label="<?php esc_attr_e('Zurück nach oben', 'macoffice'); ?>"
    type="button"
>
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <line x1="12" y1="19" x2="12" y2="5"></line><polyline points="5 12 12 5 19 12"></polyline>
    </svg>
</button>
<?php endif; ?>

<?php 
// ── Media-Lab AI Agent Widget (falls aktiviert) ─────────────────────────────
if (function_exists('mlt_ai_render_widget')) { mlt_ai_render_widget(); } ?>

<?php wp_footer(); ?>
</body>
</html>
