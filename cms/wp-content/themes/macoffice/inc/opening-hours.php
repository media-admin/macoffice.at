<?php
/**
 * macoffice: Öffnungszeiten auswerten und Status (offen / gleich offen oder zu / geschlossen) bestimmen
 *
 * Quelle ist der Freitext aus Agency Core → Top Header → Öffnungszeiten (ACF-Option top_header_hours),
 * z. B. "Mo - Fr 10 - 18 Uhr | Sa 10 - 13 Uhr". Erkannt werden Wochentage (einzeln, Bereiche, Listen) und
 * eine oder mehrere Zeitspannen pro Zeile ("Mo - Fr 8 - 12 und 13 - 17", "Sa 10:00-13:00").
 * Zeilen, die sich nicht auswerten lassen, werden ignoriert; ohne erkennbare Zeiten gibt es keinen Punkt.
 *
 * Der Status wird hier einmal serverseitig bestimmt (Startzustand) und danach im Browser von
 * assets/src/js/components/opening-hours.js laufend aktualisiert (Seiten können gecacht sein).
 *
 * Filter:
 *   macoffice_closed_dates     Zusätzliche geschlossene Tage (Betriebsurlaub): array von 'YYYY-MM-DD'
 *   macoffice_closed_on_holidays  false = gesetzliche Feiertage NICHT als geschlossen werten (Standard: true)
 *   macoffice_opening_soon_minutes  Vorlaufzeit für „orange“ in Minuten (Standard: 15)
 *
 * @package Macoffice
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const MACOFFICE_HOURS_TZ = 'Europe/Vienna';

/**
 * Freitext in Zeitfenster zerlegen.
 *
 * @return array<int,array{d:int[],o:int,c:int}> d = ISO-Wochentage (1 = Mo … 7 = So), o/c = Minuten seit 0:00
 */
function macoffice_parse_opening_hours( string $text ): array {
    $days  = array( 'mo' => 1, 'di' => 2, 'mi' => 3, 'do' => 4, 'fr' => 5, 'sa' => 6, 'so' => 7 );
    $slots = array();

    foreach ( preg_split( '/\s*[|\n;]\s*/', $text ) as $line ) {
        $line = trim( $line );
        if ( ! preg_match( '/^((?:mo|di|mi|do|fr|sa|so)\b[^0-9]*?)\s+(\d.*)$/iu', $line, $m ) ) {
            continue;
        }

        // Wochentage: "Mo - Fr", "Mo, Mi, Fr", "Sa"
        $day_part = mb_strtolower( $m[1] );
        $set      = array();
        if ( preg_match( '/^(mo|di|mi|do|fr|sa|so)\s*[-–]\s*(mo|di|mi|do|fr|sa|so)\b/u', $day_part, $r ) ) {
            $from = $days[ $r[1] ];
            $to   = $days[ $r[2] ];
            for ( $d = $from; ; $d = $d % 7 + 1 ) {
                $set[] = $d;
                if ( $d === $to ) {
                    break;
                }
            }
        } else {
            preg_match_all( '/\b(mo|di|mi|do|fr|sa|so)\b/u', $day_part, $r );
            foreach ( $r[1] as $key ) {
                $set[] = $days[ $key ];
            }
        }
        if ( ! $set ) {
            continue;
        }

        // Zeitspannen: "10 - 18", "10:00-18:00", "9.30 - 12", mehrere durch "und" / "," getrennt
        if ( ! preg_match_all( '/(\d{1,2})(?:[:.](\d{2}))?\s*[-–]\s*(\d{1,2})(?:[:.](\d{2}))?/u', $m[2], $t, PREG_SET_ORDER ) ) {
            continue;
        }
        foreach ( $t as $span ) {
            $open  = (int) $span[1] * 60 + (int) ( $span[2] ?? 0 );
            $close = (int) $span[3] * 60 + (int) ( $span[4] ?? 0 );
            if ( $close > $open && $close <= 24 * 60 ) {
                $slots[] = array( 'd' => array_values( array_unique( $set ) ), 'o' => $open, 'c' => $close );
            }
        }
    }

    return $slots;
}

/**
 * Gesetzliche Feiertage in Österreich (arbeitsfrei) für ein Jahr als 'YYYY-MM-DD'.
 *
 * @return string[]
 */
function macoffice_austrian_holidays( int $year ): array {
    // Ostersonntag (Gauß, gregorianisch)
    $a = $year % 19;
    $b = intdiv( $year, 100 );
    $c = $year % 100;
    $d = intdiv( $b, 4 );
    $e = $b % 4;
    $f = intdiv( $b + 8, 25 );
    $g = intdiv( $b - $f + 1, 3 );
    $h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
    $i = intdiv( $c, 4 );
    $k = $c % 4;
    $l = ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7;
    $m = intdiv( $a + 11 * $h + 22 * $l, 451 );
    $month = intdiv( $h + $l - 7 * $m + 114, 31 );
    $day   = ( $h + $l - 7 * $m + 114 ) % 31 + 1;
    $easter = new DateTimeImmutable( sprintf( '%04d-%02d-%02d', $year, $month, $day ), new DateTimeZone( MACOFFICE_HOURS_TZ ) );

    $dates = array(
        "$year-01-01", "$year-01-06", "$year-05-01", "$year-08-15",
        "$year-10-26", "$year-11-01", "$year-12-08", "$year-12-25", "$year-12-26",
    );
    // Ostermontag, Christi Himmelfahrt, Pfingstmontag, Fronleichnam
    foreach ( array( 1, 39, 50, 60 ) as $offset ) {
        $dates[] = $easter->modify( "+$offset days" )->format( 'Y-m-d' );
    }

    return $dates;
}

/**
 * Tage, an denen geschlossen ist (Feiertage + Filter), für das laufende und das nächste Jahr.
 *
 * @return string[]
 */
function macoffice_closed_dates(): array {
    $dates = array();
    if ( apply_filters( 'macoffice_closed_on_holidays', true ) ) {
        $year  = (int) ( new DateTimeImmutable( 'now', new DateTimeZone( MACOFFICE_HOURS_TZ ) ) )->format( 'Y' );
        $dates = array_merge( macoffice_austrian_holidays( $year ), macoffice_austrian_holidays( $year + 1 ) );
    }
    $dates = array_merge( $dates, (array) apply_filters( 'macoffice_closed_dates', array() ) );
    sort( $dates );

    return array_values( array_unique( $dates ) );
}

/**
 * Status zu einem Zeitpunkt (Wiener Zeit).
 *
 * @param array<int,array{d:int[],o:int,c:int}> $slots
 * @param string[]                              $closed_dates
 * @return string 'open' | 'closing-soon' | 'opening-soon' | 'closed'
 */
function macoffice_opening_status( array $slots, array $closed_dates = array(), ?DateTimeImmutable $now = null ): string {
    $now    = $now ?: new DateTimeImmutable( 'now', new DateTimeZone( MACOFFICE_HOURS_TZ ) );
    $now    = $now->setTimezone( new DateTimeZone( MACOFFICE_HOURS_TZ ) );
    $soon   = max( 1, (int) apply_filters( 'macoffice_opening_soon_minutes', 15 ) );
    $minute = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
    $dow    = (int) $now->format( 'N' );

    if ( in_array( $now->format( 'Y-m-d' ), $closed_dates, true ) ) {
        return 'closed';
    }

    $status = 'closed';
    foreach ( $slots as $slot ) {
        if ( ! in_array( $dow, $slot['d'], true ) ) {
            continue;
        }
        if ( $minute >= $slot['o'] && $minute < $slot['c'] ) {
            return ( $slot['c'] - $minute <= $soon ) ? 'closing-soon' : 'open';
        }
        if ( $minute < $slot['o'] && $slot['o'] - $minute <= $soon ) {
            $status = 'opening-soon';
        }
    }

    return $status;
}

/**
 * Beschriftungen je Status (Tooltip und Screenreader).
 *
 * @return array<string,string>
 */
function macoffice_opening_labels(): array {
    return array(
        'open'         => __( 'Jetzt geöffnet', 'macoffice' ),
        'closing-soon' => __( 'Schließt in Kürze', 'macoffice' ),
        'opening-soon' => __( 'Öffnet in Kürze', 'macoffice' ),
        'closed'       => __( 'Derzeit geschlossen', 'macoffice' ),
    );
}
