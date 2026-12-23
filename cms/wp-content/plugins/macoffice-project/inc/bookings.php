<?php
/**
 * macoffice.at – Anpassungen an Media Lab Bookings.
 *
 * Datepicker (flatpickr 4.6.13, MIT) vom eigenen Server statt von cdnjs.cloudflare.com:
 * sonst geht beim Aufruf der Terminseite ohne Einwilligung die IP des Besuchers an Dritte.
 * Das Plugin registriert die Handles mit Priorität 10, hier werden sie danach ersetzt.
 *
 * @package macoffice-project
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! defined( 'MLB_VERSION' ) ) {
			return;
		}

		$base = MACOFFICE_PROJECT_URL . 'assets/flatpickr/';

		wp_deregister_style( 'flatpickr' );
		wp_deregister_script( 'flatpickr' );
		wp_deregister_script( 'flatpickr-de' );

		wp_register_style( 'flatpickr', $base . 'flatpickr.min.css', array(), '4.6.13' );
		wp_register_script( 'flatpickr', $base . 'flatpickr.min.js', array(), '4.6.13', true );
		wp_register_script( 'flatpickr-de', $base . 'de.js', array( 'flatpickr' ), '4.6.13', true );
	},
	20
);
