<?php
/**
 * Ajustes editables: correos de los roles, datos bancarios, cuotas y páginas.
 * Las reglas del Reglamento viven aquí, no en el código.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function rps_ajustes_defecto() {
	return array(
		'correo_secretaria'      => 'secretaria@repae.org.py',
		'correo_tesoreria'       => 'tesoreria@repae.org.py',
		'correo_responder'       => 'comision.directiva@repae.org.py',
		'banco_nombre'           => 'Banco Itaú Paraguay S.A.',
		'banco_titular'          => 'Sonia Elizabeth Garrido de Orzuza (Tesorera)',
		'banco_documento'        => '1.400.147',
		'banco_cuenta'           => '720018226',
		'banco_swift'            => 'UBBRPYPX',
		'banco_nota'             => 'La REPAE todavía no tiene cuenta propia: los fondos los administra la Tesorera.',
		'cuota_anual'            => 300000,
		'cuota_temprana'         => 250000,
		'cuota_temprana_hasta'   => '02-28',
		'cuota_segundo_semestre' => 150000,
		'cuotas_maximas'         => 3,
		'aviso_anual'            => '01-05',
		'recordatorios'          => '02-20, 05-15, 06-15',
		'fecha_corte'            => '06-30',
		'comprobante_mb'         => 5,
		'envios_diarios'         => 250,
		'envios_lote'            => 20,
		'lista_comision'         => '',
		'avisos_secretaria_copia' => '',
		'lista_direccion'        => '',
		'lista_moderadores'      => '',
		'imap_servidor'          => 'imap.zoho.com',
		'imap_puerto'            => 993,
		'imap_usuario'           => '',
		'imap_carpeta'           => 'INBOX',
		'pagina_comunicados'     => 0,
		'pagina_inscripcion'     => 0,
		'pagina_mi_cuenta'       => 0,
		'pagina_aviso'           => 0,
		'pagina_codigo'          => 0,
		'pagina_mi_perfil'       => 0,
	);
}

function rps_ajustes_por_defecto() {
	$actual = get_option( 'rps_ajustes', array() );
	update_option( 'rps_ajustes', array_merge( rps_ajustes_defecto(), is_array( $actual ) ? $actual : array() ) );
}

function rps_mmdd_valido( $v ) {
	return (bool) preg_match( '/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', (string) $v );
}

function rps_ajuste( $clave ) {
	$a = get_option( 'rps_ajustes', array() );
	$d = rps_ajustes_defecto();
	return $a[ $clave ] ?? ( $d[ $clave ] ?? '' );
}

function rps_url_pagina( $clave, $respaldo = '/' ) {
	$id = (int) rps_ajuste( 'pagina_' . $clave );
	if ( $id && get_post_status( $id ) === 'publish' ) {
		return get_permalink( $id );
	}
	return home_url( $respaldo );
}

function rps_guaranies( $monto ) {
	return number_format( (float) $monto, 0, ',', '.' ) . ' Gs.';
}

/**
 * "02-28" -> "28 de febrero" (sin conversiones de zona horaria).
 */
function rps_dia_mes( $mmdd ) {
	$meses = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
	list( $m, $d ) = array_map( 'intval', explode( '-', $mmdd ) );
	return $d . ' de ' . ( $meses[ $m ] ?? '' );
}

/**
 * Cuota que corresponde pagar a una persona en una fecha dada.
 * - Socio nuevo que ingresa entre julio y diciembre: cuota del segundo semestre, pago único.
 * - Hasta la fecha del descuento: cuota con descuento.
 * - Después: anualidad completa, en hasta N pagos.
 * Los exsocios que se reactivan pagan como cualquier socio (resuelto el 5/10/2026).
 *
 * @return array{monto:int, detalle:string}
 */
function rps_cuota_aplicable( $es_reactivacion = false, $fecha = null ) {
	$ts    = $fecha ? strtotime( $fecha ) : current_time( 'timestamp' );
	$mes   = (int) gmdate( 'n', $ts );
	$anio  = (int) gmdate( 'Y', $ts );
	$hasta = strtotime( $anio . '-' . rps_ajuste( 'cuota_temprana_hasta' ) . ' 23:59:59' );

	if ( ! $es_reactivacion && $mes >= 7 ) {
		$m = (int) rps_ajuste( 'cuota_segundo_semestre' );
		return array(
			'monto'   => $m,
			'detalle' => sprintf( 'Cuota de ingreso del segundo semestre %d: %s en un solo pago. Cubre tu membresía hasta el 31 de diciembre.', $anio, rps_guaranies( $m ) ),
		);
	}
	if ( $ts <= $hasta ) {
		$m = (int) rps_ajuste( 'cuota_temprana' );
		return array(
			'monto'   => $m,
			'detalle' => sprintf( 'Cuota anual %d con descuento por pago temprano: %s si pagás hasta el %s.', $anio, rps_guaranies( $m ), rps_dia_mes( rps_ajuste( 'cuota_temprana_hasta' ) ) ),
		);
	}
	$m = (int) rps_ajuste( 'cuota_anual' );
	$n = max( 1, (int) rps_ajuste( 'cuotas_maximas' ) );
	$detalle = sprintf( 'Cuota anual %d: %s', $anio, rps_guaranies( $m ) );
	if ( $n > 1 ) {
		$detalle .= sprintf( ', en un pago o hasta %d pagos de %s.', $n, rps_guaranies( $m / $n ) );
	} else {
		$detalle .= '.';
	}
	return array( 'monto' => $m, 'detalle' => str_replace( 'Gs..', 'Gs.', $detalle ) );
}

/**
 * Datos bancarios en HTML (web y correos).
 */
function rps_datos_bancarios_html() {
	$filas = array(
		'Banco'                => rps_ajuste( 'banco_nombre' ),
		'Titular'              => rps_ajuste( 'banco_titular' ),
		'Cédula de la titular' => rps_ajuste( 'banco_documento' ),
		'Número de cuenta'     => rps_ajuste( 'banco_cuenta' ),
		'Código SWIFT'         => rps_ajuste( 'banco_swift' ),
	);
	$html = '<table class="rps-tabla" style="border-collapse:collapse">';
	foreach ( $filas as $k => $v ) {
		if ( '' === trim( (string) $v ) ) {
			continue;
		}
		$html .= '<tr><th style="text-align:left;padding:4px 12px 4px 0">' . esc_html( $k ) . '</th><td style="padding:4px 0">' . esc_html( $v ) . '</td></tr>';
	}
	$html .= '</table>';
	$nota  = rps_ajuste( 'banco_nota' );
	if ( $nota ) {
		$html .= '<p style="font-size:90%">' . esc_html( $nota ) . '</p>';
	}
	return $html;
}

add_shortcode(
	'repae_datos_bancarios',
	function () {
		wp_enqueue_style( 'repae-socios' );
		return '<div class="rps-bloque">' . rps_datos_bancarios_html() . '</div>';
	}
);

add_shortcode(
	'repae_cuotas',
	function () {
		wp_enqueue_style( 'repae-socios' );
		$n     = max( 1, (int) rps_ajuste( 'cuotas_maximas' ) );
		$items = array(
			sprintf( 'Hasta el %s: <strong>%s</strong> (descuento por pago temprano).', esc_html( rps_dia_mes( rps_ajuste( 'cuota_temprana_hasta' ) ) ), esc_html( rps_guaranies( rps_ajuste( 'cuota_temprana' ) ) ) ),
			sprintf( 'Después: <strong>%s</strong>%s.', esc_html( rps_guaranies( rps_ajuste( 'cuota_anual' ) ) ), $n > 1 ? esc_html( sprintf( ', en un pago o hasta %d pagos de %s', $n, rps_guaranies( rps_ajuste( 'cuota_anual' ) / $n ) ) ) : '' ),
			sprintf( 'Socios nuevos que ingresan entre julio y diciembre: <strong>%s</strong> en un solo pago, hasta fin de año.', esc_html( rps_guaranies( rps_ajuste( 'cuota_segundo_semestre' ) ) ) ),
		);
		return str_replace( 'Gs..', 'Gs.', '<ul class="rps-cuotas"><li>' . implode( '</li><li>', $items ) . '</li></ul>' );
	}
);

/**
 * Pantalla de ajustes (menú Socios > Ajustes).
 */
function rps_pantalla_ajustes() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sin permiso.' );
	}
	$campos_texto = array(
		'correo_secretaria'    => 'Correo de Secretaría (recibe solicitudes)',
		'correo_tesoreria'     => 'Correo de Tesorería',
		'correo_responder'     => 'Correo para respuestas (Responder a)',
		'banco_nombre'         => 'Banco',
		'banco_titular'        => 'Titular de la cuenta',
		'banco_documento'      => 'Cédula de la titular',
		'banco_cuenta'         => 'Número de cuenta',
		'banco_swift'          => 'Código SWIFT',
		'banco_nota'           => 'Nota sobre la cuenta',
		'cuota_temprana_hasta' => 'Fin del descuento (MM-DD)',
		'aviso_anual'          => 'Aviso de la cuota anual a los socios (MM-DD; el 1 de enero es feriado)',
		'recordatorios'        => 'Recordatorios de pago (MM-DD separados por coma)',
		'fecha_corte'          => 'Corte: quien no completó el pago pasa a inactivo (MM-DD)',
	);
	$campos_numero = array(
		'cuota_anual'            => 'Cuota anual (Gs.)',
		'cuota_temprana'         => 'Cuota con descuento (Gs.)',
		'cuota_segundo_semestre' => 'Cuota de ingreso del segundo semestre (Gs.)',
		'cuotas_maximas'         => 'Cantidad máxima de pagos de la anualidad',
		'comprobante_mb'         => 'Tamaño máximo del comprobante (MB)',
		'envios_diarios'         => 'Comunicados por día (Brevo gratuito: 300 en total, contando los correos automáticos)',
		'envios_lote'            => 'Correos por tanda de la cola',
	);
	$paginas = array(
		'pagina_inscripcion' => 'Página de inscripción',
		'pagina_mi_cuenta'   => 'Página Mi cuenta',
		'pagina_aviso'       => 'Aviso de tratamiento de datos',
		'pagina_codigo'      => 'Código de conducta',
		'pagina_mi_perfil'   => 'Mi perfil del Directorio',
		'pagina_comunicados' => 'Archivo de comunicados',
	);

	if ( isset( $_POST['rps_guardar_ajustes'] ) ) {
		check_admin_referer( 'rps_ajustes' );
		$nuevo = get_option( 'rps_ajustes', array() );
		foreach ( $campos_texto as $k => $l ) {
			$v           = wp_unslash( $_POST[ $k ] ?? '' );
			$nuevo[ $k ] = str_starts_with( $k, 'correo_' ) ? sanitize_email( $v ) : sanitize_text_field( $v );
		}
		foreach ( $campos_numero as $k => $l ) {
			$nuevo[ $k ] = absint( $_POST[ $k ] ?? 0 );
		}
		foreach ( $paginas as $k => $l ) {
			$nuevo[ $k ] = absint( $_POST[ $k ] ?? 0 );
		}
		foreach ( array( 'cuota_temprana_hasta' => '02-28', 'aviso_anual' => '01-05', 'fecha_corte' => '06-30' ) as $k => $def ) {
			if ( ! rps_mmdd_valido( $nuevo[ $k ] ) ) {
				$nuevo[ $k ] = $def;
			}
		}
		$correos                  = preg_split( '/[\s,;]+/', (string) wp_unslash( $_POST['lista_comision'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
		$nuevo['lista_comision']  = implode( ', ', array_unique( array_filter( array_map( 'sanitize_email', $correos ) ) ) );
		$copias                   = preg_split( '/[\s,;]+/', (string) wp_unslash( $_POST['avisos_secretaria_copia'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
		$nuevo['avisos_secretaria_copia'] = implode( ', ', array_unique( array_filter( array_map( 'sanitize_email', $copias ) ) ) );
		$nuevo['lista_direccion']   = sanitize_email( wp_unslash( $_POST['lista_direccion'] ?? '' ) );
		$moderadores                = preg_split( '/[\s,;]+/', (string) wp_unslash( $_POST['lista_moderadores'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
		$nuevo['lista_moderadores'] = implode( ', ', array_unique( array_filter( array_map( 'sanitize_email', $moderadores ) ) ) );
		$nuevo['imap_servidor']     = sanitize_text_field( wp_unslash( $_POST['imap_servidor'] ?? '' ) );
		$nuevo['imap_puerto']       = absint( $_POST['imap_puerto'] ?? 993 ) ?: 993;
		$nuevo['imap_usuario']      = sanitize_email( wp_unslash( $_POST['imap_usuario'] ?? '' ) );
		$nuevo['imap_carpeta']      = sanitize_text_field( wp_unslash( $_POST['imap_carpeta'] ?? '' ) ) ?: 'INBOX';
		if ( ! empty( $_POST['imap_clave'] ) ) {
			update_option( 'rps_imap_clave', (string) wp_unslash( $_POST['imap_clave'] ), false ); // phpcs:ignore -- se guarda tal cual: es una contraseña.
		}
		$recs                   = array_filter( array_map( 'trim', explode( ',', $nuevo['recordatorios'] ) ), 'rps_mmdd_valido' );
		$nuevo['recordatorios'] = implode( ', ', $recs );
		update_option( 'rps_ajustes', $nuevo );
		rps_registrar( null, 'ajustes', 'Ajustes actualizados' );
		echo '<div class="notice notice-success"><p>Ajustes guardados.</p></div>';
	}

	echo '<div class="wrap"><h1>Ajustes de socios</h1><form method="post">';
	wp_nonce_field( 'rps_ajustes' );
	echo '<table class="form-table">';
	foreach ( $campos_texto as $k => $l ) {
		printf( '<tr><th><label for="%1$s">%2$s</label></th><td><input class="regular-text" id="%1$s" name="%1$s" value="%3$s"></td></tr>', esc_attr( $k ), esc_html( $l ), esc_attr( rps_ajuste( $k ) ) );
	}
	foreach ( $campos_numero as $k => $l ) {
		printf( '<tr><th><label for="%1$s">%2$s</label></th><td><input type="number" min="0" id="%1$s" name="%1$s" value="%3$s"></td></tr>', esc_attr( $k ), esc_html( $l ), esc_attr( rps_ajuste( $k ) ) );
	}
	printf( '<tr><th><label for="avisos_secretaria_copia">Copia de los avisos de Secretaría</label></th><td><input class="large-text" id="avisos_secretaria_copia" name="avisos_secretaria_copia" value="%s"><p class="description">Correos que también reciben las solicitudes nuevas, los recordatorios de solicitudes pendientes, los pedidos de facilidades y las fichas nuevas del Directorio. Separados por coma.</p></td></tr>', esc_attr( rps_ajuste( 'avisos_secretaria_copia' ) ) );
	printf( '<tr><th><label for="lista_comision">Lista "Comisión Directiva": correos de sus integrantes</label></th><td><textarea class="large-text" rows="3" id="lista_comision" name="lista_comision">%s</textarea><p class="description">Separados por coma. Se actualiza cuando cambia la Comisión.</p></td></tr>', esc_textarea( rps_ajuste( 'lista_comision' ) ) );
	echo '<tr><th colspan="2"><h2 style="margin:0">Lista de socios moderada</h2><p class="description" style="font-weight:normal">Un socio al día escribe a la dirección de la lista; el correo llega al sitio por un reenvío de cPanel a bin/lista-pipe.php (o, si se completan los datos IMAP, leyendo un buzón cada 5 minutos). Los moderadores aprueban o rechazan y, si se aprueba, el mensaje sale a los socios vigentes. Vacía la dirección para apagarla.</p></th></tr>';
	printf( '<tr><th><label for="lista_direccion">Dirección de la lista</label></th><td><input class="regular-text" id="lista_direccion" name="lista_direccion" value="%s" placeholder="socios@repae.org.py"></td></tr>', esc_attr( rps_ajuste( 'lista_direccion' ) ) );
	printf( '<tr><th><label for="lista_moderadores">Moderadores (reciben cada mensaje para aprobar)</label></th><td><input class="large-text" id="lista_moderadores" name="lista_moderadores" value="%s"><p class="description">Separados por coma. Vacío: Secretaría y sus copias.</p></td></tr>', esc_attr( rps_ajuste( 'lista_moderadores' ) ) );
	printf( '<tr><th><label for="imap_servidor">Servidor IMAP del buzón</label></th><td><input class="regular-text" id="imap_servidor" name="imap_servidor" value="%s"> puerto <input type="number" style="width:80px" name="imap_puerto" value="%d"></td></tr>', esc_attr( rps_ajuste( 'imap_servidor' ) ), (int) rps_ajuste( 'imap_puerto' ) );
	printf( '<tr><th><label for="imap_usuario">Usuario del buzón</label></th><td><input class="regular-text" id="imap_usuario" name="imap_usuario" value="%s"></td></tr>', esc_attr( rps_ajuste( 'imap_usuario' ) ) );
	printf( '<tr><th><label for="imap_clave">Contraseña de aplicación del buzón</label></th><td><input type="password" class="regular-text" id="imap_clave" name="imap_clave" value="" autocomplete="new-password" placeholder="%s"><p class="description">Se genera en Zoho Mail (Seguridad, contraseñas de aplicación). Dejala vacía para conservar la guardada.</p></td></tr>', get_option( 'rps_imap_clave' ) ? 'guardada' : 'sin cargar' );
	printf( '<tr><th><label for="imap_carpeta">Carpeta a leer</label></th><td><input class="regular-text" id="imap_carpeta" name="imap_carpeta" value="%s"><p class="description">INBOX si el buzón es solo de la lista; el nombre de la carpeta si un filtro de Zoho separa esos correos.</p></td></tr>', esc_attr( rps_ajuste( 'imap_carpeta' ) ) );
	foreach ( $paginas as $k => $l ) {
		echo '<tr><th>' . esc_html( $l ) . '</th><td>';
		wp_dropdown_pages(
			array(
				'name'              => esc_attr( $k ),
				'selected'          => (int) rps_ajuste( $k ),
				'show_option_none'  => '(sin elegir)',
				'option_none_value' => 0,
			)
		);
		echo '</td></tr>';
	}
	echo '</table><p><button class="button button-primary" name="rps_guardar_ajustes" value="1">Guardar</button></p></form>';
	if ( rps_ajuste( 'lista_direccion' ) ) {
		$estado = get_option( 'rps_lista_ultimo' );
		echo '<p>Lista: ' . esc_html( $estado ? $estado : 'todavía no se leyó el buzón.' ) . ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rps_lista_leer' ), 'rps_lista_leer' ) ) . '">Leer el buzón ahora</a></p>';
	}
	echo '<h2>Vista previa</h2><p>' . esc_html( rps_cuota_aplicable()['detalle'] ) . '</p>' . rps_datos_bancarios_html() . '</div>';
}
