<?php
/**
 * macoffice: Mediathek- und Datenbank-Analyse (nur lesen, ändert nichts).
 *
 * Nur für LocalDev (Live-Dump eingespielt):
 *   wp --path=cms eval-file scripts/media-audit.php
 *
 * Was das Skript tut (ausschließlich SELECT-Abfragen):
 *   1. Mediathek: Anzahl und (aus den Metadaten errechnete) Größe der Anhänge, Verdachtsfälle für Duplikate.
 *   2. Verwendung: Welche Anhänge sind irgendwo eingebunden (Titelbild, Produktgalerie, ACF-Felder, Inhalte,
 *      Optionen, Kategoriebilder, Newsletter/Formulare von Fluent*)? Alle übrigen sind "Kandidaten".
 *   3. Kandidaten nach Zuordnung sortiert (an vorhandenem Beitrag angehängt / ohne Zuordnung / Eltern gelöscht).
 *      Bei Kandidaten mit gleichnamigem Anhang: Wird eine andere Kopie verwendet, und ist sie gleich groß?
 *   4. Datenbank: größte Tabellen, Beitragsarten, verwaiste Meta-Zeilen, Optionen, Action Scheduler.
 *   5. WP All Import: Einstellungen der Importe (nur Bild- und Lösch-Optionen, keine Zugangsdaten).
 *
 * Ergebnis: Zusammenfassung im Terminal sowie zwei Dateien in <Repo>/_import/media-audit/ (steht in der .gitignore):
 *   zusammenfassung-<datum>.txt und kandidaten-<datum>.csv
 *
 * Wichtig: "Kandidat" heißt nur "keine Verwendung gefunden". Nichts wird gelöscht oder verändert. Die Prüfung ist
 * bewusst großzügig (im Zweifel gilt ein Anhang als verwendet). Dateien auf der Festplatte werden nicht geprüft.
 * Die Log-Tabellen sind im Live-Dump ohne Daten exportiert, ihre Größe zeigt LocalDev daher nicht.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    fwrite( STDERR, "Bitte per WP-CLI ausführen: wp --path=cms eval-file scripts/media-audit.php\n" );
    exit( 1 );
}

if ( 'local' !== wp_get_environment_type() && '1' !== getenv( 'MEDIA_AUDIT_FORCE' ) ) {
    WP_CLI::error( 'Nur für LocalDev gedacht (WP_ENVIRONMENT_TYPE=local). Mit MEDIA_AUDIT_FORCE=1 trotzdem ausführen.' );
}

if ( ! function_exists( 'macoffice_audit_norm' ) ) {
    /** Dateipfad vereinheitlichen: ohne Größen-Suffix (-300x200), -scaled, -rotated, -e<Zeitstempel>; klein geschrieben. */
    function macoffice_audit_norm( string $path ): string {
        $path = strtolower( rawurldecode( ltrim( str_replace( '\\', '/', $path ), '/' ) ) );
        $path = preg_replace( '~-\d{1,5}x\d{1,5}(?=\.[a-z0-9]+$)~', '', $path );
        $path = preg_replace( '~-(?:scaled|rotated)(?=\.[a-z0-9]+$)~', '', $path );
        $path = preg_replace( '~-e\d{10,}(?=\.[a-z0-9]+$)~', '', $path );
        return (string) $path;
    }

    /** Upload-Pfade (relativ zu wp-content/uploads) aus beliebigem Text, auch aus JSON mit maskierten Schrägstrichen. */
    function macoffice_audit_paths( string $text ): array {
        if ( false === stripos( $text, 'wp-content' ) ) {
            return array();
        }
        $text = str_replace( '\/', '/', $text );
        if ( ! preg_match_all( '~wp-content/uploads/([^\s"\'<>()\\\\?#,;]+\.[A-Za-z0-9]{2,5})~i', $text, $m ) ) {
            return array();
        }
        $out = array();
        foreach ( $m[1] as $path ) {
            $out[ macoffice_audit_norm( $path ) ] = true;
        }
        return array_keys( $out );
    }

    /** Zahlen aus Werten wie "123", "1,2,3", Serialisiertem (a:2:{i:0;s:3:"123";…}) oder JSON-Listen. */
    function macoffice_audit_ids( string $value ): array {
        $value = trim( $value );
        if ( '' === $value || strlen( $value ) > 100000 ) {
            return array();
        }
        $ids = array();
        if ( preg_match( '~^\d+$~', $value ) ) {
            $ids[] = (int) $value;
        } elseif ( preg_match( '~^[\d,\s]+$~', $value ) ) {
            foreach ( preg_split( '~[,\s]+~', $value, -1, PREG_SPLIT_NO_EMPTY ) as $n ) {
                $ids[] = (int) $n;
            }
        } elseif ( preg_match( '~^(?:a|i|s):~', $value ) ) {
            if ( preg_match_all( '~i:(\d+);~', $value, $m ) ) {
                $ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
            }
            if ( preg_match_all( '~s:\d+:"(\d{1,10})";~', $value, $m ) ) {
                $ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
            }
        } elseif ( preg_match( '~^[\[{]~', $value ) && preg_match_all( '~(?<![\d.])(\d{1,10})(?![\d.])~', $value, $m ) ) {
            $ids = array_map( 'intval', $m[1] );
        }
        return array_filter( $ids );
    }

    /** Anhang-IDs aus Beitragsinhalt (Block-Editor, Klassische Bilder, Galerie-Shortcodes). */
    function macoffice_audit_content_ids( string $content ): array {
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
        return array_filter( $ids );
    }

    function macoffice_audit_fmt( float $bytes ): string {
        $units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
        $i     = 0;
        while ( $bytes >= 1024 && $i < 4 ) {
            $bytes /= 1024;
            ++$i;
        }
        return number_format( $bytes, $i ? 1 : 0, ',', '.' ) . ' ' . $units[ $i ];
    }

    function macoffice_audit_n( $n ): string {
        return number_format( (float) $n, 0, ',', '.' );
    }
}

@set_time_limit( 0 );
@ini_set( 'memory_limit', '2048M' );

global $wpdb;
$wpdb->suppress_errors( true );
$p = $wpdb->prefix;

$started = microtime( true );
$lines   = array();
$say     = static function ( string $s = '' ) use ( &$lines ): void {
    $lines[] = $s;
    WP_CLI::log( $s );
};

// ── 1. Anhänge laden ──────────────────────────────────────────────────────────

WP_CLI::log( 'Lade Anhänge …' );
$att     = array();
$by_path = array();
$last    = 0;
do {
    $rows = (array) $wpdb->get_results(
        $wpdb->prepare( "SELECT ID, post_parent, post_date, post_mime_type FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID > %d ORDER BY ID ASC LIMIT 5000", $last ),
        ARRAY_A
    );
    if ( ! $rows ) {
        break;
    }
    $ids = array();
    foreach ( $rows as $r ) {
        $id         = (int) $r['ID'];
        $last       = $id;
        $ids[]      = $id;
        $att[ $id ] = array(
            'parent'   => (int) $r['post_parent'],
            'date'     => substr( (string) $r['post_date'], 0, 10 ),
            'mime'     => (string) $r['post_mime_type'],
            'file'     => '',
            'size'     => 0,
            'osize'    => 0, // Größe der Originaldatei (ohne Vorschaubilder), 0 = unbekannt
            'has_size' => false,
        );
    }
    $metas = (array) $wpdb->get_results(
        "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', $ids ) . ") AND meta_key IN ('_wp_attached_file', '_wp_attachment_metadata')",
        ARRAY_A
    );
    foreach ( $metas as $m ) {
        $id = (int) $m['post_id'];
        if ( '_wp_attached_file' === $m['meta_key'] ) {
            $att[ $id ]['file']                                    = (string) $m['meta_value'];
            $by_path[ macoffice_audit_norm( (string) $m['meta_value'] ) ][] = $id;
        } else {
            $v = (string) $m['meta_value'];
            if ( preg_match_all( '~s:8:"filesize";i:(\d+);~', $v, $sz ) ) {
                $att[ $id ]['size']     = (int) array_sum( array_map( 'intval', $sz[1] ) );
                $att[ $id ]['has_size'] = true;
            }
            // Erste "filesize"-Angabe vor "sizes" = Originaldatei (bei manchen Anhängen fehlt sie, dann bleibt 0)
            $pos_fs    = strpos( $v, 's:8:"filesize"' );
            $pos_sizes = strpos( $v, 's:5:"sizes"' );
            if ( false !== $pos_fs && ( false === $pos_sizes || $pos_fs < $pos_sizes ) && preg_match( '~s:8:"filesize";i:(\d+);~', $v, $fs ) ) {
                $att[ $id ]['osize'] = (int) $fs[1];
            }
            if ( preg_match( '~s:14:"original_image";s:\d+:"([^"]+)"~', $v, $o ) && '' !== $att[ $id ]['file'] ) {
                $dir                                   = dirname( $att[ $id ]['file'] );
                $by_path[ macoffice_audit_norm( ( '.' === $dir ? '' : $dir . '/' ) . $o[1] ) ][] = $id;
            }
        }
    }
} while ( count( $rows ) === 5000 );
unset( $rows, $metas );

// Anhänge, deren Datei-Meta erst nach dem Original-Bild kam (Reihenfolge der Zeilen ist nicht garantiert)
foreach ( $by_path as $path => $list ) {
    $by_path[ $path ] = array_values( array_unique( $list ) );
}

// ── 2. Verwendung ermitteln ───────────────────────────────────────────────────

$used      = array(); // id => Quelle
$path_refs = array(); // normierter Pfad => Quelle
$mark      = static function ( array $ids, string $source ) use ( &$used, &$att ): void {
    foreach ( $ids as $id ) {
        if ( isset( $att[ $id ] ) && ! isset( $used[ $id ] ) ) {
            $used[ $id ] = $source;
        }
    }
};
$mark_paths = static function ( array $paths, string $source ) use ( &$path_refs ): void {
    foreach ( $paths as $path ) {
        if ( ! isset( $path_refs[ $path ] ) ) {
            $path_refs[ $path ] = $source;
        }
    }
};

// ACF: Feldtypen (nur falls die Feldgruppen in der Datenbank liegen) und Zuordnung "_feldname" => field_xxx
$acf_types = array();
foreach ( (array) $wpdb->get_results( "SELECT post_name, post_content FROM {$wpdb->posts} WHERE post_type = 'acf-field'", ARRAY_A ) as $r ) {
    if ( preg_match( '~s:4:"type";s:\d+:"([a-z_]+)"~', (string) $r['post_content'], $m ) ) {
        $acf_types[ $r['post_name'] ] = $m[1];
    }
}

$scan_meta = static function ( string $table, string $owner_col, ?string $where, callable $cb ) use ( $wpdb ): int {
    $last  = 0;
    $total = 0;
    do {
        $sql  = "SELECT meta_id, {$owner_col} AS owner, meta_key, meta_value FROM {$table} WHERE meta_id > %d" . ( $where ? " AND ({$where})" : '' ) . ' ORDER BY meta_id ASC LIMIT 20000';
        $rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $last ), ARRAY_A );
        foreach ( $rows as $r ) {
            $last = (int) $r['meta_id'];
            ++$total;
            $cb( (int) $r['owner'], (string) $r['meta_key'], (string) $r['meta_value'] );
        }
    } while ( count( $rows ) === 20000 );
    return $total;
};

$meta_tables = array(
    'Beitrags-Meta' => array( $wpdb->postmeta, 'post_id', true ),
);
if ( ! empty( $wpdb->termmeta ) ) {
    $meta_tables['Term-Meta'] = array( $wpdb->termmeta, 'term_id', false );
}

foreach ( $meta_tables as $label => list( $table, $owner_col, $is_post ) ) {
    WP_CLI::log( "Durchsuche {$label} (kann einige Minuten dauern) …" );
    $acf_ref = array();
    $scan_meta(
        $table,
        $owner_col,
        "meta_value LIKE 'field%%'",
        static function ( int $owner, string $key, string $value ) use ( &$acf_ref ): void {
            if ( '_' === substr( $key, 0, 1 ) && 0 === strpos( $value, 'field_' ) ) {
                $acf_ref[ $owner . '|' . substr( $key, 1 ) ] = $value;
            }
        }
    );
    $rows_total = $scan_meta(
        $table,
        $owner_col,
        null,
        static function ( int $owner, string $key, string $value ) use ( &$att, &$acf_ref, $acf_types, $is_post, $mark, $mark_paths ): void {
            // Eigene Meta-Daten der Anhänge enthalten nur deren eigene Pfade
            if ( $is_post && isset( $att[ $owner ] ) ) {
                return;
            }
            if ( strlen( $value ) > 200000 ) {
                return;
            }
            if ( '_thumbnail_id' === $key || 'thumbnail_id' === $key ) {
                $mark( macoffice_audit_ids( $value ), $is_post ? 'Titelbild' : 'Kategoriebild' );
            } elseif ( '_product_image_gallery' === $key ) {
                $mark( macoffice_audit_ids( $value ), 'Produktgalerie' );
            } elseif ( isset( $acf_ref[ $owner . '|' . $key ] ) ) {
                $type = $acf_types[ $acf_ref[ $owner . '|' . $key ] ] ?? null;
                if ( null === $type || in_array( $type, array( 'image', 'gallery', 'file' ), true ) ) {
                    $mark( macoffice_audit_ids( $value ), 'ACF-Feld' );
                }
            } elseif ( preg_match( '~(image|img|thumb|logo|icon|attachment|media|gallery|photo|banner|background|poster)~i', $key ) ) {
                $mark( macoffice_audit_ids( $value ), 'Meta-Feld (Name deutet auf Bild)' );
            }
            if ( false !== stripos( $value, 'wp-content' ) ) {
                $mark_paths( macoffice_audit_paths( $value ), 'URL in Meta-Feld' );
            }
        }
    );
    WP_CLI::log( '  ' . macoffice_audit_n( $rows_total ) . ' Zeilen geprüft.' );
}

// Beitragsinhalte (alle Beitragsarten außer Anhänge, Revisionen, Auto-Entwürfe)
WP_CLI::log( 'Durchsuche Beitragsinhalte …' );
$last        = 0;
$posts_total = 0;
do {
    $rows = (array) $wpdb->get_results(
        $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('attachment', 'revision', 'auto-draft') ORDER BY ID ASC LIMIT 1000", $last ),
        ARRAY_A
    );
    foreach ( $rows as $r ) {
        $last = (int) $r['ID'];
        ++$posts_total;
        $text = (string) $r['post_content'] . "\n" . (string) $r['post_excerpt'];
        $mark( macoffice_audit_content_ids( $text ), 'Beitragsinhalt' );
        $mark_paths( macoffice_audit_paths( $text ), 'URL im Beitragsinhalt' );
    }
} while ( count( $rows ) === 1000 );
WP_CLI::log( '  ' . macoffice_audit_n( $posts_total ) . ' Beiträge geprüft.' );

// Optionen (Theme-Einstellungen, Widgets, ACF-Optionsseiten, Logo, Favicon)
WP_CLI::log( 'Durchsuche Optionen …' );
$last = 0;
do {
    $rows = (array) $wpdb->get_results(
        $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_id > %d AND option_name NOT LIKE '_transient_%%' AND option_name NOT LIKE '_site_transient_%%' ORDER BY option_id ASC LIMIT 2000", $last ),
        ARRAY_A
    );
    foreach ( $rows as $r ) {
        $last  = (int) $r['option_id'];
        $name  = (string) $r['option_name'];
        $value = (string) $r['option_value'];
        if ( strlen( $value ) > 2000000 ) {
            continue;
        }
        if ( preg_match( '~^(site_icon|site_logo|woocommerce_placeholder_image)$|^theme_mods_|^options_|^widget_|logo|image|icon~i', $name ) ) {
            $mark( macoffice_audit_ids( $value ), 'Option' );
        }
        $mark_paths( macoffice_audit_paths( $value ), 'URL in Option' );
    }
} while ( count( $rows ) === 2000 );

// Newsletter, Automationen, Formulare (Fluent*): nur wenn die Tabellen existieren
$extra_sources = array(
    $p . 'fc_campaigns'        => array( 'email_body', 'settings' ),
    $p . 'fc_funnels'          => array( 'settings' ),
    $p . 'fc_funnel_sequences' => array( 'settings' ),
    $p . 'fluentform_forms'    => array( 'form_fields', 'settings' ),
);
$extra_done = array();
foreach ( $extra_sources as $table => $columns ) {
    $wpdb->last_error = '';
    $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" );
    if ( $wpdb->last_error ) {
        continue;
    }
    $last = 0;
    do {
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare( 'SELECT id, ' . implode( ', ', $columns ) . " FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 200", $last ),
            ARRAY_A
        );
        if ( $wpdb->last_error ) {
            break;
        }
        foreach ( $rows as $r ) {
            $last = (int) $r['id'];
            $text = '';
            foreach ( $columns as $col ) {
                $text .= (string) ( $r[ $col ] ?? '' ) . "\n";
            }
            $mark( macoffice_audit_content_ids( $text ), 'Newsletter/Formular' );
            $mark_paths( macoffice_audit_paths( $text ), 'URL in Newsletter/Formular' );
        }
    } while ( count( $rows ) === 200 );
    $extra_done[] = substr( $table, strlen( $p ) );
}

// Pfad-Verweise den Anhängen zuordnen
$by_url = 0;
foreach ( $path_refs as $path => $source ) {
    foreach ( $by_path[ $path ] ?? array() as $id ) {
        if ( ! isset( $used[ $id ] ) ) {
            $used[ $id ] = $source;
            ++$by_url;
        }
    }
}

// ── 3. Kandidaten einordnen ───────────────────────────────────────────────────

$candidates = array();
foreach ( $att as $id => $a ) {
    if ( ! isset( $used[ $id ] ) ) {
        $candidates[] = $id;
    }
}

$parents = array();
$pids    = array_values( array_unique( array_filter( array_map( static fn( $id ) => $att[ $id ]['parent'], $candidates ) ) ) );
foreach ( array_chunk( $pids, 2000 ) as $chunk ) {
    foreach ( (array) $wpdb->get_results( "SELECT ID, post_type, post_status FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', array_map( 'intval', $chunk ) ) . ')', ARRAY_A ) as $r ) {
        $parents[ (int) $r['ID'] ] = array( $r['post_type'], $r['post_status'] );
    }
}

$class_of = static function ( int $id ) use ( $att, $parents ): array {
    $pid = $att[ $id ]['parent'];
    if ( 0 === $pid ) {
        return array( 'B ohne Zuordnung', '', '' );
    }
    if ( isset( $parents[ $pid ] ) && ! in_array( $parents[ $pid ][1], array( 'trash', 'auto-draft' ), true ) ) {
        return array( 'A an vorhandenem Beitrag angehängt', $parents[ $pid ][0], $parents[ $pid ][1] );
    }
    return array( 'C Eltern gelöscht oder im Papierkorb', $parents[ $pid ][0] ?? '', $parents[ $pid ][1] ?? 'gelöscht' );
};

// Duplikate nach Dateiname (Verdacht: "name.jpg", "name-1.jpg", "name-2.jpg" …)
$groups = array();
foreach ( $att as $id => $a ) {
    if ( '' === $a['file'] ) {
        continue;
    }
    $key              = preg_replace( '~-\d{1,2}(?=\.[a-z0-9]+$)~', '', macoffice_audit_norm( basename( $a['file'] ) ) );
    $groups[ $key ][] = $id;
}
$dup_group_size = array();
$dup_surplus    = 0;
$dup_bytes      = 0;
$dup_top        = array();
foreach ( $groups as $key => $list ) {
    if ( count( $list ) < 2 ) {
        continue;
    }
    foreach ( $list as $id ) {
        $dup_group_size[ $id ] = count( $list );
    }
    $dup_surplus += count( $list ) - 1;
    sort( $list );
    foreach ( array_slice( $list, 1 ) as $id ) {
        $dup_bytes += $att[ $id ]['size'];
    }
    $dup_top[ $key ] = count( $list );
}
arsort( $dup_top );

// Pro Kandidat: Gibt es eine gleichnamige Kopie, die verwendet wird, und ist sie gleich groß?
//   Gruppe 1: gleichnamige Kopie wird verwendet UND hat dieselbe Dateigröße (praktisch sicher dieselbe Datei)
//   Gruppe 2: gleichnamige Kopie wird verwendet, Größe weicht ab oder ist unbekannt (Bild vergleichen)
//   Gruppe 3: Namens-Duplikat, aber keine Kopie wird verwendet (das Bild kommt gar nicht vor)
//   Gruppe 4: kein Namens-Duplikat (einzeln prüfen)
$group_of = array();
foreach ( $groups as $key => $list ) {
    if ( count( $list ) >= 2 ) {
        foreach ( $list as $gid ) {
            $group_of[ $gid ] = $key;
        }
    }
}
$wave_labels = array(
    1 => '1 gleichnamige Kopie verwendet, gleich groß',
    2 => '2 gleichnamige Kopie verwendet, Größe abweichend/unbekannt',
    3 => '3 gleichnamige Kopien alle ungenutzt',
    4 => '4 kein Namens-Duplikat',
);
$cand_info = array();
foreach ( $candidates as $id ) {
    $info = array( 'wave' => 4, 'copy' => '', 'used' => '' );
    if ( isset( $group_of[ $id ] ) ) {
        $used_copy = 0;
        $same_copy = 0;
        foreach ( $groups[ $group_of[ $id ] ] as $other ) {
            if ( $other === $id || ! isset( $used[ $other ] ) ) {
                continue;
            }
            $used_copy = $used_copy ?: $other;
            if ( ! $same_copy && $att[ $id ]['osize'] > 0 && $att[ $id ]['osize'] === $att[ $other ]['osize'] ) {
                $same_copy = $other;
            }
        }
        if ( $same_copy ) {
            $info = array( 'wave' => 1, 'copy' => $same_copy, 'used' => 'ja' );
        } elseif ( $used_copy ) {
            $info = array( 'wave' => 2, 'copy' => $used_copy, 'used' => 'ja' );
        } else {
            $info = array( 'wave' => 3, 'copy' => '', 'used' => 'nein' );
        }
    }
    $cand_info[ $id ] = $info;
}

// ── Auswertung ausgeben ───────────────────────────────────────────────────────

$sum_size = static function ( array $ids ) use ( $att ): int {
    $s = 0;
    foreach ( $ids as $id ) {
        $s += $att[ $id ]['size'];
    }
    return $s;
};

$say( 'MEDIA-AUDIT macoffice (nur lesen) – ' . wp_date( 'd.m.Y H:i' ) );
$say( str_repeat( '=', 60 ) );
$say();

$no_size = 0;
$by_mime = array();
$by_year = array();
foreach ( $att as $a ) {
    $no_size += $a['has_size'] ? 0 : 1;
    $top      = explode( '/', $a['mime'] )[0] ?: 'unbekannt';
    $by_mime[ $top ] = ( $by_mime[ $top ] ?? 0 ) + 1;
    $y               = substr( $a['date'], 0, 4 ) ?: '?';
    $by_year[ $y ]   = ( $by_year[ $y ] ?? 0 ) + 1;
}
ksort( $by_year );
arsort( $by_mime );

$say( '1. MEDIATHEK' );
$say( '   Anhänge gesamt:        ' . macoffice_audit_n( count( $att ) ) );
$say( '   Größe laut Metadaten:  ' . macoffice_audit_fmt( $sum_size( array_keys( $att ) ) ) . ' (inkl. Vorschaubilder; ohne Angabe: ' . macoffice_audit_n( $no_size ) . ' Anhänge)' );
$say( '   nach Art:              ' . implode( ', ', array_map( static fn( $k, $v ) => "{$k} " . macoffice_audit_n( $v ), array_keys( $by_mime ), $by_mime ) ) );
$say( '   nach Jahr:             ' . implode( ', ', array_map( static fn( $k, $v ) => "{$k}: " . macoffice_audit_n( $v ), array_keys( $by_year ), $by_year ) ) );
$say();

$say( '2. VERWENDUNG' );
$srcs = array_count_values( $used );
arsort( $srcs );
$say( '   verwendet:             ' . macoffice_audit_n( count( $used ) ) . ' (' . macoffice_audit_fmt( $sum_size( array_keys( $used ) ) ) . ')' );
foreach ( $srcs as $src => $n ) {
    $say( '      - ' . str_pad( $src, 36 ) . macoffice_audit_n( $n ) );
}
$say( '   Kandidaten (keine Verwendung gefunden): ' . macoffice_audit_n( count( $candidates ) ) . ' (' . macoffice_audit_fmt( $sum_size( $candidates ) ) . ')' );
if ( $extra_done ) {
    $say( '   zusätzlich durchsucht:  ' . implode( ', ', $extra_done ) );
} else {
    $say( '   Hinweis: Fluent-Tabellen (Newsletter/Formulare) nicht gefunden, dort eingebundene Bilder wurden NICHT berücksichtigt.' );
}
$say();

$say( '3. KANDIDATEN NACH ZUORDNUNG' );
$by_class  = array();
$by_parent = array();
foreach ( $candidates as $id ) {
    list( $class, $ptype ) = $class_of( $id );
    $by_class[ $class ][]  = $id;
    if ( 0 === strpos( $class, 'A' ) ) {
        $by_parent[ $ptype ][] = $id;
    }
}
ksort( $by_class );
foreach ( $by_class as $class => $list ) {
    $say( '   ' . str_pad( $class, 40 ) . str_pad( macoffice_audit_n( count( $list ) ), 10, ' ', STR_PAD_LEFT ) . '   ' . macoffice_audit_fmt( $sum_size( $list ) ) );
}
foreach ( $by_parent as $ptype => $list ) {
    $say( '      davon an "' . $ptype . '": ' . macoffice_audit_n( count( $list ) ) . ' (' . macoffice_audit_fmt( $sum_size( $list ) ) . ')' );
}
$dups_in_candidates = 0;
foreach ( $candidates as $id ) {
    $dups_in_candidates += isset( $dup_group_size[ $id ] ) ? 1 : 0;
}
$say( '   davon mit Namens-Duplikat in der Mediathek: ' . macoffice_audit_n( $dups_in_candidates ) );
$wave_ids = array( 1 => array(), 2 => array(), 3 => array(), 4 => array() );
foreach ( $cand_info as $id => $info ) {
    $wave_ids[ $info['wave'] ][] = $id;
}
$say( '   Einteilung für das Aufräumen (Spalte "Gruppe" in der CSV, Größen inkl. Vorschaubilder):' );
foreach ( $wave_labels as $w => $label ) {
    $say( '      ' . str_pad( 'Gruppe ' . $label, 66 ) . str_pad( macoffice_audit_n( count( $wave_ids[ $w ] ) ), 7, ' ', STR_PAD_LEFT ) . '   ' . macoffice_audit_fmt( $sum_size( $wave_ids[ $w ] ) ) );
}
$say( '      Gruppe 1 ist die sicherste Auswahl: dieselbe Datei existiert als verwendete Kopie. Die Gleichheit wird nur über Name' );
$say( '      und Dateigröße angenommen (der Dateiinhalt wird nicht verglichen). Gruppen 2 bis 4 vor dem Löschen einzeln ansehen.' );
$say();

$say( '4. DUPLIKATE (Verdacht nach Dateiname, auch verwendete)' );
$say( '   Namen mit mehreren Anhängen: ' . macoffice_audit_n( count( $dup_top ) ) . ', überzählige Anhänge: ' . macoffice_audit_n( $dup_surplus ) . ' (' . macoffice_audit_fmt( $dup_bytes ) . ')' );
foreach ( array_slice( $dup_top, 0, 8, true ) as $name => $n ) {
    $say( "      {$n}x  {$name}" );
}
$say();

$say( '5. DATENBANK' );
$tables = (array) $wpdb->get_results(
    'SELECT table_name AS n, ROUND((data_length + index_length) / 1024 / 1024, 1) AS mb, table_rows AS r FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY (data_length + index_length) DESC LIMIT 15',
    ARRAY_A
);
if ( $tables ) {
    $total_mb = (float) $wpdb->get_var( 'SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) FROM information_schema.tables WHERE table_schema = DATABASE()' );
    $say( '   Gesamt lokal: ' . number_format( $total_mb, 1, ',', '.' ) . ' MB (Log-Tabellen sind im Dump leer, live also größer). Größte Tabellen:' );
    foreach ( $tables as $t ) {
        $say( '      ' . str_pad( (string) $t['n'], 40 ) . str_pad( number_format( (float) $t['mb'], 1, ',', '.' ) . ' MB', 12, ' ', STR_PAD_LEFT ) . '  ~' . macoffice_audit_n( $t['r'] ) . ' Zeilen' );
    }
} else {
    $say( '   Tabellengrößen nicht lesbar (information_schema).' );
}
$say( '   Beiträge nach Art/Status (häufigste):' );
foreach ( (array) $wpdb->get_results( "SELECT post_type, post_status, COUNT(*) AS c FROM {$wpdb->posts} GROUP BY post_type, post_status ORDER BY c DESC LIMIT 12", ARRAY_A ) as $r ) {
    $say( '      ' . str_pad( $r['post_type'] . ' / ' . $r['post_status'], 40 ) . macoffice_audit_n( $r['c'] ) );
}
$orphans = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
$say( '   Meta-Zeilen ohne Beitrag (verwaist): ' . macoffice_audit_n( $orphans ) );
$say( '   Revisionen: ' . macoffice_audit_n( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ) ) . ', Auto-Entwürfe: ' . macoffice_audit_n( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ) ) );
$opt = $wpdb->get_row( "SELECT COUNT(*) AS c, SUM(LENGTH(option_value)) AS b FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_site_transient_%'", ARRAY_A );
$say( '   Transienten in den Optionen: ' . macoffice_audit_n( $opt['c'] ?? 0 ) . ' (' . macoffice_audit_fmt( (float) ( $opt['b'] ?? 0 ) ) . ')' );
$as = (array) $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$p}actionscheduler_actions GROUP BY status", ARRAY_A );
if ( $as ) {
    $say( '   Action Scheduler: ' . implode( ', ', array_map( static fn( $r ) => $r['status'] . ' ' . macoffice_audit_n( $r['c'] ), $as ) ) );
}
$say();

$say( '6. WP ALL IMPORT' );
$wpdb->last_error = '';
$imports          = (array) $wpdb->get_results( "SELECT * FROM {$p}pmxi_imports ORDER BY id ASC", ARRAY_A );
if ( $imports ) {
    foreach ( $imports as $imp ) {
        $name = (string) ( $imp['friendly_name'] ?? '' ) ?: (string) ( $imp['name'] ?? '' );
        $src  = (string) ( $imp['path'] ?? '' );
        $host = preg_match( '~^https?://~i', $src ) ? ( parse_url( $src, PHP_URL_HOST ) ?: 'URL' ) : 'Datei/Ordner';
        $say( '   Import #' . $imp['id'] . ': ' . $name . ' (' . ( $imp['type'] ?? '?' ) . ', Quelle: ' . $host . ')' );
        $say( '      Zeilen ' . ( $imp['count'] ?? '?' ) . ', angelegt ' . ( $imp['created'] ?? '?' ) . ', aktualisiert ' . ( $imp['updated'] ?? '?' ) . ', übersprungen ' . ( $imp['skipped'] ?? '?' ) . ', gelöscht ' . ( $imp['deleted'] ?? '?' ) . ', letzte Aktivität ' . ( $imp['last_activity'] ?? '?' ) );
        $options = @unserialize( (string) ( $imp['options'] ?? '' ), array( 'allowed_classes' => false ) );
        if ( is_array( $options ) ) {
            ksort( $options );
            foreach ( $options as $k => $v ) {
                if ( ! preg_match( '~image|attachment|delete|missing|keep|existing|download|is_update|update_all|update_choosen|create_new|duplicate|gallery~i', (string) $k ) ) {
                    continue;
                }
                if ( preg_match( '~pass|user|login|token|secret|ftp|url|path|host|email|key~i', (string) $k ) ) {
                    continue;
                }
                if ( is_array( $v ) ) {
                    $v = '[Liste mit ' . count( $v ) . ' Einträgen]';
                } elseif ( is_bool( $v ) ) {
                    $v = $v ? 'ja' : 'nein';
                } else {
                    $v = (string) $v;
                    $v = strlen( $v ) > 60 ? substr( $v, 0, 57 ) . '…' : $v;
                }
                if ( '' !== $v ) {
                    $say( '         ' . str_pad( (string) $k, 42 ) . $v );
                }
            }
        }
    }
    $wpdb->last_error = '';
    $pi               = $wpdb->get_var( "SELECT COUNT(*) FROM {$p}pmxi_images" );
    if ( ! $wpdb->last_error && null !== $pi ) {
        $pi_gone = $wpdb->get_var( "SELECT COUNT(*) FROM {$p}pmxi_images i LEFT JOIN {$wpdb->posts} a ON a.ID = i.attachment_id WHERE a.ID IS NULL" );
        $say( '   Bild-Zuordnungen des Imports (pmxi_images): ' . macoffice_audit_n( $pi ) . ', davon auf nicht mehr vorhandene Anhänge: ' . macoffice_audit_n( $pi_gone ) );
    }
    $wpdb->last_error = '';
    $pp               = $wpdb->get_var( "SELECT COUNT(*) FROM {$p}pmxi_posts" );
    if ( ! $wpdb->last_error && null !== $pp ) {
        $pp_gone = $wpdb->get_var( "SELECT COUNT(*) FROM {$p}pmxi_posts i LEFT JOIN {$wpdb->posts} a ON a.ID = i.post_id WHERE a.ID IS NULL" );
        $say( '   Vom Import verwaltete Beiträge (pmxi_posts): ' . macoffice_audit_n( $pp ) . ', davon nicht mehr vorhanden: ' . macoffice_audit_n( $pp_gone ) );
    }
} else {
    $say( '   Keine Importe in der Datenbank gefunden.' );
}
$say();

// ── Dateien schreiben ─────────────────────────────────────────────────────────

$stamp = wp_date( 'Ymd-His' );
$dir   = dirname( untrailingslashit( ABSPATH ) ) . '/_import/media-audit';
if ( ! is_dir( $dir ) ) {
    wp_mkdir_p( $dir );
}
$csv = $dir . "/kandidaten-{$stamp}.csv";
$fh  = @fopen( $csv, 'w' );
if ( $fh ) {
    fwrite( $fh, "\xEF\xBB\xBF" );
    fputcsv( $fh, array( 'ID', 'Klasse', 'Eltern-ID', 'Eltern-Typ', 'Eltern-Status', 'Datei', 'MIME', 'Datum', 'Bytes (inkl. Vorschaubilder)', 'Dateiname mehrfach vorhanden', 'Andere Kopie verwendet', 'Verwendete Kopie (ID)', 'Bytes Original', 'Gruppe' ), ';' );
    // Sortiert nach Gruppe, darin die größten zuerst
    $sorted = $candidates;
    usort(
        $sorted,
        static function ( $a, $b ) use ( $cand_info, $att ): int {
            return array( $cand_info[ $a ]['wave'], -$att[ $a ]['size'], $a ) <=> array( $cand_info[ $b ]['wave'], -$att[ $b ]['size'], $b );
        }
    );
    foreach ( $sorted as $id ) {
        list( $class, $ptype, $pstatus ) = $class_of( $id );
        fputcsv(
            $fh,
            array(
                $id,
                $class,
                $att[ $id ]['parent'] ?: '',
                $ptype,
                $pstatus,
                $att[ $id ]['file'],
                $att[ $id ]['mime'],
                $att[ $id ]['date'],
                $att[ $id ]['size'],
                $dup_group_size[ $id ] ?? 1,
                $cand_info[ $id ]['used'],
                $cand_info[ $id ]['copy'],
                $att[ $id ]['osize'] ?: '',
                $wave_labels[ $cand_info[ $id ]['wave'] ],
            ),
            ';'
        );
    }
    fclose( $fh );
    $say( 'Kandidatenliste: ' . $csv );
} else {
    $say( 'Konnte die CSV nicht schreiben: ' . $csv );
}
$say( 'Dauer: ' . number_format( microtime( true ) - $started, 1, ',', '.' ) . ' s' );
$say( 'Es wurde nichts verändert.' );

$txt = $dir . "/zusammenfassung-{$stamp}.txt";
if ( false !== @file_put_contents( $txt, implode( "\n", $lines ) . "\n" ) ) {
    WP_CLI::log( 'Zusammenfassung: ' . $txt );
}
