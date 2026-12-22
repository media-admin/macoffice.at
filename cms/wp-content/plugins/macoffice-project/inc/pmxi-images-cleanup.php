<?php
/**
 * WP All Import: tote Bild-Zuordnungen (Tabelle pmxi_images) im Backend bereinigen.
 *
 * Gleiche Logik wie scripts/pmxi-images-cleanup.php, aber ohne WP-CLI, damit es auch auf Staging und Live geht
 * (dort gibt es nur SFTP und das WordPress-Backend). Der Bereich erscheint auf der Seite Werkzeuge > Medien-Aufräumen
 * (siehe inc/media-autoclean.php).
 *
 * Hintergrund: WP All Import merkt sich in {prefix}pmxi_images, welches Bild (URL / Dateiname) zu welchem Anhang gehört,
 * und findet damit schon vorhandene Bilder wieder (Option "Search through the Media Library for existing images").
 * Zeigt ein Eintrag auf einen Anhang, den es nicht mehr gibt, lädt der Import das Bild erneut herunter. Es entstehen
 * Duplikate. Entfernt werden NUR solche Zeilen der Tabelle pmxi_images, deren Anhang nicht mehr existiert. Anhänge,
 * Dateien, Produkte und Import-Einstellungen bleiben unberührt, Anhänge im Papierkorb gelten als vorhanden, Zeilen ohne
 * Anhang-ID bleiben. Die Zeilen sind reine Merkzettel des Importers und entstehen beim nächsten Lauf neu.
 *
 * @package Macoffice_Project
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const MACOFFICE_PMXI_LOG = 'macoffice_pmxi_log';

/** Spaltennamen einer Tabelle (leer, wenn es sie nicht gibt). */
function macoffice_pmxi_columns( string $table ): array {
    global $wpdb;
    $wpdb->last_error = '';
    $cols             = array();
    foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A ) as $c ) {
        $cols[] = (string) $c['Field'];
    }
    return $wpdb->last_error ? array() : $cols;
}

/**
 * Bestand ermitteln (nur lesen).
 *
 * @return array{ok:bool,problem:string,table:string,key:string,total:int,alive:int,trash:int,empty:int,dead:int,running:string}
 */
function macoffice_pmxi_status(): array {
    global $wpdb;
    $table = $wpdb->prefix . 'pmxi_images';
    $st    = array( 'ok' => false, 'problem' => '', 'table' => $table, 'key' => '', 'total' => 0, 'alive' => 0, 'trash' => 0, 'empty' => 0, 'dead' => 0, 'running' => '' );

    $cols = macoffice_pmxi_columns( $table );
    if ( ! $cols ) {
        $st['problem'] = 'Die Tabelle ' . $table . ' gibt es nicht (WP All Import nicht installiert oder noch nie benutzt).';
        return $st;
    }
    if ( ! in_array( 'attachment_id', $cols, true ) ) {
        $st['problem'] = 'In ' . $table . ' fehlt die Spalte attachment_id.';
        return $st;
    }
    $st['key'] = in_array( 'id', $cols, true ) ? 'id' : 'attachment_id';

    $posts          = $wpdb->posts;
    $st['total']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
    $st['empty']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE attachment_id IS NULL OR attachment_id = 0" );
    $st['dead']     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` i LEFT JOIN `{$posts}` a ON a.ID = i.attachment_id WHERE i.attachment_id > 0 AND a.ID IS NULL" );
    $st['trash']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` i INNER JOIN `{$posts}` a ON a.ID = i.attachment_id WHERE a.post_status = 'trash'" );
    $st['alive']    = $st['total'] - $st['dead'] - $st['empty'];
    $st['running']  = function_exists( 'macoffice_mac_import_running' ) ? macoffice_mac_import_running() : '';
    $st['ok']       = true;
    return $st;
}

/**
 * Tote Zuordnungen entfernen (oder nur zählen).
 *
 * @return array<string,mixed> status ('ok' | 'leer' | 'abgebrochen' | 'fehler'), note, dead, removed, left, sample
 */
function macoffice_pmxi_clean( bool $apply ): array {
    global $wpdb;
    $res = array( 'time' => time(), 'apply' => $apply, 'status' => 'abgebrochen', 'note' => '', 'dead' => 0, 'removed' => 0, 'left' => 0, 'sample' => array() );

    @set_time_limit( 0 );
    $st = macoffice_pmxi_status();
    if ( ! $st['ok'] ) {
        $res['note'] = $st['problem'];
        return $res;
    }
    $res['dead'] = $st['dead'];
    if ( $apply && '' !== $st['running'] ) {
        $res['note'] = $st['running'] . ' Bitte abwarten und erneut starten. Nichts wurde verändert.';
        return $res;
    }
    if ( 0 === $st['dead'] ) {
        $res['status'] = 'leer';
        $res['note']   = 'Keine toten Zuordnungen. Nichts zu tun.';
        return $res;
    }

    $table    = $st['table'];
    $key      = $st['key'];
    $posts    = $wpdb->posts;
    $dead_sql = "FROM `{$table}` i LEFT JOIN `{$posts}` a ON a.ID = i.attachment_id WHERE i.attachment_id > 0 AND a.ID IS NULL";
    $has_name = in_array( 'image_filename', macoffice_pmxi_columns( $table ), true );
    $rows     = (array) $wpdb->get_results( "SELECT i.{$key} AS k, i.attachment_id AS aid" . ( $has_name ? ', i.image_filename AS fn' : '' ) . " {$dead_sql} ORDER BY i.{$key} ASC", ARRAY_A );
    if ( count( $rows ) !== $st['dead'] ) {
        $res['note'] = 'Die Zahl der gefundenen Zeilen (' . count( $rows ) . ') weicht von der Zählung (' . $st['dead'] . ') ab. Nichts wurde verändert.';
        return $res;
    }
    foreach ( array_slice( $rows, 0, 10 ) as $r ) {
        $res['sample'][] = '#' . $r['aid'] . ( ! empty( $r['fn'] ) ? ' ' . $r['fn'] : '' );
    }

    if ( ! $apply ) {
        $res['status'] = 'ok';
        $res['note']   = 'Testlauf, es wurde nichts verändert. ' . $st['dead'] . ' von ' . $st['total'] . ' Zuordnungen würden entfernt.';
        return $res;
    }

    $failed = false;
    foreach ( array_chunk( $rows, 500 ) as $chunk ) {
        $in = implode( ',', array_unique( array_map( static fn( $r ) => (int) $r['k'], $chunk ) ) );
        // Jede Zeile wird beim Löschen noch einmal gegen die Beitragstabelle geprüft.
        $n = $wpdb->query( "DELETE FROM `{$table}` WHERE `{$key}` IN ({$in}) AND attachment_id > 0 AND NOT EXISTS (SELECT 1 FROM `{$posts}` a WHERE a.ID = `{$table}`.attachment_id)" );
        if ( false === $n ) {
            $failed      = true;
            $res['note'] = 'Datenbankfehler beim Löschen: ' . $wpdb->last_error . '. ';
            break;
        }
        $res['removed'] += (int) $n;
    }
    $res['left']   = (int) $wpdb->get_var( "SELECT COUNT(*) {$dead_sql}" );
    $res['status'] = $failed ? 'fehler' : 'ok';
    $res['note']  .= $res['removed'] . ' von ' . $st['dead'] . ' Zuordnungen entfernt, tote Zuordnungen danach: ' . $res['left'] . '.';
    if ( ! $failed && $res['left'] > 0 ) {
        $res['note'] .= ' Zwischenzeitlich hat sich etwas geändert, bitte nochmal ausführen.';
    }
    return $res;
}

function macoffice_pmxi_log( array $entry ): void {
    $log = get_option( MACOFFICE_PMXI_LOG, array() );
    $log = is_array( $log ) ? $log : array();
    array_unshift( $log, $entry );
    update_option( MACOFFICE_PMXI_LOG, array_slice( $log, 0, 10 ), false );
    error_log( sprintf( 'macoffice pmxi-images [%s/%s]: %s', $entry['apply'] ? 'anwenden' : 'test', $entry['status'], $entry['note'] ) );
}

function macoffice_pmxi_handle_post( bool $apply ): void {
    if ( ! current_user_can( function_exists( 'macoffice_mac_capability' ) ? macoffice_mac_capability() : 'manage_options' ) ) {
        wp_die( esc_html__( 'Keine Berechtigung.', 'macoffice' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'macoffice_pmxi_' . ( $apply ? 'run' : 'dry' ) );
    if ( $apply && empty( $_POST['backup_ok'] ) ) {
        $res = array( 'time' => time(), 'apply' => true, 'status' => 'abgebrochen', 'note' => 'Das Häkchen „Datenbank-Sicherung vorhanden“ fehlte. Nichts wurde verändert.', 'dead' => 0, 'removed' => 0, 'left' => 0, 'sample' => array() );
    } else {
        $res = macoffice_pmxi_clean( $apply );
        if ( $apply || 'abgebrochen' !== $res['status'] ) {
            macoffice_pmxi_log( $res );
        }
    }
    set_transient( 'macoffice_pmxi_last', $res, HOUR_IN_SECONDS );
    wp_safe_redirect( function_exists( 'macoffice_mac_admin_url' ) ? macoffice_mac_admin_url() : admin_url( 'tools.php' ) );
    exit;
}

add_action( 'admin_post_macoffice_pmxi_dry', static function (): void { macoffice_pmxi_handle_post( false ); } );
add_action( 'admin_post_macoffice_pmxi_run', static function (): void { macoffice_pmxi_handle_post( true ); } );

/** Bereich auf der Seite Werkzeuge > Medien-Aufräumen (Aktion wird dort am Ende der Seite ausgelöst). */
add_action(
    'macoffice_mac_page_extra',
    static function (): void {
        $st   = macoffice_pmxi_status();
        $last = get_transient( 'macoffice_pmxi_last' );
        $log  = get_option( MACOFFICE_PMXI_LOG, array() );
        $log  = is_array( $log ) ? $log : array();
        ?>
        <hr style="margin:32px 0">
        <h2>WP All Import: tote Bild-Zuordnungen</h2>
        <p>
            Der Import merkt sich, welches Bild zu welchem Anhang gehört. Zeigt eine Zuordnung auf einen Anhang, den es nicht mehr gibt,
            lädt der Import das Bild beim nächsten Lauf erneut herunter (Duplikate). Hier werden genau diese toten Zuordnungen entfernt.
            Anhänge, Dateien und Produkte bleiben unberührt, die Zuordnungen legt der Import bei Bedarf neu an.
        </p>
        <?php if ( ! $st['ok'] ) : ?>
            <p style="color:#b32d2e"><?php echo esc_html( $st['problem'] ); ?></p>
        <?php else : ?>
            <table class="widefat striped" style="max-width:820px">
                <tbody>
                    <tr><th style="width:260px">Zuordnungen gesamt</th><td><?php echo (int) $st['total']; ?></td></tr>
                    <tr><th>Anhang vorhanden</th><td><?php echo (int) $st['alive']; ?><?php echo $st['trash'] ? ' (davon ' . (int) $st['trash'] . ' im Papierkorb, bleiben)' : ''; ?></td></tr>
                    <tr><th>Ohne Anhang-ID (bleiben)</th><td><?php echo (int) $st['empty']; ?></td></tr>
                    <tr><th>Anhang existiert nicht mehr</th><td><strong><?php echo (int) $st['dead']; ?></strong></td></tr>
                    <tr><th>Import</th><td><?php echo '' === $st['running'] ? 'läuft nicht' : esc_html( $st['running'] ); ?></td></tr>
                </tbody>
            </table>
            <div style="margin:12px 0">
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:12px">
                    <input type="hidden" name="action" value="macoffice_pmxi_dry">
                    <?php wp_nonce_field( 'macoffice_pmxi_dry' ); ?>
                    <?php submit_button( 'Testlauf (nur zählen)', 'secondary', 'submit', false ); ?>
                </form>
            </div>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                  onsubmit="return confirm('Tote Zuordnungen jetzt entfernen? Das lässt sich nicht rückgängig machen (der Import legt sie bei Bedarf neu an).');">
                <input type="hidden" name="action" value="macoffice_pmxi_run">
                <?php wp_nonce_field( 'macoffice_pmxi_run' ); ?>
                <p>
                    <label>
                        <input type="checkbox" name="backup_ok" value="1">
                        Datenbank-Sicherung vorhanden (Hosting-Backup oder Backup-Plugin)
                    </label>
                </p>
                <?php submit_button( 'Tote Zuordnungen entfernen', 'primary', 'submit', false, ( 0 === $st['dead'] || '' !== $st['running'] ) ? array( 'disabled' => 'disabled' ) : array() ); ?>
            </form>
        <?php endif; ?>

        <?php if ( is_array( $last ) ) : ?>
            <h3>Ergebnis der letzten Handlung</h3>
            <p>
                <strong><?php echo esc_html( $last['apply'] ? 'Entfernen' : 'Testlauf' ); ?>, <?php echo esc_html( wp_date( 'd.m.Y H:i:s', (int) $last['time'] ) ); ?>:</strong>
                <?php echo esc_html( $last['note'] ); ?>
                <?php if ( ! empty( $last['sample'] ) ) : ?>
                    <br><small>Beispiele: <?php echo esc_html( implode( ', ', $last['sample'] ) ); ?></small>
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <?php if ( $log ) : ?>
            <h3>Protokoll (letzte 10)</h3>
            <table class="widefat striped" style="max-width:1100px">
                <thead><tr><th>Zeit</th><th>Art</th><th>Ergebnis</th><th>Tot</th><th>Entfernt</th><th>Hinweis</th></tr></thead>
                <tbody>
                <?php foreach ( $log as $e ) : ?>
                    <tr>
                        <td><?php echo esc_html( wp_date( 'd.m.Y H:i:s', (int) $e['time'] ) ); ?></td>
                        <td><?php echo $e['apply'] ? 'entfernen' : 'Testlauf'; ?></td>
                        <td><?php echo esc_html( $e['status'] ); ?></td>
                        <td><?php echo (int) $e['dead']; ?></td>
                        <td><?php echo (int) $e['removed']; ?></td>
                        <td><?php echo esc_html( $e['note'] ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php
    }
);
