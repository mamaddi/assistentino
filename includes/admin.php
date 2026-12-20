<?php
/**
 * Pagina Strumenti → Buppy: genera, mostra una sola volta e revoca la chiave.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_management_page( 'Buppy', 'Buppy', 'manage_options', 'assistentino', 'assistentino_pagina' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( ASSISTENTINO_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=assistentino' ) ) . '">Chiave</a>' );
	return $links;
} );

// genera una chiave nuova (sostituisce la precedente)
add_action( 'admin_post_assistentino_genera', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Permesso negato.' );
	}
	check_admin_referer( 'assistentino_genera' );

	$key = bin2hex( random_bytes( 24 ) );
	update_option( 'assistentino_key_hash', hash( 'sha256', $key ), false );
	update_option( 'assistentino_key_date', current_time( 'mysql' ), false );
	// la chiave in chiaro resta 10 minuti, solo per chi l'ha generata, e si vede una volta
	set_transient( 'assistentino_key_' . get_current_user_id(), $key, 10 * MINUTE_IN_SECONDS );

	wp_safe_redirect( admin_url( 'tools.php?page=assistentino' ) );
	exit;
} );

// revoca: nessuna chiave valida, l'endpoint non risponde più
add_action( 'admin_post_assistentino_revoca', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Permesso negato.' );
	}
	check_admin_referer( 'assistentino_revoca' );

	delete_option( 'assistentino_key_hash' );
	delete_option( 'assistentino_key_date' );
	wp_safe_redirect( admin_url( 'tools.php?page=assistentino&revocata=1' ) );
	exit;
} );

// esclude/riammette il sito dagli aggiornamenti dei plugin richiesti da Colibri (di default: attivi)
add_action( 'admin_post_assistentino_aggiornamenti', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Permesso negato.' );
	}
	check_admin_referer( 'assistentino_aggiornamenti' );
	update_option( 'assistentino_aggiornamenti', isset( $_POST['attiva'] ) ? 1 : 0, false );
	wp_safe_redirect( admin_url( 'tools.php?page=assistentino&agg=' . ( isset( $_POST['attiva'] ) ? 'on' : 'off' ) ) );
	exit;
} );

function assistentino_pagina() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$tkey  = 'assistentino_key_' . get_current_user_id();
	$nuova = get_transient( $tkey );
	if ( $nuova ) {
		delete_transient( $tkey );
	}
	$ha_chiave  = '' !== (string) get_option( 'assistentino_key_hash', '' );
	$data       = (string) get_option( 'assistentino_key_date', '' );
	$endpoint   = rest_url( 'assistentino/v1/stato' );
	$aggiorna_on = assistentino_aggiornamenti_attivi();
	?>
	<div class="wrap">
		<h1 style="display:flex;align-items:center;gap:.5rem"><img src="<?php echo esc_url( plugins_url( 'assets/icon.svg', ASSISTENTINO_FILE ) ); ?>" alt="" width="40" height="40" style="border-radius:8px">Buppy</h1>
		<p>Permette a Colibri di leggere lo stato di questo sito (versioni di WordPress e PHP, tema, plugin installati e aggiornamenti disponibili) e di aggiornarne i plugin. Non può modificare nient'altro.</p>

		<?php if ( isset( $_GET['revocata'] ) ) : ?>
			<div class="notice notice-success"><p>Chiave revocata: Colibri non può più leggere questo sito.</p></div>
		<?php endif; ?>

		<?php if ( $nuova ) : ?>
			<div class="notice notice-warning">
				<p><strong>Copia la chiave adesso e incollala in Colibri, nella pagina di questo sito.</strong> Per sicurezza non verrà più mostrata.</p>
				<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( $nuova ); ?>" onclick="this.select()"></p>
			</div>
		<?php endif; ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">Indirizzo per Colibri</th>
				<td><code><?php echo esc_html( $endpoint ); ?></code></td>
			</tr>
			<tr>
				<th scope="row">Chiave</th>
				<td>
					<?php if ( $ha_chiave ) : ?>
						Attiva<?php echo $data ? ', creata il ' . esc_html( mysql2date( 'd/m/Y H:i', $data ) ) : ''; ?>.
					<?php else : ?>
						Nessuna chiave: Colibri non può leggere questo sito.
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row">Aggiornamenti dei plugin</th>
				<td>
					<?php if ( $aggiorna_on ) : ?>
						<strong style="color:#1a7f37">Attivi</strong>: Colibri può aggiornare i plugin di questo sito.
					<?php else : ?>
						Spenti: Colibri legge soltanto. Accendili per aggiornare i plugin da Colibri.
					<?php endif; ?>
				</td>
			</tr>
		</table>

		<?php if ( isset( $_GET['agg'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo 'on' === $_GET['agg'] ? 'Aggiornamenti da Colibri attivati.' : 'Aggiornamenti da Colibri disattivati.'; ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-inline-end:1rem">
			<input type="hidden" name="action" value="assistentino_genera">
			<?php wp_nonce_field( 'assistentino_genera' ); ?>
			<?php submit_button( $ha_chiave ? 'Genera una chiave nuova' : 'Genera la chiave', 'primary', 'submit', false, $ha_chiave ? array( 'onclick' => "return confirm('La chiave attuale smetterà di funzionare. Continuare?')" ) : array() ); ?>
		</form>

		<?php if ( $ha_chiave ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
				<input type="hidden" name="action" value="assistentino_revoca">
				<?php wp_nonce_field( 'assistentino_revoca' ); ?>
				<?php submit_button( 'Revoca la chiave', 'delete', 'submit', false, array( 'onclick' => "return confirm('Colibri non potrà più leggere questo sito. Continuare?')" ) ); ?>
			</form>
		<?php endif; ?>

		<hr style="margin:1.5rem 0">
		<h2 style="font-size:1rem">Aggiornamenti dei plugin da Colibri</h2>
		<p style="max-width:40rem">Con la chiave, Colibri può aggiornare i plugin di questo sito da remoto, come dalla Bacheca: gli aggiornamenti arrivano dalle stesse fonti. Se questo sito va aggiornato solo a mano, escludilo.</p>
		<p><strong><?php echo $aggiorna_on ? 'Stato: Colibri può aggiornare i plugin.' : 'Stato: sito escluso, Colibri non può aggiornare i plugin.'; ?></strong></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="assistentino_aggiornamenti">
			<?php wp_nonce_field( 'assistentino_aggiornamenti' ); ?>
			<?php if ( $aggiorna_on ) : ?>
				<?php submit_button( 'Escludi questo sito dagli aggiornamenti', 'secondary', 'submit', false ); ?>
			<?php else : ?>
				<input type="hidden" name="attiva" value="1">
				<?php submit_button( 'Riammetti il sito agli aggiornamenti', 'primary', 'submit', false ); ?>
			<?php endif; ?>
		</form>
	</div>
	<?php
}
