<?php
/**
 * macoffice: Mediathek aufräumen – Anhänge aus der Audit-Liste in den Papierkorb legen (oder zurückholen).
 *
 * Arbeitet auf der Kandidatenliste von scripts/media-audit.php (CSV in <Repo>/_import/media-audit/). Gelöscht wird
 * NICHTS endgültig: Anhänge kommen in den Mediathek-Papierkorb und lassen sich zurückholen. Ohne MEDIA_CLEANUP_APPLY=1
 * ist es ein reiner Testlauf, der nur anzeigt, was passieren würde.
 *
 * Ablauf:
 *   1. Audit frisch laufen lassen (dauert ca. 5 s):   wp --path=cms eval-file scripts/media-audit.php
 *   2. Testlauf (Standard: Gruppe 1):                  wp --path=cms eval-file scripts/media-cleanup.php
 *   3. Anwenden, erst mit kleinem Block:               MEDIA_CLEANUP_APPLY=1 MEDIA_CLEANUP_LIMIT=20 wp --path=cms eval-file scripts/media-cleanup.php
 *   4. Rückgängig:                                     MEDIA_CLEANUP_MODE=restore MEDIA_CLEANUP_APPLY=1 wp --path=cms eval-file scripts/media-cleanup.php
 *
 * Einstellungen (Umgebungsvariablen):
 *   MEDIA_CLEANUP_GROUP     Gruppen aus der Audit-CSV, Standard "1". Erlaubt: 1, 2, 3 (z. B. "1,3").
 *                           Gruppe 4 (kein Namens-Duplikat) ist nur einzeln möglich, siehe MEDIA_CLEANUP_IDS.
 *   MEDIA_CLEANUP_IDS       Nur diese Anhang-IDs (kommagetrennt, müssen in der CSV stehen, jede Gruppe). Ersetzt GROUP.
 *   MEDIA_CLEANUP_LIMIT     Höchstens so viele Anhänge pro Lauf (Standard: alle).
 *   MEDIA_CLEANUP_CSV       Pfad zu einer bestimmten Kandidaten-CSV (Standard: die neueste).
 *   MEDIA_CLEANUP_APPLY     "1" = tatsächlich ausführen. Sonst Testlauf.
 *   MEDIA_CLEANUP_MODE      "trash" (Standard) oder "restore" (vom Skript verschobene Anhänge zurückholen).
 *   MEDIA_CLEANUP_BATCH     Nur bei restore: nur den Block mit dieser Kennung zurückholen (steht im Protokoll), sonst alle.
 *   MEDIA_CLEANUP_FORCE     "1" = auch außerhalb von LocalDev erlauben (nur nach Backup, siehe unten).
 *
 * Voraussetzungen zum Anwenden (werden geprüft):
 *   - In der wp-config.php: define( 'MEDIA_TRASH', true );  (sonst gibt es keinen Mediathek-Papierkorb, und WordPress
 *     würde endgültig löschen) und EMPTY_TRASH_DAYS > 0. Für eine Beobachtungszeit von 60–90 Tagen:
 *     define( 'EMPTY_TRASH_DAYS', 90 );  (Standard sind 30 Tage, danach leert WordPress den Papierkorb automatisch.)
 *   - Die Audit-CSV ist höchstens 48 Stunden alt.
 *
 * Sicherheitsprüfungen je Anhang direkt vor dem Verschieben (sonst wird er übersprungen und im Protokoll vermerkt):
 *   - Anhang existiert, ist veröffentlicht ("inherit"), und seine Datei stimmt mit der CSV überein (gleiche Datenbank).
 *   - Er ist weder Titelbild, Produktgalerie noch Kategoriebild und nicht per Bild-ID im Beitragsinhalt eingebunden.
 *   - Gruppe 1: Die gleichnamige Kopie existiert und ist als Titelbild/Galerie/Kategoriebild oder im Inhalt eingebunden.
 *   - Gruppe 2: Die gleichnamige Kopie existiert.
 * Die breite Verwendungsprüfung (Optionen, ACF, Newsletter, URLs) macht das Audit, deshalb muss es frisch sein.
 *
 * Live/Staging: Nur nach vollständigem Backup (Datenbank UND uploads) und mit MEDIA_CLEANUP_FORCE=1. Die Anhang-IDs
 * der Audit-CSV gelten nur für die Datenbank, aus der sie stammen.
 *
 * Protokoll: <Repo>/_import/media-audit/bereinigung-<modus>-<datum>.csv (steht in der .gitignore).
 * Verschobene Anhänge tragen das Meta-Feld _macoffice_cleanup (= Kennung des Blocks) und lassen sich damit finden.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    fwrite( STDERR, "Bitte per WP-CLI ausführen: wp --path=cms eval-file scripts/media-cleanup.php\n" );
    exit( 1 );
}

if ( 'local' !== wp_get_environment_type() && '1' !== getenv( 'MEDIA_CLEANUP_FORCE' ) ) {
    WP_CLI::error( 'Nur für LocalDev gedacht (WP_ENVIRONMENT_TYPE=local). Auf Staging/Live nur nach Backup mit MEDIA_CLEANUP_FORCE=1.' );
}

if ( ! function_exists( 'macoffice_cleanup_ids' ) ) {
    /** Zahlen aus "123", "1,2,3" oder JSON-/PHP-Listen. */
    function macoffice_cleanup_ids( string $value ): array {
        $value = trim( $value );
        if ( '' === $value || strlen( $value ) > 100000 ) {
            return array();
        }
        if ( preg_match( '~^[\d,\s]+$~', $value ) ) {
            return array_values( array_filter( array_map( 'intval', preg_split( '~[,\s]+~', $value, -1, PREG_SPLIT_NO_EMPTY ) ) ) );
        }
        $ids = array();
        if ( preg_match_all( '~i:(\d+);~', $value, $m ) ) {
            $ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
        }
        if ( preg_match_all( '~s:\d+:"(\d{1,10})";~', $value, $m ) ) {
            $ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
        }
        return array_values( array_filter( $ids ) );
    }

    /** Anhang-IDs aus Beitragsinhalt (Block-Editor, klassische Bilder, Galerie-Shortcodes). */
    function macoffice_cleanup_content_ids( string $content ): array {
        $ids = array();
        if ( preg_match_all( '~wp-image-(\d+)~', $content, $m ) ) {
            $ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
        }
        if ( false !== strpos( $content, '<!-- wp:' ) ) {
            if ( preg_match_all( '~"(?:id|mediaId|imageId|attachmentId|backgroundImageId|posterId)"\s*:\s*(\d+)~', $content, $m ) ) {
                $ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
            }
            if ( preg_match_all( '~"ids"\s*:\s*\[([\d,\s"]+)\]~', $content, $m ) ) {
                foreach ( $m[1] as $list ) {
                    $ids = array_merge( $ids, array_map( 'intval', preg_split( '~[^\d]+~', $list, -1, PREG_SPLIT_NO_EMPTY ) ) );
                }
            }
        }
        if ( preg_match_all( '~\bids=["\']([\d,\s]+)["\']~', $content, $m ) ) {
            foreach ( $m[1] as $list ) {
                $ids = array_merge( $ids, array_map( 'intval', preg_split( '~[^\d]+~', $list, -1, PREG_SPLIT_NO_EMPTY ) ) );
            }
        }
        return array_values( array_filter( $ids ) );
    }

    function macoffice_cleanup_fmt( float $bytes ): string {
        $units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
        $i     = 0;
        while ( $bytes >= 1024 && $i < 4 ) {
            $bytes /= 1024;
            ++$i;
        }
        return number_format( $bytes, $i ? 1 : 0, ',', '.' ) . ' ' . $units[ $i ];
    }

    function macoffice_cleanup_n( $n ): string {
        return number_format( (float) $n, 0, ',', '.' );
    }
}

@set_time_limit( 0 );
@ini_set( 'memory_limit', '1024M' );

global $wpdb;
$wpdb->suppress_errors( true );

$mode  = strtolower( (string) getenv( 'MEDIA_CLEANUP_MODE' ) ?: 'trash' );
$apply = '1' === getenv( 'MEDIA_CLEANUP_APPLY' );
$limit = max( 0, (int) getenv( 'MEDIA_CLEANUP_LIMIT' ) );
$stamp = wp_date( 'Ymd-His' );
$dir   = dirname( untrailingslashit( ABSPATH ) ) . '/_import/media-audit';

if ( ! in_array( $mode, array( 'trash', 'restore' ), true ) ) {
    WP_CLI::error( 'MEDIA_CLEANUP_MODE muss "trash" oder "restore" sein.' );
}

$trash_days = defined( 'EMPTY_TRASH_DAYS' ) ? (int) EMPTY_TRASH_DAYS : 0;
$media_trash = defined( 'MEDIA_TRASH' ) && MEDIA_TRASH;

if ( $apply && ( ! $media_trash || $trash_days <= 0 ) ) {
    WP_CLI::error(
        "Zum Anwenden fehlt der Mediathek-Papierkorb: MEDIA_TRASH ist " . ( $media_trash ? 'an' : 'AUS' ) . ', EMPTY_TRASH_DAYS ist ' . $trash_days . ".\n" .
        "Bitte in cms/wp-config.php ergänzen (vor dem Eintrag \"That's all, stop editing\"):\n" .
        "    define( 'MEDIA_TRASH', true );\n    define( 'EMPTY_TRASH_DAYS', 90 );\n" .
        'Ohne das würde WordPress Anhänge endgültig löschen. Nichts wurde verändert.'
    );
}

$log_rows = array();
$say      = static function ( string $s = '' ): void {
    WP_CLI::log( $s );
};

// ── Zurückholen ───────────────────────────────────────────────────────────────

if ( 'restore' === $mode ) {
    $batch = (string) getenv( 'MEDIA_CLEANUP_BATCH' );
    $sql   = "SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_macoffice_cleanup' AND p.post_type = 'attachment' AND p.post_status = 'trash'";
    if ( '' !== $batch ) {
        $sql .= $wpdb->prepare( ' AND pm.meta_value = %s', $batch );
    }
    $sql .= ' ORDER BY pm.post_id ASC';
    $found = (array) $wpdb->get_results( $sql, ARRAY_A );
    $say( ( $apply ? 'ZURÜCKHOLEN' : 'TESTLAUF ZURÜCKHOLEN (es wird nichts geändert)' ) . ': ' . macoffice_cleanup_n( count( $found ) ) . ' Anhänge im Papierkorb mit Kennung' . ( '' !== $batch ? " {$batch}" : ' (alle Blöcke)' ) );
    $done = 0;
    foreach ( $found as $r ) {
        $id = (int) $r['post_id'];
        if ( $limit && $done >= $limit ) {
            break;
        }
        if ( $apply ) {
            $res = wp_untrash_post( $id );
            if ( $res ) {
                delete_post_meta( $id, '_macoffice_cleanup' );
                $log_rows[] = array( $id, 'zurückgeholt', $r['meta_value'] );
                ++$done;
            } else {
                $log_rows[] = array( $id, 'Fehler beim Zurückholen', $r['meta_value'] );
            }
        } else {
            $log_rows[] = array( $id, 'würde zurückgeholt', $r['meta_value'] );
            ++$done;
        }
    }
    $say( '   ' . macoffice_cleanup_n( $done ) . ( $apply ? ' zurückgeholt.' : ' würden zurückgeholt.' ) );
    $log_head = array( 'ID', 'Aktion', 'Block-Kennung' );
} else {

    // ── Kandidatenliste laden ─────────────────────────────────────────────────

    $csv = (string) getenv( 'MEDIA_CLEANUP_CSV' );
    if ( '' === $csv ) {
        $files = (array) glob( $dir . '/kandidaten-*.csv' );
        rsort( $files );
        $csv = $files[0] ?? '';
    }
    if ( '' === $csv || ! is_readable( $csv ) ) {
        WP_CLI::error( 'Keine Kandidaten-CSV gefunden. Erst das Audit laufen lassen: wp --path=cms eval-file scripts/media-audit.php' );
    }
    $age_h = ( time() - (int) filemtime( $csv ) ) / 3600;
    if ( $age_h > 48 ) {
        WP_CLI::error( 'Die Kandidaten-CSV ist ' . round( $age_h ) . ' Stunden alt (erlaubt: 48). Bitte das Audit neu laufen lassen: wp --path=cms eval-file scripts/media-audit.php' );
    }

    $fh = fopen( $csv, 'r' );
    $bom = fread( $fh, 3 );
    if ( "\xEF\xBB\xBF" !== $bom ) {
        rewind( $fh );
    }
    $head = (array) fgetcsv( $fh, 0, ';' );
    $need = array( 'ID', 'Datei', 'Gruppe', 'Verwendete Kopie (ID)', 'Bytes (inkl. Vorschaubilder)' );
    foreach ( $need as $col ) {
        if ( ! in_array( $col, $head, true ) ) {
            WP_CLI::error( "In der CSV fehlt die Spalte \"{$col}\". Sie stammt von einer älteren Audit-Version, bitte das Audit neu laufen lassen." );
        }
    }
    $csv_rows = array();
    while ( false !== ( $r = fgetcsv( $fh, 0, ';' ) ) ) {
        if ( count( $r ) !== count( $head ) ) {
            continue;
        }
        $row                       = array_combine( $head, $r );
        $csv_rows[ (int) $row['ID'] ] = $row;
    }
    fclose( $fh );

    // ── Auswahl ───────────────────────────────────────────────────────────────

    $wanted = array();
    $ids_env = trim( (string) getenv( 'MEDIA_CLEANUP_IDS' ) );
    $skip_unknown = array();
    if ( '' !== $ids_env ) {
        foreach ( macoffice_cleanup_ids( $ids_env ) as $id ) {
            if ( isset( $csv_rows[ $id ] ) ) {
                $wanted[] = $id;
            } else {
                $skip_unknown[] = $id;
            }
        }
        $selection = 'IDs: ' . implode( ', ', array_slice( $wanted, 0, 10 ) ) . ( count( $wanted ) > 10 ? ' …' : '' );
    } else {
        $groups_env = (string) getenv( 'MEDIA_CLEANUP_GROUP' ) ?: '1';
        $groups     = array_values( array_unique( array_filter( array_map( 'intval', preg_split( '~[,\s]+~', $groups_env, -1, PREG_SPLIT_NO_EMPTY ) ) ) ) );
        foreach ( $groups as $g ) {
            if ( $g < 1 || $g > 3 ) {
                WP_CLI::error( 'MEDIA_CLEANUP_GROUP erlaubt nur 1, 2 oder 3. Gruppe 4 (kein Namens-Duplikat) nur einzeln über MEDIA_CLEANUP_IDS.' );
            }
        }
        foreach ( $csv_rows as $id => $row ) {
            if ( in_array( (int) $row['Gruppe'], $groups, true ) ) {
                $wanted[] = $id;
            }
        }
        $selection = 'Gruppe ' . implode( ', ', $groups );
    }
    if ( $limit && count( $wanted ) > $limit ) {
        $wanted = array_slice( $wanted, 0, $limit );
    }

    $say( ( $apply ? 'IN DEN PAPIERKORB VERSCHIEBEN' : 'TESTLAUF (es wird nichts geändert)' ) . ' – ' . wp_date( 'd.m.Y H:i' ) );
    $say( '   Liste:      ' . basename( $csv ) . ' (' . round( $age_h, 1 ) . ' h alt, ' . macoffice_cleanup_n( count( $csv_rows ) ) . ' Kandidaten)' );
    $say( '   Auswahl:    ' . $selection . ' → ' . macoffice_cleanup_n( count( $wanted ) ) . ' Anhänge' . ( $limit ? " (Limit {$limit})" : '' ) );
    $say( '   Papierkorb: MEDIA_TRASH ' . ( $media_trash ? 'an' : 'AUS' ) . ', EMPTY_TRASH_DAYS ' . $trash_days . ( $trash_days > 0 && $trash_days < 60 ? ' (unter 60 Tage, die Beobachtungszeit wird kurz)' : '' ) );
    if ( ! $apply && ( ! $media_trash || $trash_days <= 0 ) ) {
        $say( '   Hinweis:    Zum Anwenden fehlt MEDIA_TRASH/EMPTY_TRASH_DAYS in der wp-config.php (Details im Kopf des Skripts).' );
    }
    if ( $skip_unknown ) {
        $say( '   Nicht in der CSV, übersprungen: ' . implode( ', ', $skip_unknown ) );
    }
    $say();

    // ── Schnellprüfung: Verwendung als Titelbild/Galerie/Kategoriebild und im Inhalt ──

    $in_use = array();
    foreach ( (array) $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_thumbnail_id', '_product_image_gallery')" ) as $v ) {
        foreach ( macoffice_cleanup_ids( (string) $v ) as $i ) {
            $in_use[ $i ] = 'Titelbild/Produktgalerie';
        }
    }
    if ( ! empty( $wpdb->termmeta ) ) {
        foreach ( (array) $wpdb->get_col( "SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id'" ) as $v ) {
            foreach ( macoffice_cleanup_ids( (string) $v ) as $i ) {
                $in_use[ $i ] = 'Kategoriebild';
            }
        }
    }
    $in_content = array();
    $last       = 0;
    do {
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('attachment', 'revision', 'auto-draft') ORDER BY ID ASC LIMIT 1000", $last ),
            ARRAY_A
        );
        foreach ( $rows as $r ) {
            $last = (int) $r['ID'];
            foreach ( macoffice_cleanup_content_ids( (string) $r['post_content'] . "\n" . (string) $r['post_excerpt'] ) as $i ) {
                $in_content[ $i ] = true;
            }
        }
    } while ( count( $rows ) === 1000 );

    // ── Einzelprüfung und Ausführung ──────────────────────────────────────────

    $reasons = array();
    $moved   = 0;
    $bytes   = 0;
    $first   = array();
    foreach ( $wanted as $n => $id ) {
        $row    = $csv_rows[ $id ];
        $group  = (int) $row['Gruppe'];
        $size   = (int) $row['Bytes (inkl. Vorschaubilder)'];
        $reason = '';
        $post   = get_post( $id );

        if ( ! $post || 'attachment' !== $post->post_type ) {
            $reason = 'Anhang existiert nicht mehr';
        } elseif ( 'inherit' !== $post->post_status ) {
            $reason = 'nicht veröffentlicht (Status ' . $post->post_status . ')';
        } elseif ( (string) get_post_meta( $id, '_wp_attached_file', true ) !== (string) $row['Datei'] ) {
            $reason = 'Datei stimmt nicht mit der CSV überein (andere Datenbank?)';
        } elseif ( isset( $in_use[ $id ] ) ) {
            $reason = 'wird verwendet (' . $in_use[ $id ] . ')';
        } elseif ( isset( $in_content[ $id ] ) ) {
            $reason = 'im Beitragsinhalt eingebunden';
        } elseif ( in_array( $group, array( 1, 2 ), true ) ) {
            $copy      = (int) $row['Verwendete Kopie (ID)'];
            $copy_post = $copy ? get_post( $copy ) : null;
            if ( ! $copy_post || 'attachment' !== $copy_post->post_type || 'inherit' !== $copy_post->post_status ) {
                $reason = 'gleichnamige Kopie #' . $copy . ' fehlt oder ist nicht veröffentlicht';
            } elseif ( 1 === $group && ! isset( $in_use[ $copy ] ) && ! isset( $in_content[ $copy ] ) ) {
                $reason = 'Kopie #' . $copy . ' ist per Schnellprüfung nicht mehr als verwendet nachweisbar';
            }
        }

        if ( '' !== $reason ) {
            $reasons[ $reason ] = ( $reasons[ $reason ] ?? 0 ) + 1;
            $log_rows[]         = array( $id, $row['Datei'], $group, $size, 'übersprungen', $reason, '' );
            continue;
        }

        if ( $apply ) {
            $res = wp_trash_post( $id );
            if ( ! $res ) {
                $reasons['wp_trash_post ist fehlgeschlagen'] = ( $reasons['wp_trash_post ist fehlgeschlagen'] ?? 0 ) + 1;
                $log_rows[] = array( $id, $row['Datei'], $group, $size, 'Fehler', 'wp_trash_post ist fehlgeschlagen', '' );
                continue;
            }
            add_post_meta( $id, '_macoffice_cleanup', $stamp, true );
            $log_rows[] = array( $id, $row['Datei'], $group, $size, 'in den Papierkorb verschoben', '', $stamp );
        } else {
            $log_rows[] = array( $id, $row['Datei'], $group, $size, 'würde in den Papierkorb verschoben', '', '' );
        }
        ++$moved;
        $bytes += $size;
        if ( count( $first ) < 8 ) {
            $first[] = '#' . $id . '  ' . $row['Datei'];
        }
        if ( $apply && 0 === ( $moved % 100 ) ) {
            $say( '   … ' . macoffice_cleanup_n( $moved ) . ' verschoben' );
        }
    }

    $say( ( $apply ? 'VERSCHOBEN: ' : 'WÜRDEN VERSCHOBEN: ' ) . macoffice_cleanup_n( $moved ) . ' von ' . macoffice_cleanup_n( count( $wanted ) ) . ' (' . macoffice_cleanup_fmt( $bytes ) . ' inkl. Vorschaubilder)' );
    foreach ( $first as $line ) {
        $say( '      ' . $line );
    }
    if ( $moved > count( $first ) ) {
        $say( '      … und ' . macoffice_cleanup_n( $moved - count( $first ) ) . ' weitere (alle im Protokoll)' );
    }
    if ( $reasons ) {
        $say( 'ÜBERSPRUNGEN:' );
        arsort( $reasons );
        foreach ( $reasons as $why => $c ) {
            $say( '      ' . str_pad( macoffice_cleanup_n( $c ), 6, ' ', STR_PAD_LEFT ) . '  ' . $why );
        }
    }
    $log_head = array( 'ID', 'Datei', 'Gruppe', 'Bytes (inkl. Vorschaubilder)', 'Aktion', 'Grund', 'Block-Kennung' );
    if ( $apply && $moved ) {
        $say();
        $say( 'Block-Kennung: ' . $stamp . '  (zurückholen: MEDIA_CLEANUP_MODE=restore MEDIA_CLEANUP_BATCH=' . $stamp . ' MEDIA_CLEANUP_APPLY=1 wp --path=cms eval-file scripts/media-cleanup.php)' );
        $say( 'Die Anhänge liegen jetzt im Mediathek-Papierkorb. Endgültig gelöscht werden sie erst mit "Papierkorb leeren" oder nach ' . $trash_days . ' Tagen automatisch.' );
    } elseif ( ! $apply && $moved ) {
        $say();
        $say( 'Zum Anwenden (erst kleiner Block): MEDIA_CLEANUP_APPLY=1 MEDIA_CLEANUP_LIMIT=20 wp --path=cms eval-file scripts/media-cleanup.php' );
    }
}

// ── Protokoll schreiben ───────────────────────────────────────────────────────

if ( $log_rows ) {
    if ( ! is_dir( $dir ) ) {
        wp_mkdir_p( $dir );
    }
    $log = $dir . '/bereinigung-' . $mode . ( $apply ? '' : '-testlauf' ) . "-{$stamp}.csv";
    $lh  = @fopen( $log, 'w' );
    if ( $lh ) {
        fwrite( $lh, "\xEF\xBB\xBF" );
        fputcsv( $lh, $log_head, ';' );
        foreach ( $log_rows as $r ) {
            fputcsv( $lh, $r, ';' );
        }
        fclose( $lh );
        $say( 'Protokoll: ' . $log );
    }
}
