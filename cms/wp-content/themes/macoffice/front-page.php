<?php
/**
 * Startseite
 *
 * Texte, Überschriften und Leistungs-Karten: ACF-Gruppe „Startseite“ (Plugin macoffice-project).
 * Karten aus Inhalten: Beiträge der Kategorien „quick-tipps“, „neuheiten“ und „lieblingsprodukte“,
 * Shop-Kategorien (oberste Ebene) und der Beitragstyp FAQ.
 *
 * @package Macoffice
 */

if ( ! defined( 'ABSPATH' ) ) exit;

get_header();

$macoffice_fp_id = (int) get_option( 'page_on_front' ) ?: (int) get_queried_object_id();

/**
 * Liest ein ACF-Feld der Startseite, mit Standardwert wenn leer.
 */
$field = static function ( string $name, $default = '' ) use ( $macoffice_fp_id ) {
    $value = function_exists( 'get_field' ) ? get_field( $name, $macoffice_fp_id ) : null;
    return ( null === $value || '' === $value || false === $value ) ? $default : $value;
};
?>

<main id="main-content" class="site-main home">

    <h1 class="sr-only"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>

    <?php
    // Die Bereiche der Startseite in Standard-Reihenfolge: Kennung => [ Template, Argumente ].
    // Reihenfolge und Sichtbarkeit sind im Backend einstellbar (Feld „Reihenfolge der Bereiche“).
    $sections = array(
        'tips'       => array( 'post-cards', array(
            'id'       => 'tips',
            'category' => 'quick-tipps',
            'variant'  => 'slider',
            'title'    => $field( 'fp_tips_title', 'Quick Tipps' ),
            'intro'    => $field( 'fp_tips_intro' ),
        ) ),
        'news'       => array( 'post-cards', array(
            'id'       => 'news',
            'category' => 'neuheiten',
            'variant'  => 'grid',
            'title'    => $field( 'fp_news_title', 'Neuheiten, die faszinieren' ),
            'intro'    => $field( 'fp_news_intro' ),
        ) ),
        'featured'   => array( 'post-cards', array(
            'id'       => 'featured',
            'category' => 'lieblingsprodukte',
            'variant'  => 'grid',
            'title'    => $field( 'fp_featured_title', 'Lieblingsprodukte, die Freude bereiten' ),
            'intro'    => $field( 'fp_featured_intro' ),
        ) ),
        'categories' => array( 'product-categories', array(
            'title' => $field( 'fp_categories_title', 'Produktfamilien' ),
        ) ),
        'services'   => array( 'services', array(
            'title' => $field( 'fp_services_title', 'Leistungen' ),
            'intro' => $field( 'fp_services_intro' ),
            'items' => $field( 'fp_services', array() ),
        ) ),
        'faq'        => array( 'faq', array(
            'title' => $field( 'fp_faq_title', 'Fragen & Antworten' ),
            'intro' => $field( 'fp_faq_intro' ),
        ) ),
        'about'      => array( 'about', array(
            'title' => $field( 'fp_about_title', 'Über uns' ),
            'text'  => $field( 'fp_about_text' ),
        ) ),
    );

    // Gespeicherte Reihenfolge: doppelte oder unbekannte Zeilen zählen nicht, fehlende Bereiche
    // hängen hinten an (so verschwindet nichts versehentlich).
    $order = array();
    foreach ( (array) $field( 'fp_sections', array() ) as $row ) {
        $key = $row['block'] ?? '';
        if ( isset( $sections[ $key ] ) && ! isset( $order[ $key ] ) ) {
            $order[ $key ] = ! empty( $row['visible'] );
        }
    }
    $order += array_fill_keys( array_keys( $sections ), true );

    // Hintergründe wechseln sich nach der tatsächlichen Position ab; leere Bereiche zählen nicht mit.
    // „Leistungen“ ist immer dunkel, danach geht es hell weiter.
    $previous_alt = false;
    foreach ( array_keys( array_filter( $order ) ) as $key ) {
        ob_start();
        get_template_part( 'template-parts/home/' . $sections[ $key ][0], null, $sections[ $key ][1] );
        $html = ob_get_clean();

        if ( '' === trim( $html ) ) {
            continue;
        }

        if ( 'services' === $key ) {
            $previous_alt = true;
        } else {
            $previous_alt = ! $previous_alt;
            if ( $previous_alt ) {
                $html = preg_replace( '/class="home-section /', 'class="home-section home-section--alt ', $html, 1 );
            }
        }

        echo $html; // Ausgabe der Template-Parts, dort bereits escaped
    }
    ?>

</main>

<?php get_footer(); ?>
