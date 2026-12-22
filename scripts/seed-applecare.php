<?php
/**
 * AppleCare+-Rechner samt Antragsformular auf die Seite "Leistungen" setzen (unter die Reparatur-Anfrage).
 *
 *   wp --path=cms eval-file scripts/seed-applecare.php
 *
 * Mehrfach ausführbar: Steht der Rechner schon auf der Seite, passiert dort nichts. Texte und Formular werden von der
 * bisherigen Seite "AppleCare+" übernommen.
 */

$page = get_page_by_path( 'leistungen' );
if ( ! $page ) {
	WP_CLI::error( 'Seite "leistungen" nicht gefunden.' );
}

// Antragsformular: bevorzugt genau den Shortcode, der auf der Seite "AppleCare+" steht.
$source = get_page_by_path( 'applecare', OBJECT, array( 'post', 'page' ) );
$form   = '';
if ( $source && preg_match( '/\[contact-form-7[^\]]*title="AppleCare\+"[^\]]*\]/', $source->post_content, $m ) ) {
	$form = $m[0];
} else {
	$forms = get_posts( array( 'post_type' => 'wpcf7_contact_form', 'title' => 'AppleCare+', 'numberposts' => 1 ) );
	if ( $forms ) {
		$form = sprintf( '[contact-form-7 id="%d" title="AppleCare+"]', $forms[0]->ID );
	}
}
if ( ! $form ) {
	WP_CLI::error( 'Contact-Form-7-Formular "AppleCare+" nicht gefunden.' );
}

kses_remove_filters(); // Seiteninhalt unverändert speichern (Anker-Elemente)

if ( false !== strpos( $page->post_content, '[shortcode_applecare]' ) ) {
	WP_CLI::log( 'Leistungen: AppleCare+-Rechner ist schon vorhanden.' );
} else {
	$block = <<<HTML
<!-- wp:spacer {"height":"5rem"} -->
<div style="height:5rem" aria-hidden="true" class="wp-block-spacer"></div>
<!-- /wp:spacer -->

<!-- wp:html -->
<div id="applecare" class="anchor"></div>
<!-- /wp:html -->

<!-- wp:heading -->
<h2 class="wp-block-heading">AppleCare+</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Für alle neu gekauften Apple iPhone, iPad und Watch Modelle ist alternativ zum 2-jährigen AppleCare+ Vertrag auch eine monatliche Variante über mac)office erhältlich. Diese kann für alle noch nicht aktivierten Geräte erworben werden. Der Vorteil ist, dass der Vertrag monatlich kündbar ist und so lange aktiv bleibt, wie Apple Service für das Gerät anbietet. Für das iPhone ist auch die Option Diebstahl und Verlust verfügbar. <a href="https://www.apple.com/at/legal/sales-support/applecare/applecareplus/at/" target="_blank" rel="noreferrer noopener">(Vertragsbedingungen)</a><br>Für alle neu gekauften Apple Computer gibt es neben dem bisherigen 3-Jahresvertrag nun auch einen Jahresvertrag als Option. <a href="https://www.apple.com/at/legal/sales-support/applecare/applecareplus/at/mac/" target="_blank" rel="noreferrer noopener">(Vertragsbedingungen)</a></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Wählen Sie Gerät, Modell und Vertragsart und füllen Sie danach das Formular aus. Ihre Anfrage wird von uns bearbeitet und Sie erhalten danach den Zahlungslink per E-Mail. Bitte beachten Sie, dass der Vertrag erst nach Eingabe der Zahlungsdaten oder Eingang der Zahlung gültig wird!</p>
<!-- /wp:paragraph -->

<!-- wp:shortcode -->
[shortcode_applecare]
<!-- /wp:shortcode -->

<!-- wp:shortcode -->
{$form}
<!-- /wp:shortcode -->
HTML;

	// Hinter den Block mit der Reparatur-Anfrage; fehlt er, ans Seitenende.
	$pattern = '/\[contact-form-7[^\]]*title="Reparatur-Anfrage"[^\]]*\]\s*<!-- \/wp:shortcode -->/';
	if ( preg_match( $pattern, $page->post_content, $m, PREG_OFFSET_CAPTURE ) ) {
		$at      = $m[0][1] + strlen( $m[0][0] );
		$content = substr( $page->post_content, 0, $at ) . "\n\n" . $block . substr( $page->post_content, $at );
	} else {
		WP_CLI::warning( 'Block "Reparatur-Anfrage" nicht gefunden, AppleCare+ wird ans Seitenende gesetzt.' );
		$content = $page->post_content . "\n\n" . $block;
	}
	wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $content ) ) );
	WP_CLI::success( 'Leistungen: AppleCare+-Rechner und Formular eingefügt.' );
}

// Seite "AppleCare+": Die Anleitung spricht noch vom Anklicken eines Betrags.
if ( $source ) {
	$old = 'Vertragsart durch Auswahl des Betrages auswählen';
	if ( false !== strpos( $source->post_content, $old ) ) {
		wp_update_post( wp_slash( array( 'ID' => $source->ID, 'post_content' => str_replace( $old, 'Modell und Vertragsart auswählen', $source->post_content ) ) ) );
		WP_CLI::success( 'AppleCare+: Anleitung angepasst.' );
	}
}
