<?php
/**
 * Mi cuenta [repae_mi_cuenta]: estado de la membresía y actualización de datos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'repae_mi_cuenta', 'rps_shortcode_mi_cuenta' );

function rps_campos_editables() {
	return array(
		'celular'         => 'Celular',
		'email_alt'       => 'Correo alternativo',
		'pais'            => 'País de residencia',
		'institucion'     => 'Institución',
		'formacion'       => 'Formación profesional',
		'especializacion' => 'Áreas de especialización',
	);
}

function rps_shortcode_mi_cuenta() {
	wp_enqueue_style( 'repae-socios' );

	if ( ! is_user_logged_in() ) {
		return '<div class="rps-aviso rps-aviso">Para ver tu cuenta, <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">iniciá sesión</a>. Si sos socio y nunca entraste, usá "¿Olvidaste tu contraseña?" con el correo que registraste en la REPAE.</div>';
	}

	$socio = rps_obtener_por_usuario( get_current_user_id() );
	if ( ! $socio ) {
		return '<div class="rps-aviso rps-aviso">Tu usuario no está vinculado a una membresía. Si sos socio, escribí a ' . esc_html( rps_ajuste( 'correo_secretaria' ) ) . '. Si querés asociarte, completá la <a href="' . esc_url( rps_url_pagina( 'inscripcion', '/asociarte/' ) ) . '">solicitud</a>.</div>';
	}

	$html   = '';
	$avisos = array(
		'guardado'       => array( 'ok', 'Tus datos se guardaron.' ),
		'comprobante'    => array( 'ok', 'Recibimos tu comprobante. Tesorería lo revisa y te llega la constancia por correo.' ),
		'excepcion'      => array( 'ok', 'Enviamos tu pedido a la Comisión Directiva. Te responden por correo.' ),
		'error_archivo'  => array( 'error', 'No se pudo recibir el archivo. Probá de nuevo.' ),
		'error_tamano'   => array( 'error', 'El archivo supera el tamaño máximo de ' . (int) rps_ajuste( 'comprobante_mb' ) . ' MB.' ),
		'error_tipo'     => array( 'error', 'El comprobante tiene que ser una imagen (JPG, PNG o WEBP) o un PDF.' ),
		'error_datos'    => array( 'error', 'Revisá la fecha y el monto del pago.' ),
		'sesion'         => array( 'error', 'La sesión del formulario venció. Probá de nuevo.' ),
	);
	$clave = sanitize_key( $_GET['rps'] ?? '' );
	if ( isset( $avisos[ $clave ] ) ) {
		$html .= '<div class="rps-aviso rps-' . esc_attr( $avisos[ $clave ][0] ) . '" role="status">' . esc_html( $avisos[ $clave ][1] ) . '</div>';
	}

	$html .= '<div class="rps-bloque"><h3>Tu membresía</h3><table class="rps-tabla">';
	$html .= '<tr><th>Nombre</th><td>' . esc_html( $socio->nombre ) . '</td></tr>';
	if ( $socio->numero ) {
		$html .= '<tr><th>Número de socio</th><td>' . (int) $socio->numero . '</td></tr>';
	}
	$html .= '<tr><th>Estado</th><td><span class="rps-estado rps-estado-' . esc_attr( $socio->estado ) . '">' . esc_html( rps_estado_nombre( $socio->estado ) ) . '</span></td></tr>';
	if ( $socio->anio_ingreso ) {
		$html .= '<tr><th>Socio desde</th><td>' . (int) $socio->anio_ingreso . '</td></tr>';
	}
	$html .= '<tr><th>Correo</th><td>' . esc_html( $socio->email ) . '</td></tr>';
	$html .= '</table>';

	$html .= '<p><a class="rps-boton" href="' . esc_url( rps_url_pagina( 'mi_perfil', '/mi-perfil/' ) ) . '">Editar mi perfil en el Directorio</a>';
	if ( in_array( $socio->estado, array( 'activo', 'por_renovar' ), true ) && $socio->numero ) {
		$html .= ' <a class="rps-boton rps-boton-sec" target="_blank" href="' . esc_url( add_query_arg( 'rps_constancia', 1, home_url( '/' ) ) ) . '">Constancia de membresía</a>';
	}
	if ( (int) rps_ajuste( 'pagina_comunicados' ) ) {
		$html .= ' <a class="rps-boton rps-boton-sec" href="' . esc_url( rps_url_pagina( 'comunicados', '/comunicados/' ) ) . '">Comunicados de la red</a>';
	}
	$html .= '</p>';
	if ( in_array( $socio->estado, array( 'activo', 'por_renovar' ), true ) && ! rps_ficha_visible( get_current_user_id() ) ) {
		$html .= '<p class="rps-nota">Tu ficha no se muestra en el Directorio porque no autorizaste su publicación (casilla más abajo).</p>';
	}
	$html .= '</div>';
	if ( in_array( $socio->estado, array( 'admitido', 'activo', 'por_renovar', 'inactivo' ), true ) ) {
		$html .= rps_html_pagos_socio( $socio );
	}

	$html .= '<form class="rps-form rps-bloque" method="post"><h3>Tus datos</h3>';
	$html .= wp_nonce_field( 'rps_mi_cuenta', 'rps_nonce', true, false ) . '<input type="hidden" name="rps_accion" value="mi_cuenta">';
	foreach ( rps_campos_editables() as $k => $l ) {
		$html .= sprintf( '<p><label for="rps_%1$s">%2$s</label><input type="%4$s" id="rps_%1$s" name="%1$s" value="%3$s"></p>', esc_attr( $k ), esc_html( $l ), esc_attr( (string) $socio->$k ), 'email_alt' === $k ? 'email' : 'text' );
	}
	$sel   = json_decode( (string) $socio->intereses, true );
	$sel   = is_array( $sel ) ? $sel : array();
	$html .= '<fieldset><legend>Me interesa participar en</legend>';
	foreach ( rps_opciones_intereses() as $k => $l ) {
		$html .= '<label class="rps-check"><input type="checkbox" name="intereses[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $sel, true ), true, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	$html .= '</fieldset><fieldset><legend>Consentimientos</legend>';
	$html .= '<label class="rps-check"><input type="checkbox" name="autoriza_directorio" value="1"' . checked( (int) $socio->autoriza_directorio, 1, false ) . '> Autorizo publicar mi ficha en el Directorio mientras sea socio activo.</label>';
	$html .= '<label class="rps-check"><input type="checkbox" name="acepta_comunicaciones" value="1"' . checked( (int) $socio->acepta_comunicaciones, 1, false ) . '> Quiero recibir comunicaciones informativas de la red.</label>';
	$html .= '</fieldset><p><button type="submit" class="rps-boton">Guardar</button></p>';
	$html .= '<p class="rps-nota">¿Algo no funciona o tenés dudas? Escribí a <a href="mailto:' . esc_attr( rps_ajuste( 'correo_responder' ) ) . '">' . esc_html( rps_ajuste( 'correo_responder' ) ) . '</a>. Para cambiar tu nombre, cédula, RUC o correo principal, escribí a ' . esc_html( rps_ajuste( 'correo_secretaria' ) ) . '. Ver el <a href="' . esc_url( rps_url_pagina( 'aviso', '/aviso-de-datos/' ) ) . '">aviso de tratamiento de datos</a>.</p>';
	$html .= '</form>';
	return $html;
}

add_action(
	'template_redirect',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'mi_cuenta' !== ( $_POST['rps_accion'] ?? '' ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! wp_verify_nonce( $_POST['rps_nonce'] ?? '', 'rps_mi_cuenta' ) ) {
			wp_die( 'La sesión del formulario venció. Volvé atrás y recargá la página.' );
		}
		$socio = rps_obtener_por_usuario( get_current_user_id() );
		if ( ! $socio ) {
			return;
		}
		$in    = wp_unslash( $_POST );
		$datos = array();
		foreach ( array_keys( rps_campos_editables() ) as $k ) {
			$datos[ $k ] = 'email_alt' === $k ? sanitize_email( $in[ $k ] ?? '' ) : sanitize_text_field( $in[ $k ] ?? '' );
		}
		$datos['intereses']             = wp_json_encode( array_values( array_intersect( (array) ( $in['intereses'] ?? array() ), array_keys( rps_opciones_intereses() ) ) ) );
		$datos['autoriza_directorio']   = empty( $in['autoriza_directorio'] ) ? 0 : 1;
		$datos['acepta_comunicaciones'] = empty( $in['acepta_comunicaciones'] ) ? 0 : 1;

		$cambios = array();
		foreach ( $datos as $k => $v ) {
			if ( (string) $socio->$k !== (string) $v ) {
				$cambios[] = $k;
			}
		}
		if ( $cambios ) {
			rps_actualizar( $socio->id, $datos );
			rps_registrar( $socio->id, 'actualizacion', 'El socio actualizó: ' . implode( ', ', $cambios ) );
		}
		wp_safe_redirect( add_query_arg( 'rps', 'guardado', get_permalink() ) );
		exit;
	}
);
