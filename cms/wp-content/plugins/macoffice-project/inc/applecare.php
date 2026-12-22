<?php
/**
 * [shortcode_applecare] – AppleCare+-Rechner, Bedienung und Optik wie der Reparaturkostenrechner.
 *
 * Auswahl über GET-Parameter (verlinkbar, funktioniert ohne JavaScript):
 *   ?ac=<Gerätegruppe>&acm=<Modell>&acv=<Vertragsart, ab 1>
 * Eigene Namen, weil beide Rechner auf der Seite "Leistungen" stehen ("device" gehört dem Reparaturrechner).
 *
 * Mit JavaScript: assets/src/js/components/applecare-prices.js (lädt ohne Seitenneuladen und füllt das Formular).
 * Die Preise stehen in data/applecare.php.
 *
 * @package Macoffice_Project
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * @return array<string,array{title:string,columns:array<int,string>,rows:array}>
 */
function macoffice_applecare_data(): array {
    static $data = null;
    if ( null === $data ) {
        $data = (array) include MACOFFICE_PROJECT_PATH . 'data/applecare.php';
        $data = (array) apply_filters( 'macoffice_applecare_data', $data );
    }
    return $data;
}

/**
 * Kurzform eines Modellnamens für die Adresse, nur a-z, 0-9 und Bindestrich. Sonderzeichen wie das Zoll-Zeichen (″)
 * müssen vorher weg: sanitize_title() allein lässt sie als %e2%80%b3 stehen, das Skript verwirft solche Werte.
 */
function macoffice_applecare_slug( string $name ): string {
    return sanitize_title( preg_replace( '/[^\p{L}\p{N} ,._-]+/u', '', $name ) );
}

/**
 * Gültige Auswahl aus den Abfrageparametern. Unbekannte Werte fallen weg (samt allem, was davon abhängt).
 * Modelle werden über ihren Namen als Kurzform angesprochen, damit Links eine neue Preisliste überstehen.
 *
 * @param array<string,mixed> $source z. B. $_GET
 * @return array{group:string,model:string,plan:int,model_name:string,plan_name:string,price:string}
 */
function macoffice_applecare_selection( array $source ): array {
    $get  = static fn( string $key ): string => isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? sanitize_title( wp_unslash( $source[ $key ] ) ) : '';
    $data = macoffice_applecare_data();
    $sel  = array( 'group' => '', 'model' => '', 'plan' => 0, 'model_name' => '', 'plan_name' => '', 'price' => '' );

    // "device" war der Parameter der bisherigen Seite (alte Lesezeichen).
    $group = $get( 'ac' ) ?: $get( 'device' );
    if ( ! isset( $data[ $group ] ) ) {
        return $sel;
    }
    $sel['group'] = $group;
    $entry        = $data[ $group ];

    foreach ( $entry['rows'] as $row ) {
        if ( macoffice_applecare_slug( $row['model'] ) !== $get( 'acm' ) ) {
            continue;
        }
        $sel['model']      = $get( 'acm' );
        $sel['model_name'] = $row['model'];

        $plan = (int) $get( 'acv' );
        if ( $plan >= 1 && isset( $row['prices'][ $plan - 1 ], $entry['columns'][ $plan - 1 ] ) ) {
            $sel['plan']      = $plan;
            $sel['plan_name'] = $entry['columns'][ $plan - 1 ];
            $sel['price']     = $row['prices'][ $plan - 1 ];
        }
        break;
    }

    return $sel;
}

/** Wert für das Formularfeld "Vertragsart", Schreibweise wie auf der bisherigen Seite. */
function macoffice_applecare_contract( array $sel ): string {
    return $sel['plan'] ? $sel['plan_name'] . ' um ' . $sel['price'] : '';
}

/**
 * Inhalt des Rechners für eine Auswahl.
 */
function macoffice_applecare_render( array $sel, string $base ): string {
    $data = macoffice_applecare_data();
    $url  = static fn( array $args, string $anchor ): string => esc_url( add_query_arg( array_filter( $args ), $base ) . '#' . $anchor );

    // $items: Wert => Beschriftung
    $level = static function ( string $title, string $class, array $items, string $selected, callable $href ): string {
        if ( ! $items ) {
            return '';
        }
        $out = '<div class="service-prices__section service-prices__section--' . esc_attr( $class ) . '"><h3 class="service-prices__heading">' . esc_html( $title ) . '</h3><ul class="service-prices__list">';
        foreach ( $items as $value => $label ) {
            $current = (string) $value === $selected;
            $out    .= sprintf(
                '<li><a class="btn btn--outline service-prices__option%s" href="%s"%s>%s</a></li>',
                $current ? ' is-selected' : '',
                $href( (string) $value ),
                $current ? ' aria-current="true"' : '',
                esc_html( $label )
            );
        }
        return $out . '</ul></div>';
    };

    $group = $sel['group'];
    $model = $sel['model'];
    $plan  = $sel['plan'];

    ob_start();
    printf(
        '<div class="service-prices__head"><h2 class="wp-block-heading">Wählen Sie Ihr Gerät für AppleCare+ aus:</h2><a class="service-prices__reset%s" href="%s"%s><span aria-hidden="true">↺</span> Zurücksetzen</a></div>',
        $group ? '' : ' is-hidden',
        esc_url( $base . '#applecare-prices' ),
        $group ? '' : ' aria-hidden="true" tabindex="-1"'
    );

    // 1. Geräte-Art
    echo $level( 'Geräte-Art', 'type', array_map( static fn( $entry ) => $entry['title'], $data ), $group, static fn( $v ) => $url( array( 'ac' => $v ), 'ac-2' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
    echo '<div id="ac-2"></div>';

    // 2. Geräte-Modell
    $models = array();
    foreach ( $group ? $data[ $group ]['rows'] : array() as $row ) {
        $models[ macoffice_applecare_slug( $row['model'] ) ] = $row['model'];
    }
    echo $level( 'Geräte-Modell', 'model', $models, $model, static fn( $v ) => $url( array( 'ac' => $group, 'acm' => $v ), 'ac-3' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
    echo '<div id="ac-3"></div>';

    // 3. Vertragsart
    $plans = array();
    foreach ( $model ? $data[ $group ]['columns'] : array() as $i => $column ) {
        $plans[ $i + 1 ] = $column;
    }
    echo $level( 'Vertragsart', 'contract', $plans, $plan ? (string) $plan : '', static fn( $v ) => $url( array( 'ac' => $group, 'acm' => $model, 'acv' => $v ), 'ac-4' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
    echo '<div id="ac-4"></div>';

    // Für das Antragsformular darunter (JavaScript trägt Modell und Vertragsart ein)
    printf(
        '<div class="service-prices__summary" hidden data-model="%s" data-contract="%s"></div>',
        esc_attr( $sel['model_name'] ),
        esc_attr( macoffice_applecare_contract( $sel ) )
    );

    // 4. Preis
    if ( $plan ) {
        $label = 'Preis:';
        if ( false !== strpos( $sel['plan_name'], 'monatlich' ) ) {
            $label = 'Preis pro Monat:';
        } elseif ( false !== strpos( $sel['plan_name'], 'jährlich' ) ) {
            $label = 'Preis pro Jahr:';
        }
        echo '<div class="service-prices__result">';
        echo '<p class="service-prices__result-label">' . esc_html( $label ) . '</p>';
        echo '<p class="service-prices__result-price">' . esc_html( $sel['price'] ) . '</p>';
        echo '</div>';
    }

    return (string) ob_get_clean();
}

add_shortcode( 'shortcode_applecare', static function (): string {
    $base = get_permalink() ?: home_url( '/' );
    return sprintf(
        '<div class="service-prices" id="applecare-prices" data-calculator="applecare" data-endpoint="%s" data-base="%s"><div class="service-prices__body" aria-live="polite">%s</div></div>',
        esc_url( admin_url( 'admin-ajax.php' ) ),
        esc_url( $base ),
        macoffice_applecare_render( macoffice_applecare_selection( $_GET ), $base ) // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.EscapeOutput
    );
} );

/**
 * AJAX: nur der Inhalt des Rechners (öffentlich, nur lesend).
 */
function macoffice_applecare_ajax(): void {
    $base = isset( $_GET['base'] ) ? esc_url_raw( wp_unslash( $_GET['base'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
    $base = $base ? wp_validate_redirect( $base, home_url( '/' ) ) : home_url( '/' );
    $base = remove_query_arg( array( 'ac', 'acm', 'acv', 'device' ), $base );

    nocache_headers();
    wp_send_json_success( array( 'html' => macoffice_applecare_render( macoffice_applecare_selection( $_GET ), $base ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
}
add_action( 'wp_ajax_macoffice_ac', 'macoffice_applecare_ajax' );
add_action( 'wp_ajax_nopriv_macoffice_ac', 'macoffice_applecare_ajax' );

/**
 * Ohne JavaScript: die schreibgeschützten Formularfelder "modell" und "vertrag" aus der Auswahl vorbelegen.
 */
add_filter( 'wpcf7_form_tag', static function ( $tag ) {
    if ( ! is_array( $tag ) || ! in_array( $tag['name'] ?? '', array( 'modell', 'vertrag' ), true ) ) {
        return $tag;
    }
    $sel   = macoffice_applecare_selection( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification
    $value = 'modell' === $tag['name'] ? $sel['model_name'] : macoffice_applecare_contract( $sel );
    if ( '' !== $value ) {
        $tag['values']     = array( $value );
        $tag['raw_values'] = array( $value );
    }
    return $tag;
} );
