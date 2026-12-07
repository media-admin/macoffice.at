<?php
/**
 * „Fehler melden“-Button: steht auf jeder Seite ganz unten vor dem Footer.
 * Das Formular liegt im Modal #error-report-modal (template-parts/components/contact-modals.php).
 *
 * @package macoffice
 */

if ( ! shortcode_exists( 'contact-form-7' ) ) {
    return;
}
?>
<section class="error-report">
    <div class="container">
        <button type="button" class="error-report__button" data-modal-trigger="error-report-modal"><?php esc_html_e( 'Fehler melden', 'macoffice' ); ?></button>
    </div>
</section>
