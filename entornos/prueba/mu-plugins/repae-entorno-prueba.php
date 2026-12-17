<?php
/**
 * Plugin Name: REPAE - Entorno de prueba
 * Description: Protege la copia de prueba (prueba.repae.org.py): no envía correos, no se indexa y solo la ven usuarios con sesión iniciada.
 * Version:     1.1.0
 *
 * Instalar SOLO en la copia de prueba, en wp-content/mu-plugins/.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Seguro: si por error se copia a producción, no hace nada.
if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) || 'staging' !== WP_ENVIRONMENT_TYPE ) {
	return;
}

/**
 * 1. Ningún correo sale de la copia de prueba. Se registran en
 *    wp-content/uploads/repae-correos-prueba.log para poder revisarlos.
 */
add_filter(
	'pre_wp_mail',
	function ( $null, $atts ) {
		$to      = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : (string) $atts['to'];
		$linea   = sprintf( "[%s] Para: %s | Asunto: %s\n", wp_date( 'Y-m-d H:i:s' ), $to, $atts['subject'] );
		// Enlaces del mensaje, para poder seguir los flujos (confirmación, contraseña) en las pruebas.
		if ( preg_match_all( '/href="([^"]+)"/', (string) $atts['message'], $m ) ) {
			$linea .= '    Enlaces: ' . implode( ' ', array_unique( array_map( 'html_entity_decode', $m[1] ) ) ) . "\n";
		}
		$texto  = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $atts['message'] ) ) );
		$linea .= '    Texto: ' . mb_substr( $texto, 0, 1500 ) . "\n";
		$archivo = WP_CONTENT_DIR . '/uploads/repae-correos-prueba.log';
		file_put_contents( $archivo, $linea, FILE_APPEND | LOCK_EX );
		return true; // Simula envío exitoso.
	},
	1,
	2
);

/**
 * 2. Sin indexación en buscadores.
 */
add_filter( 'pre_option_blog_public', '__return_zero' );
add_action(
	'send_headers',
	function () {
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}
);

/**
 * 3. Solo usuarios con sesión iniciada. El resto va a la pantalla de acceso.
 */
add_action(
	'template_redirect',
	function () {
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
	},
	0
);
add_filter(
	'rest_authentication_errors',
	function ( $result ) {
		if ( ! empty( $result ) || is_user_logged_in() ) {
			return $result;
		}
		return new WP_Error( 'repae_prueba', 'Copia de prueba: requiere sesión.', array( 'status' => 401 ) );
	}
);

/**
 * 4. Aviso visible en la barra superior.
 */
add_action(
	'admin_bar_menu',
	function ( $bar ) {
		$bar->add_node(
			array(
				'id'    => 'repae-prueba',
				'title' => 'COPIA DE PRUEBA: no envía correos',
				'meta'  => array( 'html' => '<style>#wp-admin-bar-repae-prueba>.ab-item{background:#b32d2e!important;color:#fff!important;font-weight:600}</style>' ),
			)
		);
	},
	1
);
