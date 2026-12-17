<?php
/**
 * Formulario de inscripción [repae_inscripcion] y verificación del correo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'repae_inscripcion', 'rps_shortcode_inscripcion' );

function rps_campos_inscripcion() {
	return array(
		'nombre'          => array( 'Nombre y apellido', 'text', true ),
		'cedula'          => array( 'Cédula de identidad', 'text', true ),
		'ruc'             => array( 'RUC', 'text', true ),
		'email'           => array( 'Correo electrónico', 'email', true ),
		'celular'         => array( 'Celular (con código de país)', 'tel', true ),
		'pais'            => array( 'País de residencia', 'text', true ),
		'institucion'     => array( 'Institución donde trabajás', 'text', false ),
		'formacion'       => array( 'Formación profesional', 'text', false ),
		'especializacion' => array( 'Áreas de especialización', 'text', false ),
	);
}

/**
 * Valida y normaliza el RUC. En Paraguay: número, guion y dígito verificador.
 */
function rps_normalizar_ruc( $ruc, $pais ) {
	$ruc = strtoupper( preg_replace( '/[\s.]/', '', (string) $ruc ) );
	if ( rps_es_paraguay( $pais ) ) {
		if ( preg_match( '/^(\d{3,9})-?(\d)$/', $ruc, $m ) && rps_dv_ruc( $m[1] ) === (int) $m[2] ) {
			return $m[1] . '-' . $m[2];
		}
		return false;
	}
	return '' !== $ruc ? $ruc : false;
}

/**
 * Dígito verificador del RUC paraguayo (módulo 11, pesos de 2 a 11 de derecha a izquierda).
 */
function rps_dv_ruc( $base ) {
	$total = 0;
	$peso  = 2;
	foreach ( array_reverse( str_split( (string) $base ) ) as $d ) {
		$total += (int) $d * $peso;
		$peso   = 11 === $peso ? 2 : $peso + 1;
	}
	$resto = $total % 11;
	return $resto > 1 ? 11 - $resto : 0;
}

function rps_es_paraguay( $pais ) {
	$p = remove_accents( strtolower( trim( (string) $pais ) ) );
	return in_array( $p, array( 'paraguay', 'py', 'pry' ), true );
}

function rps_shortcode_inscripcion() {
	wp_enqueue_style( 'repae-socios' );

	$estado = sanitize_key( $_GET['rps'] ?? '' );
	$avisos = array(
		'enviada'     => array( 'ok', 'Te enviamos un correo para confirmar tu dirección. Tu solicitud llega a la Comisión Directiva cuando lo confirmes. Revisá también la carpeta de spam.' ),
		'verificada'  => array( 'ok', 'Correo confirmado. Tu solicitud quedó registrada y la Comisión Directiva la tratará en su próxima sesión. Te avisaremos la decisión por correo.' ),
		'vencido'     => array( 'error', 'El enlace de confirmación venció o ya se usó. Si todavía no recibiste respuesta, completá de nuevo el formulario.' ),
		'existe'      => array( 'aviso', 'Ya tenemos una solicitud con estos datos esperando la decisión de la Comisión. Si necesitás corregir algo, escribí a ' . rps_ajuste( 'correo_secretaria' ) . '.' ),
		'socio'       => array( 'aviso', 'Ya sos socia o socio de la REPAE. Para actualizar tus datos entrá a Mi cuenta.' ),
	);
	$html = '';
	if ( isset( $avisos[ $estado ] ) ) {
		$html .= '<div class="rps-aviso rps-' . esc_attr( $avisos[ $estado ][0] ) . '" role="status">' . esc_html( $avisos[ $estado ][1] );
		if ( 'socio' === $estado ) {
			$html .= ' <a href="' . esc_url( rps_url_pagina( 'mi_cuenta', '/mi-cuenta/' ) ) . '">Ir a Mi cuenta</a>.';
		}
		$html .= '</div>';
		if ( in_array( $estado, array( 'enviada', 'verificada' ), true ) ) {
			return $html;
		}
	}

	$errores = $GLOBALS['rps_errores'] ?? array();
	$previo  = $GLOBALS['rps_previo'] ?? array();
	if ( $errores ) {
		$html .= '<div class="rps-aviso rps-error" role="alert"><p>Revisá estos puntos:</p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $errores ) ) . '</li></ul></div>';
	}

	$val = function ( $k ) use ( $previo ) {
		return esc_attr( $previo[ $k ] ?? '' );
	};

	$html .= '<form class="rps-form" method="post" action="' . esc_url( get_permalink() ) . '#rps-form" id="rps-form" novalidate>';
	$html .= wp_nonce_field( 'rps_inscripcion', 'rps_nonce', true, false );
	$html .= '<input type="hidden" name="rps_accion" value="inscripcion">';
	$html .= '<input type="hidden" name="rps_t" value="' . esc_attr( time() . '.' . wp_hash( 'rps' . time() ) ) . '">';
	$html .= '<div class="rps-oculto" aria-hidden="true"><label>No completar <input type="text" name="rps_web" tabindex="-1" autocomplete="off"></label></div>';

	$html .= '<fieldset><legend>Tus datos</legend>';
	foreach ( rps_campos_inscripcion() as $k => $c ) {
		$req   = $c[2] ? ' required' : '';
		$marca = $c[2] ? ' <span class="rps-req" aria-hidden="true">*</span>' : '';
		$ayuda = '';
		if ( 'ruc' === $k ) {
			$ayuda = '<small>Con el dígito verificador, por ejemplo 1234567-9. Si vivís fuera de Paraguay, tu identificación tributaria.</small>';
		}
		$extra = 'pais' === $k && '' === $val( 'pais' ) ? ' value="Paraguay"' : ' value="' . $val( $k ) . '"';
		$html .= sprintf(
			'<p><label for="rps_%1$s">%2$s%3$s</label><input type="%4$s" id="rps_%1$s" name="%1$s"%5$s%6$s>%7$s</p>',
			esc_attr( $k ),
			esc_html( $c[0] ),
			$marca,
			esc_attr( $c[1] ),
			$extra,
			$req,
			$ayuda
		);
	}
	$html .= '</fieldset>';

	$html .= '<fieldset><legend>Tu vínculo con la evaluación <span class="rps-req" aria-hidden="true">*</span></legend>';
	$sel   = (array) ( $previo['vinculo'] ?? array() );
	foreach ( rps_opciones_vinculo() as $k => $l ) {
		$html .= '<label class="rps-check"><input type="checkbox" name="vinculo[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $sel, true ), true, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	$html .= '</fieldset>';

	$html .= '<fieldset><legend>Me interesa participar en</legend>';
	$sel   = (array) ( $previo['intereses'] ?? array() );
	foreach ( rps_opciones_intereses() as $k => $l ) {
		$html .= '<label class="rps-check"><input type="checkbox" name="intereses[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $sel, true ), true, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	$html .= '</fieldset>';

	$html .= '<p><label for="rps_motivacion">¿Por qué querés ser parte de la REPAE? <span class="rps-req" aria-hidden="true">*</span></label><textarea id="rps_motivacion" name="motivacion" rows="4" maxlength="2000" required>' . esc_textarea( $previo['motivacion'] ?? '' ) . '</textarea></p>';

	$aviso  = rps_url_pagina( 'aviso', '/aviso-de-datos/' );
	$codigo = rps_url_pagina( 'codigo', '/codigo-de-conducta/' );
	$html  .= '<fieldset><legend>Consentimientos</legend>';
	$html  .= '<label class="rps-check"><input type="checkbox" name="acepta" value="1"' . checked( ! empty( $previo['acepta'] ), true, false ) . ' required> Leí y acepto el <a href="' . esc_url( $aviso ) . '" target="_blank" rel="noopener">Aviso de tratamiento de datos personales</a> y el <a href="' . esc_url( $codigo ) . '" target="_blank" rel="noopener">Código de conducta</a> de la REPAE. <span class="rps-req" aria-hidden="true">*</span></label>';
	$html  .= '<label class="rps-check"><input type="checkbox" name="autoriza_directorio" value="1"' . checked( ! empty( $previo['autoriza_directorio'] ) || empty( $previo ), true, false ) . '> Autorizo publicar mi ficha profesional en el Directorio de la REPAE mientras sea socio activo.</label>';
	$html  .= '<label class="rps-check"><input type="checkbox" name="acepta_comunicaciones" value="1"' . checked( ! empty( $previo['acepta_comunicaciones'] ) || empty( $previo ), true, false ) . '> Quiero recibir comunicaciones informativas sobre evaluación y actividades de la red.</label>';
	$html  .= '</fieldset>';

	$html .= '<p><button type="submit" class="rps-boton">Enviar solicitud</button></p>';
	$html .= '<p class="rps-nota"><span class="rps-req">*</span> Obligatorio.</p>';
	$html .= '</form>';
	return $html;
}

/**
 * Procesa el envío del formulario (antes de mostrar la página).
 */
add_action( 'template_redirect', 'rps_procesar_inscripcion' );

function rps_procesar_inscripcion() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'inscripcion' !== ( $_POST['rps_accion'] ?? '' ) ) {
		return;
	}
	$volver = get_permalink() ?: rps_url_pagina( 'inscripcion', '/asociarte/' );

	if ( ! wp_verify_nonce( $_POST['rps_nonce'] ?? '', 'rps_inscripcion' ) ) {
		$GLOBALS['rps_errores'] = array( 'La página estuvo abierta demasiado tiempo. Volvé a enviar el formulario.' );
		$GLOBALS['rps_previo']  = wp_unslash( $_POST );
		return;
	}

	// Antispam: campo trampa, tiempo mínimo de llenado y límite por dirección IP.
	$t = explode( '.', (string) ( $_POST['rps_t'] ?? '' ) );
	if ( ! empty( $_POST['rps_web'] ) || count( $t ) !== 2 || ! hash_equals( wp_hash( 'rps' . $t[0] ), $t[1] ) || ( time() - (int) $t[0] ) < 5 ) {
		wp_safe_redirect( add_query_arg( 'rps', 'enviada', $volver ) );
		exit;
	}
	$ip    = preg_replace( '/[^0-9a-f:.]/i', '', $_SERVER['REMOTE_ADDR'] ?? '' );
	$clave = 'rps_ip_' . md5( $ip );
	$n     = (int) get_transient( $clave );
	if ( $n >= 5 ) {
		$GLOBALS['rps_errores'] = array( 'Recibimos varias solicitudes desde tu conexión. Probá de nuevo en una hora.' );
		return;
	}

	$in = wp_unslash( $_POST );
	$d  = array();
	foreach ( array_keys( rps_campos_inscripcion() ) as $k ) {
		$d[ $k ] = sanitize_text_field( $in[ $k ] ?? '' );
	}
	$d['email']      = sanitize_email( $d['email'] );
	$d['motivacion'] = sanitize_textarea_field( $in['motivacion'] ?? '' );
	$d['vinculo']    = array_values( array_intersect( (array) ( $in['vinculo'] ?? array() ), array_keys( rps_opciones_vinculo() ) ) );
	$d['intereses']  = array_values( array_intersect( (array) ( $in['intereses'] ?? array() ), array_keys( rps_opciones_intereses() ) ) );

	$errores = array();
	foreach ( rps_campos_inscripcion() as $k => $c ) {
		if ( $c[2] && '' === $d[ $k ] ) {
			$errores[] = 'Completá: ' . $c[0] . '.';
		}
	}
	if ( $d['email'] && ! is_email( $d['email'] ) ) {
		$errores[] = 'El correo electrónico no es válido.';
	}
	$d['cedula'] = preg_replace( '/[^0-9A-Za-z]/', '', $d['cedula'] );
	if ( $d['ruc'] ) {
		$ruc = rps_normalizar_ruc( $d['ruc'], $d['pais'] );
		if ( false === $ruc ) {
			$errores[] = 'Revisá el RUC: debe ser el número con su dígito verificador, por ejemplo 1234567-9.';
		} else {
			$d['ruc'] = $ruc;
		}
	}
	if ( ! $d['vinculo'] ) {
		$errores[] = 'Marcá al menos una opción sobre tu vínculo con la evaluación.';
	}
	if ( empty( $in['acepta'] ) ) {
		$errores[] = 'Para asociarte tenés que aceptar el aviso de datos y el código de conducta.';
	}

	if ( $errores ) {
		$GLOBALS['rps_errores'] = $errores;
		$GLOBALS['rps_previo']  = array_merge( $in, $d );
		return;
	}

	set_transient( $clave, $n + 1, HOUR_IN_SECONDS );

	$existente = rps_buscar_duplicado( $d['email'], $d['cedula'], $d['ruc'] );
	if ( $existente && in_array( $existente->estado, array( 'activo', 'por_renovar', 'admitido' ), true ) ) {
		wp_safe_redirect( add_query_arg( 'rps', 'socio', $volver ) );
		exit;
	}
	if ( $existente && 'postulante' === $existente->estado && $existente->email_verificado_at ) {
		wp_safe_redirect( add_query_arg( 'rps', 'existe', $volver ) );
		exit;
	}

	$ahora = rps_ahora();
	$fila  = array(
		'estado'                => 'postulante',
		'nombre'                => $d['nombre'],
		'cedula'                => $d['cedula'],
		'ruc'                   => $d['ruc'],
		'email'                 => $d['email'],
		'celular'               => $d['celular'],
		'pais'                  => $d['pais'],
		'institucion'           => $d['institucion'],
		'formacion'             => $d['formacion'],
		'especializacion'       => $d['especializacion'],
		'vinculo'               => wp_json_encode( $d['vinculo'] ),
		'intereses'             => wp_json_encode( $d['intereses'] ),
		'motivacion'            => $d['motivacion'],
		'autoriza_directorio'   => empty( $in['autoriza_directorio'] ) ? 0 : 1,
		'acepta_comunicaciones' => empty( $in['acepta_comunicaciones'] ) ? 0 : 1,
		'acepta_aviso_at'       => $ahora,
		'acepta_codigo_at'      => $ahora,
		'email_verificado_at'   => null,
		'token'                 => wp_generate_password( 40, false, false ),
		'token_expira'          => gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 7 * DAY_IN_SECONDS ),
		'fecha_solicitud'       => $ahora,
		'origen'                => 'formulario',
	);

	if ( $existente ) {
		// Exsocio (inactivo, baja o rechazado) o solicitud sin confirmar: se reutiliza el registro.
		$fila['es_reactivacion'] = in_array( $existente->estado, array( 'inactivo', 'baja' ), true ) ? 1 : (int) $existente->es_reactivacion;
		rps_actualizar( $existente->id, $fila );
		$id = (int) $existente->id;
		rps_registrar( $id, 'solicitud', $fila['es_reactivacion'] ? 'Solicitud de reactivación (estado anterior: ' . $existente->estado . ')' : 'Solicitud enviada de nuevo' );
	} else {
		$id = rps_insertar( $fila );
		rps_registrar( $id, 'solicitud', 'Solicitud enviada desde el formulario' );
	}

	rps_correo_verificacion( rps_obtener( $id ) );
	wp_safe_redirect( add_query_arg( 'rps', 'enviada', $volver ) );
	exit;
}

/**
 * Enlace de confirmación del correo: /?rps_verificar=TOKEN
 */
add_action(
	'template_redirect',
	function () {
		if ( empty( $_GET['rps_verificar'] ) ) {
			return;
		}
		$token  = sanitize_text_field( wp_unslash( $_GET['rps_verificar'] ) );
		$socio  = rps_obtener_por_token( $token );
		$volver = rps_url_pagina( 'inscripcion', '/asociarte/' );

		if ( ! $socio || 'postulante' !== $socio->estado || strtotime( $socio->token_expira ) < current_time( 'timestamp' ) ) {
			wp_safe_redirect( add_query_arg( 'rps', 'vencido', $volver ) );
			exit;
		}
		rps_actualizar(
			$socio->id,
			array(
				'email_verificado_at' => rps_ahora(),
				'token'               => null,
				'token_expira'        => null,
			)
		);
		rps_registrar( $socio->id, 'verificacion', 'Correo confirmado' );
		$socio = rps_obtener( $socio->id );
		rps_correo_acuse( $socio );
		rps_correo_aviso_secretaria( $socio );
		wp_safe_redirect( add_query_arg( 'rps', 'verificada', $volver ) );
		exit;
	},
	1
);
