<?php
/**
 * AppleCare+: Preise je Gerätegruppe. Stand: Live-Seite macoffice.at/applecare, 21.12.2026.
 *
 * Preise ändern: hier anpassen. Pro Gruppe: 'columns' = Vertragsarten, 'rows' = Modelle mit einem Preis je Vertragsart
 * (gleiche Reihenfolge wie 'columns').
 *
 * @package Macoffice_Project
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return array(
    'iphone' => array(
        'title'   => 'iPhone',
        'columns' => array( 'AppleCare+ (2 Jahre)', 'AppleCare+ mit Diebstahl und Verlust (2 Jahre)', 'AppleCare+ (monatlich)', 'AppleCare+ mit Diebstahl und Verlust (monatlich)' ),
        'rows'    => array(
            array( 'model' => 'iPhone Duo', 'prices' => array( '€ 359,-', '€ 429,-', '€ 17,99', '€ 20,99' ) ),
            array( 'model' => 'iPhone 18 Pro, iPhone 18 Pro Max, iPhone Air', 'prices' => array( '€ 249,-', '€ 319,-', '€ 12,99', '€ 15,99' ) ),
            array( 'model' => 'iPhone 17, iPhone 16', 'prices' => array( '€ 189,-', '€ 249,-', '€ 9,99', '€ 12,99' ) ),
            array( 'model' => 'iPhone 17e, iPhone 16e', 'prices' => array( '€ 159,-', '€ 219,-', '€ 7,99', '€ 10,99' ) ),
        ),
    ),
    'ipad' => array(
        'title'   => 'iPad',
        'columns' => array( 'AppleCare+ (2 Jahre)', 'AppleCare+ (monatlich)' ),
        'rows'    => array(
            array( 'model' => '13″ iPad Pro', 'prices' => array( '€ 209,-', '€ 10,49' ) ),
            array( 'model' => '11″ iPad Pro', 'prices' => array( '€ 189,-', '€ 9,49' ) ),
            array( 'model' => '13″ iPad Air', 'prices' => array( '€ 129,-', '€ 6,49' ) ),
            array( 'model' => '11″ iPad Air', 'prices' => array( '€ 109,-', '€ 5,49' ) ),
            array( 'model' => 'iPad 11″ A16, iPad mini', 'prices' => array( '€ 99,-', '€ 4,99' ) ),
        ),
    ),
    'mac' => array(
        'title'   => 'Mac',
        'columns' => array( 'AppleCare+ (3 Jahre)', 'AppleCare+ (jährlich)' ),
        'rows'    => array(
            array( 'model' => '16″ MacBook Pro PROLED', 'prices' => array( '€ 579,-', '€ 199,99' ) ),
            array( 'model' => '16″ MacBook Pro M5 Pro und Max', 'prices' => array( '€ 509,-', '€ 169,99' ) ),
            array( 'model' => '14″ MacBook Pro PROLED', 'prices' => array( '€ 479,-', '€ 159,99' ) ),
            array( 'model' => '14″ MacBook Pro M5 Pro und Max', 'prices' => array( '€ 419,-', '€ 139,99' ) ),
            array( 'model' => '14″ MacBook Pro M6', 'prices' => array( '€ 359,-', '€ 119,99' ) ),
            array( 'model' => '15″ MacBook Air', 'prices' => array( '€ 299,-', '€ 99,99' ) ),
            array( 'model' => '13″ MacBook Air', 'prices' => array( '€ 269,-', '€ 89,99' ) ),
            array( 'model' => 'iMac', 'prices' => array( '€ 219,-', '€ 74,99' ) ),
            array( 'model' => 'Mac Studio', 'prices' => array( '€ 219,-', '€ 74,99' ) ),
            array( 'model' => 'MacBook Neo', 'prices' => array( '€ 179,-', '€ 64,99' ) ),
            array( 'model' => 'Mac mini', 'prices' => array( '€ 149,-', '€ 49,99' ) ),
        ),
    ),
    'watch' => array(
        'title'   => 'Watch',
        'columns' => array( 'AppleCare+ (2 Jahre)', 'AppleCare+ (monatlich)' ),
        'rows'    => array(
            array( 'model' => 'Apple Watch Ultra', 'prices' => array( '€ 109,-', '€ 5,49' ) ),
            array( 'model' => 'Apple Watch Series', 'prices' => array( '€ 89,-', '€ 4,49' ) ),
            array( 'model' => 'Apple Watch SE', 'prices' => array( '€ 59,-', '€ 2,99' ) ),
        ),
    ),
    'kopfhoerer' => array(
        'title'   => 'Kopfhörer',
        'columns' => array( 'AppleCare+ (2 Jahre)' ),
        'rows'    => array(
            array( 'model' => 'AirPods', 'prices' => array( '€ 29,-' ) ),
            array( 'model' => 'AirPods Pro', 'prices' => array( '€ 39,-' ) ),
            array( 'model' => 'AirPods Max', 'prices' => array( '€ 59,-' ) ),
        ),
    ),
    'display' => array(
        'title'   => 'Display',
        'columns' => array( 'AppleCare+ (3 Jahre)' ),
        'rows'    => array(
            array( 'model' => 'Studio Display XDR', 'prices' => array( '€ 319,-' ) ),
            array( 'model' => 'Apple Studio Display', 'prices' => array( '€ 159,-' ) ),
        ),
    ),
    'tv' => array(
        'title'   => 'TV',
        'columns' => array( 'AppleCare+ (3 Jahre)' ),
        'rows'    => array(
            array( 'model' => 'Apple TV', 'prices' => array( '€ 45,-' ) ),
        ),
    ),
    'homepod' => array(
        'title'   => 'HomePod',
        'columns' => array( 'AppleCare+ (2 Jahre)' ),
        'rows'    => array(
            array( 'model' => 'HomePod', 'prices' => array( '€ 39,-' ) ),
            array( 'model' => 'HomePod mini', 'prices' => array( '€ 19,-' ) ),
        ),
    ),
);
