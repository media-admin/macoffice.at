<?php
/**
 * Mediathek automatisch aufräumen: Doppelte, unbenutzte Bilder nach dem Artikel-Import in den Papierkorb legen.
 *
 * Hintergrund: Der Artikel-Import (WP All Import) legt bei jedem Lauf gelegentlich Bilder neu an, obwohl dasselbe
 * Bild schon in der Mediathek liegt. Übrig bleibt ein UNBENUTZTER Anhang neben einer VERWENDETEN, gleichnamigen und
 * exakt gleich großen Kopie ("Gruppe 1" aus scripts/media-audit.php). Diese Datei erledigt das ohne Terminal:
 *
 *   - Nach jedem fertigen Import (Hook `pmxi_after_xml_import`) wird per WP-Cron ein Lauf eingeplant (nach 15 Min.).
 *   - Der Lauf prüft die gesamte Mediathek (gleiche Logik wie das Audit-Skript) und legt Gruppe-1-Anhänge in den
 *     WordPress-Papierkorb. NIE endgültig löschen: Wiederherstellen unter Medien > Listenansicht > Papierkorb.
 *   - Alles andere (Gruppe 2 bis 4: abweichende Größe, gar nicht verwendet, kein Namens-Duplikat) bleibt unberührt.
 *   - Werkzeuge > Medien-Aufräumen zeigt Status und Protokoll und hat die Knöpfe "Testlauf" und "Jetzt aufräumen".
 *
 * Läuft nur, wenn in der wp-config.php des jeweiligen Systems (LocalDev, Staging, Live) steht:
 *   define( 'MEDIA_TRASH', true );
 *   define( 'EMPTY_TRASH_DAYS', 30 );               // mindestens 14, sonst bricht die Automatik ab
 *   define( 'MACOFFICE_MEDIA_AUTOCLEAN', true );     // Schalter für die Automatik (ohne ihn läuft nur der Knopf)
 * Optional:
 *   define( 'MACOFFICE_MEDIA_AUTOCLEAN_IMPORTS', array( 901 ) );  // nur nach diesen Imports (sonst nach jedem)
 *   define( 'MACOFFICE_MEDIA_AUTOCLEAN_LIMIT', 200 );  // höchstens so viele pro Lauf (Standard 200)
 *   define( 'MACOFFICE_MEDIA_AUTOCLEAN_MAX', 500 );    // mehr Treffer als das: Automatik bricht ab (Standard 500)
 *   define( 'MACOFFICE_MEDIA_AUTOCLEAN_MIN_AGE', 3600 ); // Anhänge jünger als so viele Sekunden bleiben unberührt
 *
 * @package Macoffice_Project
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const MACOFFICE_MAC_HOOK  = 'macoffice_media_autoclean_run';
const MACOFFICE_MAC_LOG   = 'macoffice_mac_log';
const MACOFFICE_MAC_LOCK  = 'macoffice_mac_lock';
const MACOFFICE_MAC_PAGE  = 'macoffice-media-autoclean';
/** Markierung am Anhang (Meta), damit man aufgeräumte Anhänge wiederfindet. */
const MACOFFICE_MAC_META  = '_macoffice_cleanup';

// ── Einstellungen ────────────────────────────────────────────────────────────

function macoffice_mac_enabled(): bool {
    return (bool) apply_filters( 'macoffice_mac_enabled', defined( 'MACOFFICE_MEDIA_AUTOCLEAN' ) && MACOFFICE_MEDIA_AUTOCLEAN );
}

function macoffice_mac_int( string $constant, int $default, int $min = 0 ): int {
    return defined( $constant ) ? max( $min, (int) constant( $constant ) ) : $default;
}

function macoffice_mac_limit(): int {
    return macoffice_mac_int( 'MACOFFICE_MEDIA_AUTOCLEAN_LIMIT', 200, 1 );
}

function macoffice_mac_max(): int {
    return macoffice_mac_int( 'MACOFFICE_MEDIA_AUTOCLEAN_MAX', 500, 1 );
}

function macoffice_mac_min_age(): int {
    return macoffice_mac_int( 'MACOFFICE_MEDIA_AUTOCLEAN_MIN_AGE', 3600, 0 );
}

/** @return int[] Import-IDs, nach denen aufgeräumt wird; leer = nach jedem Import. */
function macoffice_mac_import_ids(): array {
    $ids = defined( 'MACOFFICE_MEDIA_AUTOCLEAN_IMPORTS' ) ? MACOFFICE_MEDIA_AUTOCLEAN_IMPORTS : array();
    return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : array();
}

function macoffice_mac_capability(): string {
    return (string) apply_filters( 'macoffice_mac_capability', 'manage_options' );
}

/** Voraussetzungen, ohne die nichts angefasst wird (sonst könnten Anhänge endgültig gelöscht werden). */
function macoffice_mac_problems(): array {
    $problems = array();
    if ( ! defined( 'MEDIA_TRASH' ) || ! MEDIA_TRASH ) {
        $problems[] = "MEDIA_TRASH ist nicht aktiv. In der wp-config.php fehlt define( 'MEDIA_TRASH', true );";
    }
    $days = defined( 'EMPTY_TRASH_DAYS' ) ? (int) EMPTY_TRASH_DAYS : 30;
    if ( $days < 14 ) {
        $problems[] = 'EMPTY_TRASH_DAYS ist ' . $days . ' (mindestens 14 nötig, damit man in Ruhe wiederherstellen kann).';
    }
    return $problems;
}

/** Läuft gerade ein Import? Dann nicht aufräumen. Leerer String = nein. */
function macoffice_mac_import_running(): string {
    global $wpdb;
    $table             = $wpdb->prefix . 'pmxi_imports';
    $wpdb->last_error  = '';
    $rows              = $wpdb->get_results( "SELECT id FROM {$table} WHERE triggered = 1 OR executing = 1 OR processing = 1", ARRAY_A );
    if ( ! $wpdb->last_error && $rows ) {
        return 'Import ' . (int) $rows[0]['id'] . ' läuft gerade.';
    }
    if ( function_exists( 'macoffice_pf_web_state' ) && 'running' === ( macoffice_pf_web_state()['phase'] ?? '' ) ) {
        return 'Der Artikel-Import läuft gerade.';
    }
    return '';
}

// ── Prüfen: gleiche Logik wie scripts/media-audit.php ────────────────────────

/** Dateipfad vereinheitlichen: ohne Größen-Suffix (-300x200), -scaled, -rotated, -e<Zeitstempel>; klein geschrieben. */
function macoffice_mac_norm( string $path ): string {
    $path = strtolower( rawurldecode( ltrim( str_replace( '\\', '/', $path ), '/' ) ) );
    $path = preg_replace( '~-\d{1,5}x\d{1,5}(?=\.[a-z0-9]+$)~', '', $path );
    $path = preg_replace( '~-(?:scaled|rotated)(?=\.[a-z0-9]+$)~', '', $path );
    $path = preg_replace( '~-e\d{10,}(?=\.[a-z0-9]+$)~', '', $path );
    return (string) $path;
}

/** Upload-Pfade (relativ zu wp-content/uploads) aus beliebigem Text, auch aus JSON mit maskierten Schrägstrichen. */
function macoffice_mac_paths( string $text ): array {
    if ( false === stripos( $text, 'wp-content' ) ) {
        return array();
    }
    $text = str_replace( '\/', '/', $text );
    if ( ! preg_match_all( '~wp-content/uploads/([^\s"\'<>()\\\\?#,;]+\.[A-Za-z0-9]{2,5})~i', $text, $m ) ) {
        return array();
    }
    $out = array();
    foreach ( $m[1] as $path ) {
        $out[ macoffice_mac_norm( $path ) ] = true;
    }
    return array_keys( $out );
}

/** Zahlen aus Werten wie "123", "1,2,3", Serialisiertem (a:2:{i:0;s:3:"123";…}) oder JSON-Listen. */
function macoffice_mac_ids( string $value ): array {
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
function macoffice_mac_content_ids( string $content ): array {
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

/**
 * Ganze Mediathek prüfen (nur lesen). Ein Anhang gilt als VERWENDET, sobald irgendwo ein Verweis gefunden wird
 * (Titelbild, Produktgalerie, ACF-Felder, Inhalte, Optionen, Kategoriebilder, Fluent-Newsletter/-Formulare, URLs).
 *
 * @return array{att:array,used:array,wave1:array,too_new:int,no_file:int,secs:int}
 */
function macoffice_mac_scan(): array {
    global $wpdb;
    $started = time();
    $p       = $wpdb->prefix;
    $wpdb->suppress_errors( true );

    // 1. Anhänge laden
    $att     = array();
    $by_path = array();
    $last    = 0;
    do {
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT ID, post_parent, post_date, post_date_gmt, post_mime_type, post_status FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID > %d ORDER BY ID ASC LIMIT 5000", $last ),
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
            $gmt        = (string) $r['post_date_gmt'];
            $att[ $id ] = array(
                'mime'   => (string) $r['post_mime_type'],
                'status' => (string) $r['post_status'],
                'ts'     => (int) strtotime( ( '' === $gmt || 0 === strpos( $gmt, '0000' ) ? (string) $r['post_date'] : $gmt ) . ' UTC' ),
                'file'   => '',
                'osize'  => 0, // Größe der Originaldatei (ohne Vorschaubilder), 0 = unbekannt
            );
        }
        $metas = (array) $wpdb->get_results(
            "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', $ids ) . ") AND meta_key IN ('_wp_attached_file', '_wp_attachment_metadata')",
            ARRAY_A
        );
        foreach ( $metas as $m ) {
            $id = (int) $m['post_id'];
            if ( '_wp_attached_file' === $m['meta_key'] ) {
                $att[ $id ]['file']                                           = (string) $m['meta_value'];
                $by_path[ macoffice_mac_norm( (string) $m['meta_value'] ) ][] = $id;
            } else {
                $v = (string) $m['meta_value'];
                // Erste "filesize"-Angabe vor "sizes" = Originaldatei (bei manchen Anhängen fehlt sie, dann bleibt 0)
                $pos_fs    = strpos( $v, 's:8:"filesize"' );
                $pos_sizes = strpos( $v, 's:5:"sizes"' );
                if ( false !== $pos_fs && ( false === $pos_sizes || $pos_fs < $pos_sizes ) && preg_match( '~s:8:"filesize";i:(\d+);~', $v, $fs ) ) {
                    $att[ $id ]['osize'] = (int) $fs[1];
                }
                if ( preg_match( '~s:14:"original_image";s:\d+:"([^"]+)"~', $v, $o ) && '' !== $att[ $id ]['file'] ) {
                    $dir                                                                        = dirname( $att[ $id ]['file'] );
                    $by_path[ macoffice_mac_norm( ( '.' === $dir ? '' : $dir . '/' ) . $o[1] ) ][] = $id;
                }
            }
        }
    } while ( 5000 === count( $rows ) );
    unset( $rows, $metas );
    foreach ( $by_path as $path => $list ) {
        $by_path[ $path ] = array_values( array_unique( $list ) );
    }

    // 2. Verwendung ermitteln
    $used      = array(); // id => true
    $path_refs = array(); // normierter Pfad => true (nur Pfade, die zu einem Anhang gehören)
    $mark      = static function ( array $ids ) use ( &$used, &$att ): void {
        foreach ( $ids as $id ) {
            if ( isset( $att[ $id ] ) ) {
                $used[ $id ] = true;
            }
        }
    };
    $mark_paths = static function ( array $paths ) use ( &$path_refs, &$by_path ): void {
        foreach ( $paths as $path ) {
            if ( isset( $by_path[ $path ] ) ) {
                $path_refs[ $path ] = true;
            }
        }
    };

    // ACF: Feldtypen (nur falls die Feldgruppen in der Datenbank liegen)
    $acf_types = array();
    foreach ( (array) $wpdb->get_results( "SELECT post_name, post_content FROM {$wpdb->posts} WHERE post_type = 'acf-field'", ARRAY_A ) as $r ) {
        if ( preg_match( '~s:4:"type";s:\d+:"([a-z_]+)"~', (string) $r['post_content'], $m ) ) {
            $acf_types[ $r['post_name'] ] = $m[1];
        }
    }

    $scan_meta = static function ( string $table, string $owner_col, ?string $where, callable $cb ) use ( $wpdb ): void {
        $last = 0;
        do {
            $sql  = "SELECT meta_id, {$owner_col} AS owner, meta_key, meta_value FROM {$table} WHERE meta_id > %d" . ( $where ? " AND ({$where})" : '' ) . ' ORDER BY meta_id ASC LIMIT 5000';
            $rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $last ), ARRAY_A );
            foreach ( $rows as $r ) {
                $last = (int) $r['meta_id'];
                $cb( (int) $r['owner'], (string) $r['meta_key'], (string) $r['meta_value'] );
            }
        } while ( 5000 === count( $rows ) );
    };

    $meta_tables = array( array( $wpdb->postmeta, 'post_id', true ) );
    if ( ! empty( $wpdb->termmeta ) ) {
        $meta_tables[] = array( $wpdb->termmeta, 'term_id', false );
    }
    foreach ( $meta_tables as list( $table, $owner_col, $is_post ) ) {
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
        $scan_meta(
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
                    $mark( macoffice_mac_ids( $value ) );
                } elseif ( '_product_image_gallery' === $key ) {
                    $mark( macoffice_mac_ids( $value ) );
                } elseif ( isset( $acf_ref[ $owner . '|' . $key ] ) ) {
                    $type = $acf_types[ $acf_ref[ $owner . '|' . $key ] ] ?? null;
                    if ( null === $type || in_array( $type, array( 'image', 'gallery', 'file' ), true ) ) {
                        $mark( macoffice_mac_ids( $value ) );
                    }
                } elseif ( preg_match( '~(image|img|thumb|logo|icon|attachment|media|gallery|photo|banner|background|poster)~i', $key ) ) {
                    $mark( macoffice_mac_ids( $value ) );
                }
                if ( false !== stripos( $value, 'wp-content' ) ) {
                    $mark_paths( macoffice_mac_paths( $value ) );
                }
            }
        );
        unset( $acf_ref );
    }

    // Beitragsinhalte (alle Beitragsarten außer Anhänge, Revisionen, Auto-Entwürfe)
    $last = 0;
    do {
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('attachment', 'revision', 'auto-draft') ORDER BY ID ASC LIMIT 500", $last ),
            ARRAY_A
        );
        foreach ( $rows as $r ) {
            $last = (int) $r['ID'];
            $text = (string) $r['post_content'] . "\n" . (string) $r['post_excerpt'];
            $mark( macoffice_mac_content_ids( $text ) );
            $mark_paths( macoffice_mac_paths( $text ) );
        }
    } while ( 500 === count( $rows ) );

    // Optionen (Theme-Einstellungen, Widgets, ACF-Optionsseiten, Logo, Favicon)
    $last = 0;
    do {
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_id > %d AND option_name NOT LIKE '_transient_%%' AND option_name NOT LIKE '_site_transient_%%' ORDER BY option_id ASC LIMIT 1000", $last ),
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
                $mark( macoffice_mac_ids( $value ) );
            }
            $mark_paths( macoffice_mac_paths( $value ) );
        }
    } while ( 1000 === count( $rows ) );

    // Newsletter, Automationen, Formulare (Fluent*): nur wenn die Tabellen existieren
    $extra_sources = array(
        $p . 'fc_campaigns'        => array( 'email_body', 'settings' ),
        $p . 'fc_funnels'          => array( 'settings' ),
        $p . 'fc_funnel_sequences' => array( 'settings' ),
        $p . 'fluentform_forms'    => array( 'form_fields', 'settings' ),
    );
    foreach ( $extra_sources as $table => $columns ) {
        $wpdb->last_error = '';
        $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" );
        if ( $wpdb->last_error ) {
            continue;
        }
        $last = 0;
        do {
            $rows = (array) $wpdb->get_results(
                $wpdb->prepare( 'SELECT id, ' . implode( ', ', $columns ) . " FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 100", $last ),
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
                $mark( macoffice_mac_content_ids( $text ) );
                $mark_paths( macoffice_mac_paths( $text ) );
            }
        } while ( 100 === count( $rows ) );
    }

    // Pfad-Verweise den Anhängen zuordnen
    foreach ( $path_refs as $path => $unused ) {
        foreach ( $by_path[ $path ] ?? array() as $id ) {
            $used[ $id ] = true;
        }
    }

    // 3. Namensgruppen ("name.jpg", "name-1.jpg", "name-2.jpg" …)
    $groups = array();
    foreach ( $att as $id => $a ) {
        if ( '' === $a['file'] ) {
            continue;
        }
        $key              = preg_replace( '~-\d{1,2}(?=\.[a-z0-9]+$)~', '', macoffice_mac_norm( basename( $a['file'] ) ) );
        $groups[ $key ][] = $id;
    }
    $group_of = array();
    foreach ( $groups as $key => $list ) {
        if ( count( $list ) >= 2 ) {
            foreach ( $list as $gid ) {
                $group_of[ $gid ] = $key;
            }
        }
    }

    // Gruppe 1: unbenutzt, gleichnamige Kopie wird verwendet UND hat dieselbe Dateigröße (praktisch dieselbe Datei)
    // wave1: Kandidat => verwendete Kopie. Zusätzliche Sicherungen nur für die Automatik (Typ, Status, Alter).
    $wave1   = array();
    $too_new = 0;
    $no_file = 0;
    $now     = time();
    $min_age = macoffice_mac_min_age();
    foreach ( $att as $id => $a ) {
        if ( isset( $used[ $id ] ) || ! isset( $group_of[ $id ] ) || $a['osize'] <= 0 ) {
            continue;
        }
        if ( 'inherit' !== $a['status'] || 0 !== strpos( $a['mime'], 'image/' ) || 'image/svg+xml' === $a['mime'] ) {
            continue;
        }
        foreach ( $groups[ $group_of[ $id ] ] as $other ) {
            if ( $other === $id || ! isset( $used[ $other ] ) || 'inherit' !== $att[ $other ]['status'] ) {
                continue;
            }
            if ( $att[ $other ]['osize'] === $a['osize'] ) {
                $copy_file = get_attached_file( $other );
                if ( $min_age > 0 && $a['ts'] > $now - $min_age ) {
                    ++$too_new;
                } elseif ( ! $copy_file || ! file_exists( $copy_file ) ) { // die bleibende Kopie muss als Datei wirklich da sein
                    ++$no_file;
                } else {
                    $wave1[ $id ] = $other;
                }
                break;
            }
        }
    }

    return array(
        'att'     => $att,
        'used'    => $used,
        'wave1'   => $wave1,
        'too_new' => $too_new,
        'no_file' => $no_file,
        'secs'    => time() - $started,
    );
}

/** Kurzprüfung kurz vor dem Verschieben: Gibt es jetzt doch einen Verweis auf den Anhang? Leer = nein. */
function macoffice_mac_quick_used( int $id ): string {
    global $wpdb;
    $sid = (string) $id;
    if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key IN ('_thumbnail_id', 'thumbnail_id') AND meta_value = %s", $sid ) ) > 0 ) {
        return 'Titelbild';
    }
    if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND (meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s)", $sid, $sid . ',%', '%,' . $sid, '%,' . $sid . ',%' ) ) > 0 ) {
        return 'Produktgalerie';
    }
    if ( ! empty( $wpdb->termmeta ) && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id' AND meta_value = %s", $sid ) ) > 0 ) {
        return 'Kategoriebild';
    }
    // Vorauswahl per LIKE (wp-image-12 findet auch wp-image-120), dann genau prüfen
    $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE post_type NOT IN ('attachment', 'revision', 'auto-draft') AND post_content LIKE %s", '%wp-image-' . $sid . '%' ), ARRAY_A );
    foreach ( $rows as $r ) {
        if ( preg_match( '~wp-image-' . $id . '(?!\d)~', (string) $r['post_content'] ) ) {
            return 'Beitragsinhalt';
        }
    }
    return '';
}

// ── Lauf ─────────────────────────────────────────────────────────────────────

function macoffice_mac_lock_acquire(): bool {
    $now = time();
    if ( add_option( MACOFFICE_MAC_LOCK, $now, '', 'no' ) ) {
        return true;
    }
    if ( $now - (int) get_option( MACOFFICE_MAC_LOCK, 0 ) > 3600 ) { // verwaiste Sperre (z. B. Abbruch durch Zeitlimit)
        update_option( MACOFFICE_MAC_LOCK, $now, false );
        return true;
    }
    return false;
}

function macoffice_mac_lock_release(): void {
    delete_option( MACOFFICE_MAC_LOCK );
}

/** Protokoll: die letzten 20 Läufe. */
function macoffice_mac_log( array $entry ): void {
    $log = get_option( MACOFFICE_MAC_LOG, array() );
    $log = is_array( $log ) ? $log : array();
    array_unshift( $log, $entry );
    update_option( MACOFFICE_MAC_LOG, array_slice( $log, 0, 20 ), false );
    error_log( sprintf(
        'macoffice media-autoclean [%s/%s]: %s (gefunden %d, in den Papierkorb %d, übrig %d)',
        $entry['mode'], $entry['status'], $entry['note'], $entry['found'], $entry['trashed'], $entry['remaining']
    ) );
}

/**
 * Ein Lauf. Optionen: mode ('auto' | 'manual'), dry (nur zählen), limit, import (nur fürs Protokoll).
 *
 * status: 'ok' | 'leer' (nichts zu tun) | 'wartet' (Import läuft, später nochmal) | 'abgebrochen' | 'fehler'
 *
 * @return array<string,mixed>
 */
function macoffice_mac_run( array $opts = array() ): array {
    $opts = $opts + array( 'mode' => 'manual', 'dry' => false, 'limit' => macoffice_mac_limit(), 'import' => 0 );
    $res  = array(
        'time'      => time(),
        'mode'      => (string) $opts['mode'],
        'dry'       => (bool) $opts['dry'],
        'status'    => 'abgebrochen',
        'note'      => '',
        'found'     => 0,
        'trashed'   => 0,
        'skipped'   => 0,
        'remaining' => 0,
        'bytes'     => 0,
        'batch'     => '',
        'ids'       => array(),
        'rows'      => array(),
        'import'    => (int) $opts['import'],
        'secs'      => 0,
    );
    $t0 = time();

    $problems = macoffice_mac_problems();
    if ( $problems ) {
        $res['note'] = implode( ' ', $problems );
        return $res;
    }
    $running = macoffice_mac_import_running();
    if ( '' !== $running ) {
        $res['status'] = 'wartet';
        $res['note']   = $running;
        return $res;
    }
    if ( ! macoffice_mac_lock_acquire() ) {
        $res['note'] = 'Es läuft schon ein Aufräum-Lauf (Sperre).';
        return $res;
    }

    @set_time_limit( 0 );
    if ( function_exists( 'wp_raise_memory_limit' ) ) {
        wp_raise_memory_limit( 'admin' );
    }
    // Bricht PHP mittendrin ab (Zeit-/Speicherlimit), wird das protokolliert und die Sperre freigegeben.
    $finished = false;
    register_shutdown_function(
        static function () use ( &$finished, $res, $t0 ): void {
            if ( $finished ) {
                return;
            }
            $err = error_get_last();
            macoffice_mac_lock_release();
            $res['status'] = 'fehler';
            $res['secs']   = time() - $t0;
            $res['note']   = 'PHP wurde mitten im Lauf beendet' . ( $err ? ': ' . $err['message'] : '' ) . '. Schon verschobene Anhänge liegen im Papierkorb; der nächste Lauf macht weiter.';
            macoffice_mac_log( $res );
        }
    );

    try {
        $scan  = macoffice_mac_scan();
        $wave1 = $scan['wave1'];
        $att   = $scan['att'];
        $res['found'] = count( $wave1 );
        foreach ( array_keys( $wave1 ) as $id ) {
            $res['bytes'] += $att[ $id ]['osize'];
        }
        $notes = array();
        if ( $scan['too_new'] ) {
            $notes[] = $scan['too_new'] . ' zu neue Anhänge bleiben unberührt.';
        }
        if ( $scan['no_file'] ) {
            $notes[] = $scan['no_file'] . ' bleiben unberührt, weil die Datei der verwendeten Kopie auf dem Server fehlt.';
        }
        $res['note'] = implode( ' ', $notes );

        if ( ! $wave1 ) {
            $res['status'] = 'leer';
            $res['note']   = trim( 'Nichts aufzuräumen. ' . $res['note'] );
        } elseif ( 'auto' === $opts['mode'] && count( $wave1 ) > macoffice_mac_max() ) {
            $res['note'] = sprintf( '%d Treffer sind mehr als der Höchstwert %d. Aus Sicherheit nichts verschoben: bitte unter Werkzeuge > Medien-Aufräumen prüfen und von Hand ausführen.', count( $wave1 ), macoffice_mac_max() );
        } elseif ( $opts['dry'] ) {
            $res['status'] = 'ok';
            foreach ( array_slice( $wave1, 0, 200, true ) as $id => $copy ) {
                $res['rows'][] = array( $id, $att[ $id ]['file'], $copy, $att[ $copy ]['file'], $att[ $id ]['osize'] );
            }
            $res['note'] = trim( 'Testlauf, es wurde nichts verändert. ' . $res['note'] );
        } else {
            $res['batch'] = 'auto-' . wp_date( 'Ymd-His' );
            if ( 'manual' === $opts['mode'] ) {
                $res['batch'] = 'manuell-' . wp_date( 'Ymd-His' );
            }
            $limit = max( 1, (int) $opts['limit'] );
            $n     = 0;
            foreach ( $wave1 as $id => $copy ) {
                if ( $n >= $limit ) {
                    break;
                }
                // Letzte Sicherungen direkt vor dem Verschieben
                $post = get_post( $id );
                $cp   = get_post( $copy );
                if ( ! $post || 'attachment' !== $post->post_type || 'inherit' !== $post->post_status || ! $cp || 'inherit' !== $cp->post_status ) {
                    ++$res['skipped'];
                    continue;
                }
                if ( '' !== macoffice_mac_quick_used( $id ) ) {
                    ++$res['skipped'];
                    continue;
                }
                ++$n;
                wp_trash_post( $id );
                $after = get_post( $id );
                if ( ! $after || 'trash' !== $after->post_status ) {
                    // Nicht im Papierkorb gelandet (oder gar weg): sofort stoppen, nichts weiter anfassen.
                    $res['status'] = 'fehler';
                    $res['note']   = 'Anhang ' . $id . ' kam nicht im Papierkorb an. Lauf sofort gestoppt. Bitte MEDIA_TRASH und EMPTY_TRASH_DAYS prüfen.';
                    $res['remaining'] = count( $wave1 ) - $res['trashed'] - $res['skipped'];
                    $finished     = true;
                    $res['secs']  = time() - $t0;
                    macoffice_mac_lock_release();
                    return $res;
                }
                update_post_meta( $id, MACOFFICE_MAC_META, $res['batch'] );
                ++$res['trashed'];
                if ( count( $res['ids'] ) < 40 ) {
                    $res['ids'][] = $id;
                }
            }
            $res['remaining'] = max( 0, count( $wave1 ) - $res['trashed'] - $res['skipped'] );
            $res['status']    = 'ok';
            $res['note']      = trim( $res['trashed'] . ' Anhänge in den Papierkorb gelegt (Wiederherstellen: Medien > Listenansicht > Papierkorb). ' . $res['note'] );
            if ( $res['skipped'] ) {
                $res['note'] .= ' ' . $res['skipped'] . ' wegen letzter Sicherheitsprüfung übersprungen.';
            }
        }
    } catch ( \Throwable $e ) {
        $res['status'] = 'fehler';
        $res['note']   = 'Fehler: ' . $e->getMessage();
    }

    $finished    = true;
    $res['secs'] = time() - $t0;
    macoffice_mac_lock_release();
    return $res;
}

// ── Automatik: nach dem Import per WP-Cron ───────────────────────────────────

/** Lauf einplanen (WP-Cron). $args: import, try (Wartezeit-Versuche), chain (Folgeläufe). */
function macoffice_mac_schedule( int $delay, array $args ): void {
    wp_schedule_single_event( time() + $delay, MACOFFICE_MAC_HOOK, array( $args ) );
}

add_action(
    'pmxi_after_xml_import',
    static function ( $import_id ): void {
        if ( ! macoffice_mac_enabled() ) {
            return;
        }
        $ids = macoffice_mac_import_ids();
        if ( $ids && ! in_array( (int) $import_id, $ids, true ) ) {
            return;
        }
        // Nicht sofort: WP All Import schließt seinen Lauf erst nach diesem Hook ab, und der Lauf braucht etwas Zeit.
        macoffice_mac_schedule( (int) apply_filters( 'macoffice_mac_delay', 900 ), array( 'import' => (int) $import_id, 'try' => 0, 'chain' => 0 ) );
    },
    10,
    1
);

add_action( MACOFFICE_MAC_HOOK, 'macoffice_mac_cron', 10, 1 );

function macoffice_mac_cron( $args = null ): void {
    if ( ! macoffice_mac_enabled() ) {
        return;
    }
    $args = is_array( $args ) ? $args + array( 'import' => 0, 'try' => 0, 'chain' => 0 ) : array( 'import' => 0, 'try' => 0, 'chain' => 0 );
    $res  = macoffice_mac_run( array( 'mode' => 'auto', 'import' => (int) $args['import'] ) );

    if ( 'wartet' === $res['status'] ) {
        if ( (int) $args['try'] < 4 ) { // Import läuft noch: in 15 Minuten nochmal (höchstens 4 Mal)
            macoffice_mac_schedule( 900, array( 'import' => $args['import'], 'try' => (int) $args['try'] + 1, 'chain' => $args['chain'] ) );
            return;
        }
        $res['status'] = 'abgebrochen';
        $res['note']   = 'Nach 4 Versuchen lief immer noch ein Import (' . $res['note'] . ') Nichts verschoben.';
    }
    macoffice_mac_log( $res );

    // Mehr Treffer als pro Lauf erlaubt: Folgelauf (höchstens 5), jeder Lauf prüft alles neu.
    if ( 'ok' === $res['status'] && $res['remaining'] > 0 && (int) $args['chain'] < 5 ) {
        macoffice_mac_schedule( 600, array( 'import' => $args['import'], 'try' => 0, 'chain' => (int) $args['chain'] + 1 ) );
    }
}

// ── Backend: Werkzeuge > Medien-Aufräumen ────────────────────────────────────

add_action(
    'admin_menu',
    static function (): void {
        add_management_page( 'Medien-Aufräumen', 'Medien-Aufräumen', macoffice_mac_capability(), MACOFFICE_MAC_PAGE, 'macoffice_mac_render_page' );
    }
);

function macoffice_mac_admin_url(): string {
    return admin_url( 'tools.php?page=' . MACOFFICE_MAC_PAGE );
}

/** Knopf "Testlauf" bzw. "Jetzt aufräumen": läuft direkt im Backend (kann je nach Server etwas dauern). */
function macoffice_mac_handle_post( bool $dry ): void {
    if ( ! current_user_can( macoffice_mac_capability() ) ) {
        wp_die( esc_html__( 'Keine Berechtigung.', 'macoffice' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'macoffice_mac_' . ( $dry ? 'dry' : 'run' ) );
    $res = macoffice_mac_run( array( 'mode' => 'manual', 'dry' => $dry ) );
    if ( ! $dry && 'wartet' !== $res['status'] ) {
        macoffice_mac_log( $res );
    }
    set_transient( 'macoffice_mac_last', $res, HOUR_IN_SECONDS );
    wp_safe_redirect( macoffice_mac_admin_url() );
    exit;
}

add_action( 'admin_post_macoffice_mac_dry', static function (): void { macoffice_mac_handle_post( true ); } );
add_action( 'admin_post_macoffice_mac_run', static function (): void { macoffice_mac_handle_post( false ); } );

function macoffice_mac_render_page(): void {
    if ( ! current_user_can( macoffice_mac_capability() ) ) {
        return;
    }
    $problems = macoffice_mac_problems();
    $running  = macoffice_mac_import_running();
    $last     = get_transient( 'macoffice_mac_last' );
    $log      = get_option( MACOFFICE_MAC_LOG, array() );
    $log      = is_array( $log ) ? $log : array();
    $next     = wp_next_scheduled( MACOFFICE_MAC_HOOK );
    $fmt      = static function ( int $ts ): string {
        return $ts ? wp_date( 'd.m.Y H:i:s', $ts ) : '–';
    };
    $imports = macoffice_mac_import_ids();
    ?>
    <div class="wrap">
        <h1>Medien-Aufräumen</h1>
        <p>
            Legt nach dem Artikel-Import doppelte, unbenutzte Bilder in den Papierkorb: nur Anhänge ohne jede Verwendung, zu denen es eine
            <strong>gleichnamige, gleich große und verwendete</strong> Kopie gibt. Nichts wird endgültig gelöscht.
            Wiederherstellen unter <a href="<?php echo esc_url( admin_url( 'upload.php?mode=list&attachment-filter=trash' ) ); ?>">Medien &gt; Papierkorb</a>
            (nur in der Listenansicht sichtbar).
        </p>

        <h2>Status</h2>
        <table class="widefat striped" style="max-width:820px">
            <tbody>
                <tr><th style="width:260px">Automatik nach dem Import</th><td><?php echo macoffice_mac_enabled() ? '<strong>an</strong>' : 'aus (MACOFFICE_MEDIA_AUTOCLEAN fehlt oder ist false; die Knöpfe unten funktionieren trotzdem)'; ?></td></tr>
                <tr><th>Voraussetzungen</th><td><?php echo $problems ? '<span style="color:#b32d2e">' . esc_html( implode( ' ', $problems ) ) . '</span>' : 'in Ordnung (MEDIA_TRASH an, EMPTY_TRASH_DAYS ' . (int) ( defined( 'EMPTY_TRASH_DAYS' ) ? EMPTY_TRASH_DAYS : 30 ) . ')'; ?></td></tr>
                <tr><th>Umgebung</th><td><?php echo esc_html( wp_get_environment_type() ); ?></td></tr>
                <tr><th>Nach Import-ID</th><td><?php echo $imports ? esc_html( implode( ', ', $imports ) ) : 'nach jedem Import'; ?></td></tr>
                <tr><th>Grenzen</th><td>höchstens <?php echo (int) macoffice_mac_limit(); ?> pro Lauf; Automatik bricht ab bei mehr als <?php echo (int) macoffice_mac_max(); ?> Treffern; Anhänge jünger als <?php echo (int) ( macoffice_mac_min_age() / 60 ); ?> Min. bleiben unberührt</td></tr>
                <tr><th>Nächster geplanter Lauf</th><td><?php echo esc_html( $fmt( (int) $next ) ); ?></td></tr>
                <tr><th>Import</th><td><?php echo '' === $running ? 'läuft nicht' : esc_html( $running ); ?></td></tr>
            </tbody>
        </table>

        <h2>Jetzt prüfen oder aufräumen</h2>
        <p>
            Die Prüfung durchsucht die ganze Datenbank und kann je nach Server ein bis zwei Minuten dauern. Bitte das Fenster so lange offen lassen.
        </p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:12px">
            <input type="hidden" name="action" value="macoffice_mac_dry">
            <?php wp_nonce_field( 'macoffice_mac_dry' ); ?>
            <?php submit_button( 'Testlauf (nur zählen)', 'secondary', 'submit', false ); ?>
        </form>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block"
              onsubmit="return confirm('Bis zu <?php echo (int) macoffice_mac_limit(); ?> Anhänge in den Papierkorb legen?');">
            <input type="hidden" name="action" value="macoffice_mac_run">
            <?php wp_nonce_field( 'macoffice_mac_run' ); ?>
            <?php submit_button( 'Jetzt aufräumen (bis zu ' . (int) macoffice_mac_limit() . ')', 'primary', 'submit', false, $problems ? array( 'disabled' => 'disabled' ) : array() ); ?>
        </form>

        <?php if ( is_array( $last ) ) : ?>
            <h2>Ergebnis der letzten Handlung</h2>
            <p>
                <strong><?php echo esc_html( $last['dry'] ? 'Testlauf' : 'Aufräumen' ); ?>, <?php echo esc_html( $fmt( (int) $last['time'] ) ); ?>:</strong>
                <?php echo esc_html( $last['note'] ); ?>
                <?php if ( $last['found'] ) : ?>
                    Treffer: <?php echo (int) $last['found']; ?> (<?php echo esc_html( size_format( (int) $last['bytes'] ) ); ?>).
                <?php endif; ?>
            </p>
            <?php if ( ! empty( $last['rows'] ) ) : ?>
                <table class="widefat striped" style="max-width:1100px">
                    <thead><tr><th>ID</th><th>Datei (wird verschoben)</th><th>Kopie (bleibt)</th><th>Datei der Kopie</th><th>Größe</th></tr></thead>
                    <tbody>
                    <?php foreach ( $last['rows'] as $row ) : ?>
                        <tr>
                            <td><?php echo (int) $row[0]; ?></td>
                            <td><?php echo esc_html( $row[1] ); ?></td>
                            <td><?php echo (int) $row[2]; ?></td>
                            <td><?php echo esc_html( $row[3] ); ?></td>
                            <td><?php echo esc_html( size_format( (int) $row[4] ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ( $last['found'] > count( $last['rows'] ) ) : ?>
                    <p class="description">Angezeigt: die ersten <?php echo count( $last['rows'] ); ?> von <?php echo (int) $last['found']; ?>.</p>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>

        <h2>Protokoll (letzte 20 Läufe)</h2>
        <?php if ( ! $log ) : ?>
            <p>Noch kein Lauf.</p>
        <?php else : ?>
            <table class="widefat striped" style="max-width:1100px">
                <thead><tr><th>Zeit</th><th>Art</th><th>Ergebnis</th><th>Treffer</th><th>Papierkorb</th><th>Übrig</th><th>Dauer</th><th>Hinweis</th></tr></thead>
                <tbody>
                <?php foreach ( $log as $e ) : ?>
                    <tr>
                        <td><?php echo esc_html( $fmt( (int) $e['time'] ) ); ?></td>
                        <td><?php echo esc_html( $e['mode'] ); ?></td>
                        <td><?php echo esc_html( $e['status'] ); ?></td>
                        <td><?php echo (int) $e['found']; ?></td>
                        <td><?php echo (int) $e['trashed']; ?></td>
                        <td><?php echo (int) $e['remaining']; ?></td>
                        <td><?php echo (int) $e['secs']; ?> s</td>
                        <td>
                            <?php echo esc_html( $e['note'] ); ?>
                            <?php if ( ! empty( $e['batch'] ) ) : ?>
                                <br><code><?php echo esc_html( $e['batch'] ); ?></code>
                                <?php if ( ! empty( $e['ids'] ) ) : ?>
                                    <br><small>IDs: <?php echo esc_html( implode( ', ', array_slice( $e['ids'], 0, 15 ) ) ); ?><?php echo count( $e['ids'] ) > 15 ? ' …' : ''; ?></small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php do_action( 'macoffice_mac_page_extra' ); ?>
    </div>
    <?php
}
