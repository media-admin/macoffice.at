<?php
/**
 * macoffice: WP All Import – tote Bild-Zuordnungen (Tabelle pmxi_images) bereinigen.
 *
 * Hintergrund: WP All Import merkt sich in {prefix}pmxi_images, welches Bild (URL / Dateiname) zu welchem Anhang gehört,
 * und nutzt das bei der Option "Search through the Media Library for existing images" (Abgleich per URL). Zeigt ein
 * Eintrag auf einen Anhang, den es nicht mehr gibt, findet der Import das Bild nicht wieder und lädt es erneut herunter.
 * Es entstehen Duplikate. Dieses Skript entfernt genau diese toten Einträge.
 *
 * Es werden NUR Zeilen der Tabelle pmxi_images gelöscht, deren Anhang-ID in der Beitragstabelle nicht mehr vorkommt.
 * Anhänge, Dateien, Produkte und Import-Einstellungen bleiben unberührt. Anhänge im Papierkorb gelten als vorhanden.
 * Zeilen ohne Anhang-ID (leer/0) werden nur gezählt, nicht gelöscht.
 * Ohne PMXI_CLEANUP_APPLY=1 ist es ein reiner Testlauf.
 *
 * Ablauf:
 *   1. Datenbank sichern:   wp --path=cms db export _import/vor-pmxi-bereinigung-<Datum>.sql
 *   2. Testlauf:            wp --path=cms eval-file scripts/pmxi-images-cleanup.php
 *   3. Anwenden:            PMXI_CLEANUP_APPLY=1 wp --path=cms eval-file scripts/pmxi-images-cleanup.php
 *   4. Kontrolle:           wp --path=cms eval-file scripts/media-audit.php   (Abschnitt 6: "davon auf nicht mehr
 *                           vorhandene Anhänge" sollte 0 sein)
 *
 * Einstellungen (Umgebungsvariablen):
 *   PMXI_CLEANUP_APPLY   "1" = tatsächlich löschen. Sonst Testlauf.
 *   PMXI_CLEANUP_FORCE   "1" = auch außerhalb von LocalDev erlauben (nur nach Backup der Datenbank).
 *
 * Prüfungen vor dem Anwenden: Die Tabelle und die Spalte attachment_id müssen existieren. Läuft gerade ein Import
 * (pmxi_imports: processing/executing), bricht das Skript ab. Jede Zeile wird beim Löschen noch einmal gegen die
 * Beitragstabelle geprüft.
 *
 * Wichtig für Staging/Live: Die Zuordnungen gelten pro Datenbank. Dort erst nach vollständigem Backup und mit
 * PMXI_CLEANUP_FORCE=1 laufen lassen. Kein Import darf währenddessen laufen.
 *
 * Protokoll: <Repo>/_import/media-audit/pmxi-images-<modus>-<datum>.csv (steht in der .gitignore). Es enthält alle
 * Spalten der entfernten Zeilen und dient als Nachweis.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    fwrite( STDERR, "Bitte per WP-CLI ausführen: wp --path=cms eval-file scripts/pmxi-images-cleanup.php\n" );
    exit( 1 );
}

if ( 'local' !== wp_get_environment_type() && '1' !== getenv( 'PMXI_CLEANUP_FORCE' ) ) {
    WP_CLI::error( 'Nur für LocalDev gedacht (WP_ENVIRONMENT_TYPE=local). Auf Staging/Live nur nach Backup mit PMXI_CLEANUP_FORCE=1.' );
}

if ( ! function_exists( 'macoffice_pmxi_n' ) ) {
    function macoffice_pmxi_n( $n ): string {
        return number_format( (float) $n, 0, ',', '.' );
    }
}

@set_time_limit( 0 );
@ini_set( 'memory_limit', '512M' );

global $wpdb;
$wpdb->suppress_errors( true );

$apply = '1' === getenv( 'PMXI_CLEANUP_APPLY' );
$stamp = wp_date( 'Ymd-His' );
$dir   = dirname( untrailingslashit( ABSPATH ) ) . '/_import/media-audit';
$say   = static function ( string $s = '' ): void {
    WP_CLI::log( $s );
};

$table   = $wpdb->prefix . 'pmxi_images';
$imports = $wpdb->prefix . 'pmxi_imports';
$posts   = $wpdb->posts;

// ── Voraussetzungen ───────────────────────────────────────────────────────────

if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
    WP_CLI::error( "Die Tabelle {$table} gibt es nicht. Nichts wurde verändert." );
}

$columns = array();
foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A ) as $c ) {
    $columns[] = (string) $c['Field'];
}
if ( ! in_array( 'attachment_id', $columns, true ) ) {
    WP_CLI::error( 'In ' . $table . ' fehlt die Spalte attachment_id (vorhanden: ' . implode( ', ', $columns ) . '). Nichts wurde verändert.' );
}
$key = in_array( 'id', $columns, true ) ? 'id' : 'attachment_id';

// Läuft gerade ein Import? (Spalten processing/executing je nach Version von WP All Import.)
$running = 0;
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $imports ) ) ) === $imports ) {
    $icols = array();
    foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM `{$imports}`", ARRAY_A ) as $c ) {
        $icols[] = (string) $c['Field'];
    }
    foreach ( array( 'processing', 'executing' ) as $col ) {
        if ( in_array( $col, $icols, true ) ) {
            $running += (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$imports}` WHERE `{$col}` = 1" );
        }
    }
}
if ( $running > 0 && $apply ) {
    WP_CLI::error( 'Es läuft gerade ein Import (' . $running . '). Bitte abwarten und erneut starten. Nichts wurde verändert.' );
}

// ── Bestand ermitteln ─────────────────────────────────────────────────────────

$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
$empty = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE attachment_id IS NULL OR attachment_id = 0" );
$dead_sql = "FROM `{$table}` i LEFT JOIN `{$posts}` a ON a.ID = i.attachment_id WHERE i.attachment_id > 0 AND a.ID IS NULL";
$dead_n   = (int) $wpdb->get_var( "SELECT COUNT(*) {$dead_sql}" );
$trash_n  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` i INNER JOIN `{$posts}` a ON a.ID = i.attachment_id WHERE a.post_status = 'trash'" );
$alive_n  = $total - $dead_n - $empty;

$say( ( $apply ? 'BEREINIGUNG' : 'TESTLAUF (es wird nichts geändert)' ) . ' pmxi_images – ' . wp_date( 'd.m.Y H:i' ) );
$say( '   Tabelle:                      ' . $table );
$say( '   Zuordnungen gesamt:           ' . macoffice_pmxi_n( $total ) );
$say( '   Anhang vorhanden:             ' . macoffice_pmxi_n( $alive_n ) . ( $trash_n ? ' (davon ' . macoffice_pmxi_n( $trash_n ) . ' im Papierkorb, bleiben)' : '' ) );
$say( '   Ohne Anhang-ID (bleiben):     ' . macoffice_pmxi_n( $empty ) );
$say( '   Anhang existiert nicht mehr:  ' . macoffice_pmxi_n( $dead_n ) );
if ( $running > 0 ) {
    $say( '   Hinweis: Es läuft gerade ein Import (' . $running . '). Zum Anwenden muss er beendet sein.' );
}
$say();

if ( 0 === $dead_n ) {
    WP_CLI::success( 'Keine toten Zuordnungen. Nichts zu tun.' );
    return;
}

// ── Betroffene Zeilen holen (für Vorschau und Protokoll) ─────────────────────

$rows = (array) $wpdb->get_results( "SELECT i.* {$dead_sql} ORDER BY i.{$key} ASC", ARRAY_A );
if ( count( $rows ) !== $dead_n ) {
    WP_CLI::error( 'Die Zahl der gefundenen Zeilen (' . count( $rows ) . ') weicht von der Zählung (' . $dead_n . ') ab. Nichts wurde verändert.' );
}

$label = static function ( array $r ): string {
    $name = (string) ( $r['image_filename'] ?? '' );
    if ( '' === $name && ! empty( $r['image_url'] ) ) {
        $name = (string) $r['image_url'];
    }
    return '#' . $r['attachment_id'] . ( '' !== $name ? '  ' . $name : '' );
};

$say( ( $apply ? 'ENTFERNT' : 'WÜRDEN ENTFERNT' ) . ': ' . macoffice_pmxi_n( $dead_n ) . ' von ' . macoffice_pmxi_n( $total ) . ' Zuordnungen' );
foreach ( array_slice( $rows, 0, 8 ) as $r ) {
    $say( '      ' . $label( $r ) );
}
if ( $dead_n > 8 ) {
    $say( '      … und ' . macoffice_pmxi_n( $dead_n - 8 ) . ' weitere (alle im Protokoll)' );
}

$removed = 0;
$failed  = false;
$actions = array_fill( 0, count( $rows ), $apply ? 'nicht verarbeitet' : 'würde entfernt' );

if ( $apply ) {
    foreach ( array_chunk( $rows, 500, true ) as $chunk ) {
        $vals = array_values( array_unique( array_map( static fn( $r ) => (int) $r[ $key ], $chunk ) ) );
        $in   = implode( ',', $vals );
        // Jede Zeile wird beim Löschen noch einmal gegen die Beitragstabelle geprüft.
        $res = $wpdb->query(
            "DELETE FROM `{$table}` WHERE `{$key}` IN ({$in}) AND attachment_id > 0 AND NOT EXISTS (SELECT 1 FROM `{$posts}` a WHERE a.ID = `{$table}`.attachment_id)"
        );
        if ( false === $res ) {
            $say( 'Fehler beim Löschen: ' . $wpdb->last_error );
            $failed = true;
            break;
        }
        $removed += (int) $res;
        foreach ( array_keys( $chunk ) as $idx ) {
            $actions[ $idx ] = 'entfernt';
        }
    }
    $left = (int) $wpdb->get_var( "SELECT COUNT(*) {$dead_sql}" );
    $say();
    $say( 'ENTFERNT: ' . macoffice_pmxi_n( $removed ) . ' von ' . macoffice_pmxi_n( $dead_n ) . '. Tote Zuordnungen danach: ' . macoffice_pmxi_n( $left ) . ', Zuordnungen gesamt: ' . macoffice_pmxi_n( (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ) ) . '.' );
    if ( $failed ) {
        $say( '   Der Lauf wurde wegen eines Datenbankfehlers abgebrochen. Bereits entfernte Zeilen sind im Protokoll vermerkt, der Rest ist unverändert. Lauf nach Klärung des Fehlers wiederholen.' );
    } elseif ( $left > 0 ) {
        $say( '   Es sind noch tote Zuordnungen übrig, vermutlich ist zwischenzeitlich etwas geändert worden. Bitte den Lauf wiederholen.' );
    }
    $say( 'Kontrolle: wp --path=cms eval-file scripts/media-audit.php (Abschnitt 6).' );
} else {
    $say();
    $say( 'Vor dem Anwenden die Datenbank sichern: wp --path=cms db export _import/vor-pmxi-bereinigung-' . wp_date( 'Ymd' ) . '.sql' );
    $say( 'Zum Anwenden: PMXI_CLEANUP_APPLY=1 wp --path=cms eval-file scripts/pmxi-images-cleanup.php' );
}

// ── Protokoll schreiben ───────────────────────────────────────────────────────

if ( ! is_dir( $dir ) ) {
    wp_mkdir_p( $dir );
}
$log = $dir . '/pmxi-images-' . ( $apply ? 'bereinigung' : 'testlauf' ) . "-{$stamp}.csv";
$lh  = @fopen( $log, 'w' );
if ( $lh ) {
    fwrite( $lh, "\xEF\xBB\xBF" );
    fputcsv( $lh, array_merge( array( 'Aktion' ), $columns ), ';' );
    foreach ( $rows as $idx => $r ) {
        $line = array( $actions[ $idx ] );
        foreach ( $columns as $col ) {
            $line[] = (string) ( $r[ $col ] ?? '' );
        }
        fputcsv( $lh, $line, ';' );
    }
    fclose( $lh );
    $say( 'Protokoll: ' . $log );
}
