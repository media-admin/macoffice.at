<?php
/**
 * Kontakt-Modals (auf jeder Seite, im Footer ausgegeben):
 *  - Fehler melden            (Button vor dem Footer)
 *  - E-Mail an macoffice      (Top-Leiste und Footer: Mail-Adresse)
 *  - Notfall-Support          (Top-Leiste und Footer: Notfall)
 *
 * Die Formulare sind Contact-Form-7-Formulare, Aufruf über den Titel. Die Links in Top-Leiste und
 * Footer behalten ihr mailto: als Rückfall ohne JavaScript, mit JavaScript öffnet sich das Modal.
 *
 * @package macoffice
 */

if ( ! shortcode_exists( 'contact-form-7' ) ) {
    return;
}

$mo_modals = array(
    'error-report-modal'    => array( 'label' => __( 'Fehler melden', 'macoffice' ),       'form' => 'Fehler melden' ),
    'email-info-modal'      => array( 'label' => __( 'E-Mail an macoffice', 'macoffice' ), 'form' => 'E-Mail an macoffice' ),
    'email-emergency-modal' => array( 'label' => __( 'Notfall-Support', 'macoffice' ),     'form' => 'Notfall-Support' ),
);

foreach ( $mo_modals as $mo_id => $mo_modal ) : ?>
<div class="modal modal--form" id="<?php echo esc_attr( $mo_id ); ?>" role="dialog" aria-modal="true" aria-hidden="true" aria-label="<?php echo esc_attr( $mo_modal['label'] ); ?>">
    <div class="modal__dialog">
        <button type="button" class="modal__close" data-modal-close aria-label="<?php esc_attr_e( 'Schließen', 'macoffice' ); ?>">&times;</button>
        <div class="modal__body">
            <?php echo do_shortcode( '[contact-form-7 title="' . esc_attr( $mo_modal['form'] ) . '"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
    </div>
</div>
<?php endforeach;
