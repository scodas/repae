<?php
/**
 * Directorio ligado al padrón: una ficha se ve en el sitio solo si su autor es socio activo
 * o por renovar y autorizó la publicación. Las fichas ocultas no se borran.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Usuarios cuyas fichas no se muestran. Las cuentas que no están vinculadas a un socio
 * (por ejemplo, administradores) no se tocan.
 */
function rps_autores_ocultos() {
	static $ids = null;
	if ( null === $ids ) {
		global $wpdb;
		$ids = array_map(
			'intval',
			$wpdb->get_col( 'SELECT user_id FROM ' . rps_tabla( 'socios' ) . " WHERE user_id IS NOT NULL AND NOT ( estado IN ('activo','por_renovar') AND autoriza_directorio = 1 )" )
		);
	}
	return $ids;
}

function rps_ficha_visible( $user_id ) {
	return ! in_array( (int) $user_id, rps_autores_ocultos(), true );
}

add_action(
	'pre_get_posts',
	function ( $q ) {
		// Solo en el sitio público (páginas, búsquedas por AJAX y API). El escritorio,
		// WP-CLI y las tareas programadas ven todas las fichas.
		if ( ( is_admin() && ! wp_doing_ajax() ) || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$tipo = (array) $q->get( 'post_type' );
		if ( ! in_array( 'profesional', $tipo, true ) && ! ( $q->is_main_query() && ( $q->is_post_type_archive( 'profesional' ) || $q->is_singular( 'profesional' ) ) ) ) {
			return;
		}
		// La consulta de /mi-perfil/ busca la ficha propia por autor: esa no se filtra.
		if ( $q->get( 'author' ) && 'any' === $q->get( 'post_status' ) ) {
			return;
		}
		$ocultos = rps_autores_ocultos();
		if ( $ocultos ) {
			$q->set( 'author__not_in', array_unique( array_merge( (array) $q->get( 'author__not_in' ), $ocultos ) ) );
		}
	}
);

/**
 * Al guardar la ficha desde /mi-perfil/: los socios importados del padrón anterior
 * autorizan la publicación con ese acto, y Secretaría recibe aviso de la primera publicación.
 */
add_action(
	'acf/save_post',
	function ( $post_id ) {
		if ( is_admin() || 'profesional' !== get_post_type( $post_id ) ) {
			return;
		}
		$autor = (int) get_post_field( 'post_author', $post_id );
		$s     = $autor ? rps_obtener_por_usuario( $autor ) : null;
		if ( ! $s ) {
			return;
		}
		$datos = array();
		if ( ! $s->autoriza_directorio && 'importacion' === $s->origen ) {
			$datos['autoriza_directorio'] = 1;
			rps_registrar( $s->id, 'directorio', 'Completó su ficha del Directorio: autoriza la publicación' );
		}
		if ( ! $s->ficha_aviso_at ) {
			$datos['ficha_aviso_at'] = rps_ahora();
			rps_correo_ficha_nueva( $s, $post_id );
		}
		if ( $datos ) {
			rps_actualizar( $s->id, $datos );
		}
	},
	30
);

/**
 * Aviso en /mi-perfil/ cuando la ficha no se muestra en el Directorio.
 */
add_filter(
	'do_shortcode_tag',
	function ( $salida, $tag ) {
		if ( 'repae_mi_perfil' !== $tag || ! is_user_logged_in() ) {
			return $salida;
		}
		$s = rps_obtener_por_usuario( get_current_user_id() );
		if ( ! $s || rps_ficha_visible( get_current_user_id() ) ) {
			return $salida;
		}
		wp_enqueue_style( 'repae-socios' );
		if ( in_array( $s->estado, array( 'activo', 'por_renovar' ), true ) ) {
			$msg = 'Tu ficha no se muestra en el Directorio porque no autorizaste su publicación. Podés autorizarla en <a href="' . esc_url( rps_url_pagina( 'mi_cuenta', '/mi-cuenta/' ) ) . '">Mi cuenta</a>.';
		} else {
			$msg = 'Tu ficha se publica en el Directorio cuando tu membresía está activa. Mirá tu estado y la cuota en <a href="' . esc_url( rps_url_pagina( 'mi_cuenta', '/mi-cuenta/' ) ) . '">Mi cuenta</a>.';
		}
		return '<div class="rps-aviso">' . $msg . '</div>' . $salida;
	},
	10,
	2
);

/**
 * Registro abierto cerrado: las cuentas las crea el sistema al admitir a un socio.
 */
add_filter( 'pre_option_users_can_register', '__return_zero' );
