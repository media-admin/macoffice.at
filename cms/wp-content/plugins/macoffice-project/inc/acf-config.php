<?php
/**
 * ACF Configuration
 * 
 * @package MediaLab_Project
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Set ACF JSON Save Point
 */
add_filter('acf/settings/save_json', function($path) {
    return MACOFFICE_PROJECT_PATH . 'acf-json';
});

/**
 * Add ACF JSON Load Point
 */
add_filter('acf/settings/load_json', function($paths) {
    // Add project plugin path
    $paths[] = MACOFFICE_PROJECT_PATH . 'acf-json';
    
    return $paths;
});

// Theme Settings Options Page wurde in Agency Core (media-lab-agency-core) integriert.

/**
 * Suche: Das Theme bringt einen eigenen Such-Button im Header mit (Modal).
 * Das Such-Icon aus Agency Core (Hauptmenü) ist deshalb abgeschaltet, sonst erscheint die Suche doppelt.
 * Als Filter statt Datenbankwert, damit es auch nach einem Live-Import und auf Staging gilt.
 */
add_filter('acf/load_value/name=search_nav_display', function () {
    return 'none';
});

/**
 * Beiträge: Das Beitragsbild wird nicht automatisch zum Hero-Bild.
 * Die Beitragsbilder liegen im Produktbild-Format vor (nicht im Hero-Format); sie erscheinen
 * stattdessen neben dem Titel (single.php). Ein ausdrücklich gesetztes Hero-Bild gilt weiterhin.
 */
add_filter('media_lab_hero_use_featured_image', function ($use, $post_id) {
    return 'post' === get_post_type($post_id) ? false : $use;
}, 10, 2);

/**
 * Startseite: Die Liste „Reihenfolge der Bereiche“ ist schon vor dem ersten Speichern
 * mit der Standard-Reihenfolge gefüllt.
 */
add_filter('acf/load_value/name=fp_sections', function ($value) {
    if (!empty($value)) {
        return $value;
    }

    return array_map(static function (string $block): array {
        return array('field_fp_sections_block' => $block, 'field_fp_sections_visible' => 1);
    }, array('tips', 'news', 'featured', 'categories', 'services', 'faq', 'about'));
});
