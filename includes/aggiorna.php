<?php
/**
 * Endpoint di scrittura: POST /wp-json/assistentino/v1/aggiorna
 * Aggiorna uno o più plugin (o tutti quelli con un aggiornamento disponibile).
 *
 * Dalla 1.2.0 è attivo di default: chi ha la chiave (intestazione X-Assistentino-Key, la stessa
 * della lettura dello stato) può aggiornare i plugin, come una dashboard centrale.
 * Dalla pagina Strumenti → Buppy si può escludere il sito: allora risponde 403.
 *
 * Corpo JSON:
 *   { "tutti": true }                      aggiorna tutti i plugin e i temi con un aggiornamento
 *   { "plugins": ["dir/file.php", ...] }   aggiorna solo i plugin indicati
 *   { "temi": ["stylesheet", ...] }        aggiorna solo i temi indicati (per stylesheet)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'assistentino/v1', '/aggiorna', array(
		'methods'             => 'POST',
		'callback'            => 'assistentino_aggiorna',
		'permission_callback' => 'assistentino_permesso_aggiorna',
		'show_in_index'       => false,
	) );
} );

/**
 * Chiave giusta E sito non escluso. Altrimenti risponde come se il percorso non esistesse
 * (chiave mancante/sbagliata) o 403 (aggiornamenti non autorizzati su questo sito).
 */
function assistentino_permesso_aggiorna( WP_REST_Request $request ) {
	$permesso = assistentino_permesso( $request );   // stessa chiave della lettura
	if ( is_wp_error( $permesso ) ) {
		return $permesso;
	}
	if ( ! assistentino_aggiornamenti_attivi() ) {
		return new WP_Error(
			'assistentino_spento',
			'Gli aggiornamenti da Colibri non sono attivi su questo sito.',
			array( 'status' => 403 )
		);
	}
	return true;
}

function assistentino_aggiornamenti_attivi() {
	// non impostata = attivi (default dalla 1.2.0); 0 = sito escluso da Strumenti → Buppy
	return (bool) get_option( 'assistentino_aggiornamenti', 1 );
}

function assistentino_aggiorna( WP_REST_Request $request ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/theme.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	// il sito deve poter scrivere i propri file da solo; se servono credenziali FTP, fermati
	ob_start();
	$creds = request_filesystem_credentials( '', '', false, false, null );
	$fs_ok = ( false !== $creds ) && WP_Filesystem( $creds );
	ob_end_clean();
	if ( ! $fs_ok ) {
		return new WP_Error(
			'assistentino_fs',
			'Il sito non può aggiornare i file da solo (servono credenziali FTP/SSH).',
			array( 'status' => 409 )
		);
	}

	// rilegge gli aggiornamenti disponibili, così la lista è fresca
	wp_clean_plugins_cache( true );
	if ( function_exists( 'wp_update_plugins' ) ) {
		wp_update_plugins();
	}
	$upd         = get_site_transient( 'update_plugins' );
	$disponibili = ( is_object( $upd ) && ! empty( $upd->response ) )
		? array_keys( (array) $upd->response ) : array();

	$body = (array) $request->get_json_params();
	if ( ! empty( $body['tutti'] ) ) {
		$da_fare = $disponibili;
	} else {
		$richiesti = ( isset( $body['plugins'] ) && is_array( $body['plugins'] ) ) ? $body['plugins'] : array();
		$da_fare   = array_values( array_intersect( $richiesti, $disponibili ) );
	}

	$prima = get_plugins();
	$esiti = array();

	if ( $da_fare ) {
		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$upgrader->bulk_upgrade( $da_fare );

		wp_clean_plugins_cache( true );
		$dopo = get_plugins();
		foreach ( $da_fare as $file ) {
			$da = isset( $prima[ $file ]['Version'] ) ? (string) $prima[ $file ]['Version'] : '';
			$a  = isset( $dopo[ $file ]['Version'] ) ? (string) $dopo[ $file ]['Version'] : '';
			$esiti[ $file ] = array(
				'ok'   => ( '' !== $a && $da !== $a ),   // versione cambiata = aggiornato
				'da'   => $da,
				'a'    => $a,
				'nome' => isset( $dopo[ $file ]['Name'] ) ? wp_strip_all_tags( $dopo[ $file ]['Name'] ) : $file,
			);
		}
		// l'aggiornamento ha rinfrescato il transient: ricalcola cosa resta
		$upd         = get_site_transient( 'update_plugins' );
		$disponibili = ( is_object( $upd ) && ! empty( $upd->response ) )
			? array_keys( (array) $upd->response ) : array();
	}

	// --- temi: stessa logica, con Theme_Upgrader ---
	wp_clean_themes_cache();
	if ( function_exists( 'wp_update_themes' ) ) {
		wp_update_themes();
	}
	$upd_t         = get_site_transient( 'update_themes' );
	$disponibili_t = ( is_object( $upd_t ) && ! empty( $upd_t->response ) )
		? array_keys( (array) $upd_t->response ) : array();

	if ( ! empty( $body['tutti'] ) ) {
		$da_fare_t = $disponibili_t;
	} else {
		$richiesti_t = ( isset( $body['temi'] ) && is_array( $body['temi'] ) ) ? $body['temi'] : array();
		$da_fare_t   = array_values( array_intersect( $richiesti_t, $disponibili_t ) );
	}

	$esiti_t = array();
	if ( $da_fare_t ) {
		$ver_prima = array();
		foreach ( $da_fare_t as $slug ) {
			$t                   = wp_get_theme( $slug );
			$ver_prima[ $slug ]  = $t->exists() ? (string) $t->get( 'Version' ) : '';
		}
		$skin_t     = new Automatic_Upgrader_Skin();
		$upgrader_t = new Theme_Upgrader( $skin_t );
		$upgrader_t->bulk_upgrade( $da_fare_t );

		wp_clean_themes_cache();
		foreach ( $da_fare_t as $slug ) {
			$t = wp_get_theme( $slug );
			$da = isset( $ver_prima[ $slug ] ) ? $ver_prima[ $slug ] : '';
			$a  = $t->exists() ? (string) $t->get( 'Version' ) : '';
			$esiti_t[ $slug ] = array(
				'ok'   => ( '' !== $a && $da !== $a ),   // versione cambiata = aggiornato
				'da'   => $da,
				'a'    => $a,
				'nome' => $t->exists() ? wp_strip_all_tags( $t->get( 'Name' ) ) : $slug,
			);
		}
		$upd_t         = get_site_transient( 'update_themes' );
		$disponibili_t = ( is_object( $upd_t ) && ! empty( $upd_t->response ) )
			? array_keys( (array) $upd_t->response ) : array();
	}

	$response = rest_ensure_response( array(
		'aggiornati'    => $esiti,
		'aggiornati_temi' => $esiti_t,
		'nessuno'       => empty( $da_fare ) && empty( $da_fare_t ),
		'restano'       => array_values( $disponibili ),     // plugin ancora da aggiornare
		'restano_temi'  => array_values( $disponibili_t ),   // temi ancora da aggiornare
		'generated_at'  => gmdate( 'c' ),
	) );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}
