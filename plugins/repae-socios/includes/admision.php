<?php
/**
 * Admisión: registro de la decisión de la Comisión, alta de usuario y ficha del Directorio.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registra lo que votó la Comisión Directiva sobre una solicitud.
 *
 * @param int    $id           Socio.
 * @param string $decision     'aprobada' | 'rechazada'.
 * @param string $fecha_sesion Y-m-d.
 * @param string $motivo       Observación interna.
 * @param bool   $avisar       Enviar el correo al postulante.
 * @return true|WP_Error
 */
function rps_registrar_decision( $id, $decision, $fecha_sesion, $motivo = '', $avisar = true ) {
	$socio = rps_obtener( $id );
	if ( ! $socio ) {
		return new WP_Error( 'rps', 'Solicitud no encontrada.' );
	}
	if ( 'postulante' !== $socio->estado ) {
		return new WP_Error( 'rps', 'La solicitud ya tiene una decisión registrada.' );
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $fecha_sesion ) ) {
		return new WP_Error( 'rps', 'Indicá la fecha de la sesión de la Comisión.' );
	}

	if ( 'rechazada' === $decision ) {
		rps_actualizar(
			$id,
			array(
				'estado'          => 'rechazado',
				'fecha_sesion'    => $fecha_sesion,
				'decision_motivo' => $motivo,
				'token'           => null,
			)
		);
		rps_registrar( $id, 'rechazo', sprintf( 'Comisión Directiva, sesión del %s. %s', $fecha_sesion, $motivo ) );
		if ( $avisar ) {
			rps_correo_rechazo( rps_obtener( $id ) );
		}
		return true;
	}

	if ( 'aprobada' !== $decision ) {
		return new WP_Error( 'rps', 'Decisión no válida.' );
	}

	$datos = array(
		'estado'          => 'admitido',
		'fecha_sesion'    => $fecha_sesion,
		'decision_motivo' => $motivo,
		'token'           => null,
	);
	if ( ! $socio->numero ) {
		$datos['numero'] = rps_siguiente_numero();
	}
	if ( ! $socio->fecha_ingreso || ! $socio->es_reactivacion ) {
		$datos['fecha_ingreso'] = $fecha_sesion;
		$datos['anio_ingreso']  = (int) substr( $fecha_sesion, 0, 4 );
	}
	rps_actualizar( $id, $datos );

	$cuenta = rps_asegurar_usuario( rps_obtener( $id ) );
	if ( is_wp_error( $cuenta ) ) {
		rps_registrar( $id, 'error', 'No se pudo crear la cuenta: ' . $cuenta->get_error_message() );
	}

	rps_registrar( $id, 'admision', sprintf( 'Comisión Directiva, sesión del %s. %s', $fecha_sesion, $motivo ) );

	if ( $avisar ) {
		$url = ( ! is_wp_error( $cuenta ) && $cuenta['nueva'] ) ? rps_url_definir_clave( $cuenta['user'] ) : '';
		rps_correo_bienvenida( rps_obtener( $id ), $url );
	}
	return true;
}

/**
 * Crea o vincula la cuenta de WordPress del socio y su ficha del Directorio en borrador.
 *
 * @return array{user:WP_User,nueva:bool}|WP_Error
 */
function rps_asegurar_usuario( $socio ) {
	$user  = $socio->user_id ? get_user_by( 'id', $socio->user_id ) : false;
	$nueva = false;

	if ( ! $user ) {
		$user = get_user_by( 'email', $socio->email );
	}
	if ( ! $user && $socio->email_alt ) {
		$user = get_user_by( 'email', $socio->email_alt );
	}

	if ( ! $user ) {
		$login = sanitize_user( strtolower( strstr( $socio->email, '@', true ) ), true );
		$base  = $login ?: 'socio';
		$i     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . $i++;
		}
		$partes = preg_split( '/\s+/', trim( $socio->nombre ), 2 );

		// El plugin del directorio pasa todo registro a "Profesional Pendiente" y avisa al administrador.
		// Aquí la admisión ya la decidió la Comisión, así que se omite ese paso.
		$hook_dir = has_action( 'user_register', 'repae_change_default_role_on_register' );
		if ( false !== $hook_dir ) {
			remove_action( 'user_register', 'repae_change_default_role_on_register', $hook_dir );
		}
		$uid = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $socio->email,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => $socio->nombre,
				'first_name'   => $partes[0] ?? '',
				'last_name'    => $partes[1] ?? '',
				'role'         => 'socio_repae',
			)
		);
		if ( false !== $hook_dir ) {
			add_action( 'user_register', 'repae_change_default_role_on_register', $hook_dir, 1 );
		}
		if ( is_wp_error( $uid ) ) {
			return $uid;
		}
		$user  = get_user_by( 'id', $uid );
		$nueva = true;
	} elseif ( ! array_intersect( array( 'administrator', 'editor', 'profesional_aprobado', 'secretaria_repae', 'comision_repae' ), (array) $user->roles ) ) {
		$user->add_role( 'socio_repae' );
	}

	if ( (int) $socio->user_id !== (int) $user->ID ) {
		rps_actualizar( $socio->id, array( 'user_id' => $user->ID ) );
	}

	rps_asegurar_ficha_directorio( $user );

	return array( 'user' => $user, 'nueva' => $nueva );
}

/**
 * Crea la ficha "profesional" en borrador si no existe (la publica el socio al completarla).
 */
function rps_asegurar_ficha_directorio( $user ) {
	if ( ! post_type_exists( 'profesional' ) ) {
		return 0;
	}
	if ( function_exists( 'repae_get_profesional_post_for_user' ) ) {
		$existente = repae_get_profesional_post_for_user( $user->ID );
		if ( $existente ) {
			return (int) $existente->ID;
		}
	}
	$id = wp_insert_post(
		array(
			'post_type'   => 'profesional',
			'post_title'  => $user->display_name,
			'post_status' => 'draft',
			'post_author' => $user->ID,
		)
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
}

/**
 * Enlace para que el socio elija su contraseña.
 */
function rps_url_definir_clave( $user ) {
	$key = get_password_reset_key( $user );
	if ( is_wp_error( $key ) ) {
		return wp_lostpassword_url();
	}
	return network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user->user_login ), 'login' );
}

/**
 * El enlace para elegir contraseña dura 3 días (WordPress usa 1 por defecto).
 */
add_filter(
	'password_reset_expiration',
	function () {
		return 3 * DAY_IN_SECONDS;
	}
);
