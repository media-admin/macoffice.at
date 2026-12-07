<?php
/**
 * Inhalt und Formatierung
 *
 *  - Datumsformat: überall dd.mm.yyyy (z. B. 26.10.1991).
 *  - Beitragsinhalt: ab der ersten H2-Überschrift in einen eigenen, vollbreiten Container teilen.
 *
 * @package macoffice
 */

defined( 'ABSPATH' ) || exit;

/**
 * Datumsformat: überall dd.mm.yyyy.
 *
 * Der Filter greift überall dort, wo WordPress, WooCommerce oder das Theme das Format aus den Einstellungen lesen
 * (get_the_date(), get_comment_date(), wc_format_datetime(), get_option( 'date_format' )). Stellen mit eigenem
 * Format (z. B. 'd.m.Y' oder 'c' für datetime-Attribute) sind nicht betroffen.
 *
 * @return string
 */
function macoffice_date_format() {
	return 'd.m.Y';
}
add_filter( 'option_date_format', 'macoffice_date_format' );

/**
 * Beitragsinhalt in zwei Teile teilen: Text vor der ersten H2 und alles ab der ersten H2.
 *
 * Der erste Teil steht im Beitrag neben dem Beitragsbild, der zweite Teil in voller Container-Breite darunter.
 * Gibt es keine H2, bleibt der gesamte Inhalt im ersten Teil.
 *
 * Geteilt wird nur auf oberster Ebene, damit kein HTML zerrissen wird: bei Block-Inhalt am ersten H2-Block,
 * bei klassischem Inhalt an der ersten <h2>, vor der alle <div> geschlossen sind.
 * Aufruf nur innerhalb der Loop.
 *
 * @return array{0:string,1:string} Gefilterter HTML-Code: [ vor der ersten H2, ab der ersten H2 ].
 */
function macoffice_split_post_content() {
	$raw    = (string) get_the_content( null, false );
	$before = $raw;
	$after  = '';

	if ( has_blocks( $raw ) ) {
		$blocks = parse_blocks( $raw );

		foreach ( $blocks as $index => $block ) {
			$is_h2 = 'core/heading' === $block['blockName']
				&& 2 === (int) ( $block['attrs']['level'] ?? 2 );

			if ( $is_h2 ) {
				$before = serialize_blocks( array_slice( $blocks, 0, $index ) );
				$after  = serialize_blocks( array_slice( $blocks, $index ) );
				break;
			}
		}
	} elseif ( preg_match_all( '/<h2[\s>]/i', $raw, $matches, PREG_OFFSET_CAPTURE ) ) {
		// Erste <h2> auf oberster Ebene: davor sind alle <div> geschlossen
		foreach ( $matches[0] as $match ) {
			$position = $match[1];
			$head     = strtolower( substr( $raw, 0, $position ) );

			if ( substr_count( $head, '<div' ) === substr_count( $head, '</div' ) ) {
				$before = substr( $raw, 0, $position );
				$after  = substr( $raw, $position );
				break;
			}
		}
	}

	$render = static function ( $html ) {
		if ( '' === trim( $html ) ) {
			return '';
		}

		$html = apply_filters( 'the_content', $html );

		return str_replace( ']]>', ']]&gt;', $html );
	};

	return [ $render( $before ), $render( $after ) ];
}

/**
 * Seitenumbruch-Links (<!--nextpage-->) unter dem Beitragsinhalt.
 */
function macoffice_post_page_links() {
	wp_link_pages( [
		'before' => '<div class="page-links">' . esc_html__( 'Seiten:', 'macoffice' ),
		'after'  => '</div>',
	] );
}
