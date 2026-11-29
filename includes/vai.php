<?php
/**
 * Passaggio per Colibri: …/wp-admin/admin-ajax.php?action=assistentino_vai
 * Se sei già dentro porta alla pagina Aggiornamenti, altrimenti alla pagina di accesso
 * (anche quella con indirizzo personalizzato, che i plugin come WPS Hide Login mettono in wp_login_url).
 * admin-ajax.php non è bloccato da quei plugin e non finisce nelle cache delle pagine.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function assistentino_vai() {
	nocache_headers();
	$dove = is_user_logged_in() ? admin_url( 'update-core.php' ) : wp_login_url();
	wp_safe_redirect( $dove );
	exit;
}
add_action( 'wp_ajax_assistentino_vai', 'assistentino_vai' );
add_action( 'wp_ajax_nopriv_assistentino_vai', 'assistentino_vai' );
