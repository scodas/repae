#!/usr/local/bin/php -q
<?php
/**
 * Recibe por tubería (forwarder de cPanel "Pipe to a Program") cada correo enviado a la dirección de la
 * lista de socios y lo pasa a rps_lista_recibir(). Siempre termina con código 0 para que el servidor
 * no devuelva el correo al remitente; los problemas quedan en la bitácora.
 *
 * Forwarder: socios@lista.repae.org.py → |public_html/wp-content/plugins/repae-socios/bin/lista-pipe.php
 */

$crudo = stream_get_contents( STDIN );
if ( ! $crudo ) {
	exit( 0 );
}
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'repae.org.py';
$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'repae.org.py';
$_SERVER['REQUEST_URI'] = '/';
define( 'WP_USE_THEMES', false );
try {
	require dirname( __DIR__, 4 ) . '/wp-load.php';
	if ( function_exists( 'rps_lista_recibir_crudo' ) ) {
		rps_lista_recibir_crudo( $crudo );
	}
} catch ( Throwable $t ) {
	if ( function_exists( 'rps_registrar' ) ) {
		rps_registrar( null, 'lista', 'Error al recibir un correo de la lista: ' . $t->getMessage() );
	}
}
exit( 0 );
