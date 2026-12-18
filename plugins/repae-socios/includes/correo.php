<?php
/**
 * Correos del sistema. Salen por wp_mail (WP Mail SMTP con Brevo en producción).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Envía un correo HTML con la plantilla de la REPAE.
 *
 * @param string|array $para
 * @param string       $asunto
 * @param string       $cuerpo HTML del contenido (ya escapado).
 * @param array        $extra  'headers' (encabezados adicionales), 'pie' (HTML al final del pie),
 *                             'responder' (Reply-To en lugar del de los ajustes) y 'de_nombre' (nombre del remitente).
 */
function rps_enviar( $para, $asunto, $cuerpo, $extra = array() ) {
	$cuerpo    = str_replace( 'Gs..', 'Gs.', $cuerpo );
	$responder = rps_ajuste( 'correo_responder' );
	$headers   = array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), (array) ( $extra['headers'] ?? array() ) );
	if ( ! empty( $extra['responder'] ) ) {
		$headers[] = 'Reply-To: ' . $extra['responder'];
	} elseif ( $responder ) {
		$headers[] = 'Reply-To: Red Paraguaya de Evaluación <' . $responder . '>';
	}
	$nombre = null;
	if ( ! empty( $extra['de_nombre'] ) ) {
		$nombre = function () use ( $extra ) {
			return $extra['de_nombre'];
		};
		add_filter( 'wp_mail_from_name', $nombre, 99 );
	}
	$ok = wp_mail( $para, $asunto, rps_html_correo( $cuerpo, $extra['pie'] ?? '' ), $headers );
	if ( $nombre ) {
		remove_filter( 'wp_mail_from_name', $nombre, 99 );
	}
	return $ok;
}

/**
 * Plantilla institucional (correos y vista previa de comunicados).
 */
/**
 * Destinatarios de los avisos internos de Secretaría: el correo del rol y las copias de los ajustes.
 *
 * @return string[]
 */
function rps_para_secretaria() {
	$copias = preg_split( '/[\s,;]+/', (string) rps_ajuste( 'avisos_secretaria_copia' ), -1, PREG_SPLIT_NO_EMPTY );
	return array_values( array_unique( array_filter( array_merge( array( rps_ajuste( 'correo_secretaria' ) ), $copias ), 'is_email' ) ) );
}

function rps_html_correo( $cuerpo, $pie = '' ) {
	$responder = rps_ajuste( 'correo_responder' );
	return '<!doctype html><html><body style="margin:0;padding:0;background:#f4f5f7">'
		. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f5f7;padding:24px 0"><tr><td align="center">'
		. '<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1f2937">'
		. '<tr><td style="background:#d9534f;color:#ffffff;padding:16px 24px;border-radius:8px 8px 0 0;font-size:17px;font-weight:bold">Red Paraguaya de Evaluación</td></tr>'
		. '<tr><td style="padding:24px">' . $cuerpo . '</td></tr>'
		. '<tr><td style="padding:16px 24px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280">REPAE · <a href="' . esc_url( home_url( '/' ) ) . '" style="color:#6b7280">repae.org.py</a> · ' . esc_html( $responder ) . $pie . '</td></tr>'
		. '</table></td></tr></table></body></html>';
}

function rps_boton( $url, $texto ) {
	return '<p style="margin:20px 0"><a href="' . esc_url( $url ) . '" style="background:#d9534f;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-weight:bold;display:inline-block">' . esc_html( $texto ) . '</a></p>';
}

function rps_nombre_corto( $socio ) {
	$partes = preg_split( '/\s+/', trim( (string) $socio->nombre ) );
	return $partes[0] ?? '';
}

/**
 * 1. Verificación del correo (al enviar la solicitud).
 */
function rps_correo_verificacion( $socio ) {
	$url    = add_query_arg( 'rps_verificar', rawurlencode( $socio->token ), home_url( '/' ) );
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $socio ) ) . ':</p>'
		. '<p>Recibimos tu solicitud para asociarte a la Red Paraguaya de Evaluación. Para enviarla a la Comisión Directiva, confirmá tu correo:</p>'
		. rps_boton( $url, 'Confirmar mi correo' )
		. '<p style="font-size:13px;color:#6b7280">El enlace vence en 7 días. Si no hiciste esta solicitud, ignorá este mensaje.</p>';
	return rps_enviar( $socio->email, 'Confirmá tu correo para completar tu solicitud', $cuerpo );
}

/**
 * 2. Acuse al postulante (correo confirmado).
 */
function rps_correo_acuse( $socio ) {
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $socio ) ) . ':</p>'
		. '<p>Tu solicitud quedó registrada. La Comisión Directiva la tratará en su próxima sesión, que normalmente es el primer jueves de cada mes.</p>'
		. '<p>Te avisaremos por correo la decisión. Si se aprueba, recibirás el monto de la cuota, los datos para el pago y el acceso a tu cuenta.</p>'
		. '<p>Gracias por tu interés en la REPAE.</p>';
	return rps_enviar( $socio->email, 'Recibimos tu solicitud de membresía', $cuerpo );
}

/**
 * 3. Aviso a Secretaría (correo confirmado).
 */
function rps_correo_aviso_secretaria( $socio ) {
	$url    = admin_url( 'admin.php?page=rps-socios&ver=' . (int) $socio->id );
	$tipo   = $socio->es_reactivacion ? 'Reactivación de un exsocio' : 'Nueva solicitud';
	$cuerpo = '<p><strong>' . esc_html( $tipo ) . '</strong> confirmada por correo:</p>'
		. '<table style="border-collapse:collapse">'
		. '<tr><td style="padding:2px 12px 2px 0;color:#6b7280">Nombre</td><td>' . esc_html( $socio->nombre ) . '</td></tr>'
		. '<tr><td style="padding:2px 12px 2px 0;color:#6b7280">Correo</td><td>' . esc_html( $socio->email ) . '</td></tr>'
		. '<tr><td style="padding:2px 12px 2px 0;color:#6b7280">Institución</td><td>' . esc_html( (string) $socio->institucion ) . '</td></tr>'
		. '</table>'
		. '<p>Queda en la lista de solicitudes para la próxima sesión de la Comisión Directiva.</p>'
		. rps_boton( $url, 'Ver la solicitud' );
	return rps_enviar( rps_para_secretaria(), 'Solicitud de membresía: ' . $socio->nombre, $cuerpo );
}

/**
 * 4. Bienvenida al admitido: cuota, pago, acceso e invitación al Directorio.
 */
function rps_correo_bienvenida( $socio, $url_clave = '' ) {
	$cuota  = rps_cuota_aplicable( (bool) $socio->es_reactivacion );
	$saludo = $socio->es_reactivacion ? 'la Comisión Directiva aprobó la reactivación de tu membresía. ¡Qué bueno tenerte de vuelta!' : 'la Comisión Directiva aprobó tu ingreso a la Red Paraguaya de Evaluación. ¡Te damos la bienvenida!';
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $socio ) ) . ':</p>'
		. '<p>Te contamos que ' . esc_html( $saludo ) . '</p>';
	if ( $socio->numero ) {
		$cuerpo .= '<p>Tu número de socio es el <strong>' . (int) $socio->numero . '</strong>.</p>';
	}
	$cuerpo .= '<h3 style="font-size:16px;margin:24px 0 8px">1. Pagá tu cuota</h3>'
		. '<p>' . esc_html( $cuota['detalle'] ) . '</p>'
		. rps_datos_bancarios_html()
		. '<p>Después de pagar, subí el comprobante en <a href="' . esc_url( rps_url_pagina( 'mi_cuenta', '/mi-cuenta/' ) ) . '#pagos">Mi cuenta</a>. Tu membresía se activa cuando Tesorería lo confirma.</p>'
		. '<h3 style="font-size:16px;margin:24px 0 8px">2. Entrá a tu cuenta</h3>';
	if ( $url_clave ) {
		$cuerpo .= '<p>Creamos tu cuenta en repae.org.py con este correo. Elegí tu contraseña (el enlace vence en 3 días; después podés pedir uno nuevo en la pantalla de acceso):</p>' . rps_boton( $url_clave, 'Elegir mi contraseña' );
	} else {
		$cuerpo .= '<p>Usá tu cuenta de repae.org.py con este correo. Si no recordás la contraseña, pedí una nueva en la pantalla de acceso.</p>';
	}
	$cuerpo .= '<p>En <a href="' . esc_url( rps_url_pagina( 'mi_cuenta', '/mi-cuenta/' ) ) . '">Mi cuenta</a> ves tu estado y actualizás tus datos.</p>'
		. '<h3 style="font-size:16px;margin:24px 0 8px">3. Completá tu perfil en el Directorio</h3>'
		. '<p>El Directorio de Profesionales muestra a organizaciones e instituciones quiénes integran la red. Cargá tu foto, tu reseña, tus áreas de especialidad y tus enlaces:</p>'
		. rps_boton( rps_url_pagina( 'mi_perfil', '/mi-perfil/' ), 'Completar mi perfil' )
		. '<p style="font-size:13px;color:#6b7280">Al asociarte aceptaste el <a href="' . esc_url( rps_url_pagina( 'aviso', '/aviso-de-datos/' ) ) . '">aviso de tratamiento de datos</a> y el <a href="' . esc_url( rps_url_pagina( 'codigo', '/codigo-de-conducta/' ) ) . '">código de conducta</a> de la REPAE.</p>';
	return rps_enviar( $socio->email, $socio->es_reactivacion ? 'Tu membresía en la REPAE fue reactivada' : 'Bienvenida a la Red Paraguaya de Evaluación', $cuerpo );
}

/**
 * 5. Solicitud no aprobada.
 */
function rps_correo_rechazo( $socio ) {
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $socio ) ) . ':</p>'
		. '<p>La Comisión Directiva trató tu solicitud de membresía y en esta oportunidad no fue aprobada.</p>'
		. '<p>Si querés conversar sobre la decisión, escribinos a ' . esc_html( rps_ajuste( 'correo_secretaria' ) ) . '.</p>'
		. '<p>Gracias por tu interés en la REPAE.</p>';
	return rps_enviar( $socio->email, 'Sobre tu solicitud de membresía en la REPAE', $cuerpo );
}

/**
 * 6. Recordatorio a Secretaría: solicitudes que siguen pendientes tras la sesión mensual.
 */
function rps_correo_recordatorio_secretaria( $pendientes ) {
	$items = '';
	foreach ( $pendientes as $s ) {
		$items .= '<li>' . esc_html( $s->nombre ) . ' (desde el ' . esc_html( mysql2date( 'j/n/Y', $s->fecha_solicitud ) ) . ')</li>';
	}
	$cuerpo = '<p>Estas solicitudes siguen sin decisión registrada después de la sesión mensual de la Comisión Directiva:</p>'
		. '<ul>' . $items . '</ul>'
		. '<p>Si la Comisión ya las votó, registrá la decisión en el panel. Si no, quedan para la próxima sesión.</p>'
		. rps_boton( admin_url( 'admin.php?page=rps-socios&estado=postulante' ), 'Ver solicitudes' );
	return rps_enviar( rps_para_secretaria(), 'Solicitudes de membresía pendientes', $cuerpo );
}

/* ---------------------------------------------------------------------------
 * Fase 2: pagos, ciclo anual y Directorio
 * ------------------------------------------------------------------------- */

function rps_bloque_directorio() {
	return '<p>Aprovechá para completar o actualizar tu ficha en el Directorio de Profesionales: foto, reseña, áreas de especialidad y enlaces. Es lo que ven las organizaciones que buscan evaluadores.</p>'
		. rps_boton( rps_url_pagina( 'mi_perfil', '/mi-perfil/' ), 'Actualizar mi perfil' );
}

function rps_bloque_cuota( $s, $anio ) {
	$st = rps_estado_cuota( $s, $anio );
	$h  = '<p><strong>' . esc_html( $st['detalle'] ) . ':</strong> ' . esc_html( rps_guaranies( $st['requerido'] ) ) . '.';
	if ( $st['pagado'] ) {
		$h .= ' Ya pagaste ' . esc_html( rps_guaranies( $st['pagado'] ) ) . '; saldo: ' . esc_html( rps_guaranies( $st['saldo'] ) ) . '.';
	}
	$n = max( 1, (int) rps_ajuste( 'cuotas_maximas' ) );
	if ( $n > 1 ) {
		$h .= ' Podés pagar en un pago o hasta ' . $n . ' pagos.';
	}
	return $h . '</p>' . rps_datos_bancarios_html()
		. '<p>Después de pagar, subí el comprobante en Mi cuenta: Tesorería lo confirma y te llega la constancia.</p>'
		. rps_boton( rps_url_pagina( 'mi_cuenta', '/mi-cuenta/' ) . '#pagos', 'Subir mi comprobante' );
}

function rps_correo_comprobante_tesoreria( $s, $p ) {
	$cuerpo = '<p><strong>' . esc_html( $s->nombre ) . '</strong>' . ( $s->numero ? ' (socio n° ' . (int) $s->numero . ')' : '' ) . ' subió un comprobante:</p>'
		. '<p>' . esc_html( rps_guaranies( $p->monto ) ) . ' pagados el ' . esc_html( mysql2date( 'j/n/Y', $p->fecha_pago ) ) . ', cuota ' . (int) $p->anio . '.</p>'
		. '<p>Cotejalo con el extracto y confirmalo o rechazalo en el panel.</p>'
		. rps_boton( admin_url( 'admin.php?page=rps-pagos&pago=' . (int) $p->id ), 'Revisar el pago' );
	return rps_enviar( rps_ajuste( 'correo_tesoreria' ), 'Comprobante de pago: ' . $s->nombre, $cuerpo );
}

function rps_correo_pago_confirmado( $s, $p, $estado_antes ) {
	$st     = rps_estado_cuota( $s, $p->anio );
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $s ) ) . ':</p>'
		. '<p>Tesorería confirmó tu pago. Esta es tu constancia:</p>'
		. '<table style="border-collapse:collapse;margin:8px 0 16px">'
		. '<tr><td style="padding:2px 14px 2px 0;color:#6b7280">Socio</td><td>' . esc_html( $s->nombre ) . ( $s->numero ? ' (n° ' . (int) $s->numero . ')' : '' ) . '</td></tr>'
		. '<tr><td style="padding:2px 14px 2px 0;color:#6b7280">Monto</td><td>' . esc_html( rps_guaranies( $p->monto ) ) . '</td></tr>'
		. '<tr><td style="padding:2px 14px 2px 0;color:#6b7280">Fecha del pago</td><td>' . esc_html( mysql2date( 'j/n/Y', $p->fecha_pago ) ) . '</td></tr>'
		. '<tr><td style="padding:2px 14px 2px 0;color:#6b7280">Cuota</td><td>' . (int) $p->anio . '</td></tr>'
		. '<tr><td style="padding:2px 14px 2px 0;color:#6b7280">Registro</td><td>Pago n° ' . (int) $p->id . ', confirmado el ' . esc_html( wp_date( 'j/n/Y' ) ) . '</td></tr>'
		. '</table>';
	if ( $st['completa'] ) {
		$cuerpo .= '<p>Con este pago completaste la cuota ' . (int) $p->anio . '. Quedás habilitado para votar en la asamblea.</p>';
	} else {
		$cuerpo .= '<p>Te queda un saldo de ' . esc_html( rps_guaranies( $st['saldo'] ) ) . ' para completar la cuota ' . (int) $p->anio . '.</p>';
	}
	if ( 'por_renovar' === $estado_antes ) {
		$cuerpo .= '<p>¡Gracias por renovar tu membresía!</p>';
	} elseif ( in_array( $estado_antes, array( 'admitido', 'inactivo' ), true ) ) {
		$cuerpo .= '<p>Tu membresía en la REPAE ya está activa. ¡Bienvenida y bienvenido!</p>';
	}
	$cuerpo .= rps_bloque_directorio();
	return rps_enviar( $s->email, 'Constancia de pago de tu cuota ' . (int) $p->anio, $cuerpo );
}

function rps_correo_pago_rechazado( $s, $p ) {
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $s ) ) . ':</p>'
		. '<p>Tesorería no pudo confirmar el comprobante de ' . esc_html( rps_guaranies( $p->monto ) ) . ' del ' . esc_html( mysql2date( 'j/n/Y', $p->fecha_pago ) ) . '.</p>'
		. '<p><strong>Motivo:</strong> ' . esc_html( (string) $p->motivo ) . '</p>'
		. '<p>Podés subir un comprobante corregido o escribir a ' . esc_html( rps_ajuste( 'correo_tesoreria' ) ) . '.</p>'
		. rps_boton( rps_url_pagina( 'mi_cuenta', '/mi-cuenta/' ) . '#pagos', 'Ir a Mi cuenta' );
	return rps_enviar( $s->email, 'Sobre tu comprobante de pago', $cuerpo );
}

function rps_correo_aviso_anual( $s, $anio ) {
	$hasta  = rps_dia_mes( rps_ajuste( 'cuota_temprana_hasta' ) );
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $s ) ) . ':</p>'
		. '<p>Empieza ' . (int) $anio . ' y con él la renovación de la membresía en la Red Paraguaya de Evaluación. Gracias por ser parte de la red.</p>'
		. '<p>Si pagás la cuota completa hasta el <strong>' . esc_html( $hasta ) . '</strong>, abonás <strong>' . esc_html( rps_guaranies( rps_ajuste( 'cuota_temprana' ) ) ) . '</strong> en lugar de ' . esc_html( rps_guaranies( rps_ajuste( 'cuota_anual' ) ) ) . '.</p>'
		. rps_bloque_cuota( $s, $anio )
		. '<p>Tu membresía sigue vigente mientras renovás, hasta el ' . esc_html( rps_dia_mes( rps_ajuste( 'fecha_corte' ) ) ) . '. Si necesitás facilidades de pago, pedilas desde Mi cuenta.</p>'
		. rps_bloque_directorio();
	return rps_enviar( $s->email, sprintf( 'Cuota %d: descuento hasta el %s', $anio, $hasta ), $cuerpo );
}

function rps_correo_recordatorio_cuota( $s, $anio ) {
	$hoy    = wp_date( 'Y-m-d' );
	$hasta  = $anio . '-' . rps_ajuste( 'cuota_temprana_hasta' );
	$corte  = rps_dia_mes( rps_ajuste( 'fecha_corte' ) );
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $s ) ) . ':</p>';
	if ( $hoy <= $hasta ) {
		$asunto  = sprintf( 'Recordatorio: el descuento de la cuota %d vence el %s', $anio, rps_dia_mes( rps_ajuste( 'cuota_temprana_hasta' ) ) );
		$cuerpo .= '<p>Te recordamos que hasta el <strong>' . esc_html( rps_dia_mes( rps_ajuste( 'cuota_temprana_hasta' ) ) ) . '</strong> la cuota ' . (int) $anio . ' tiene descuento: ' . esc_html( rps_guaranies( rps_ajuste( 'cuota_temprana' ) ) ) . '.</p>';
	} else {
		$asunto  = sprintf( 'Recordatorio: cuota %d de la REPAE', $anio );
		$cuerpo .= '<p>Te recordamos que tu cuota ' . (int) $anio . ' todavía no está completa. El plazo para regularizarla vence el <strong>' . esc_html( $corte ) . '</strong>; después la membresía pasa a inactiva.</p>';
	}
	$cuerpo .= rps_bloque_cuota( $s, $anio ) . '<p>Si ya pagaste, subí el comprobante en Mi cuenta y desestimá este mensaje.</p>';
	return rps_enviar( $s->email, $asunto, $cuerpo );
}

function rps_correo_pase_inactivo( $s, $anio ) {
	$cuerpo = '<p>Hola, ' . esc_html( rps_nombre_corto( $s ) ) . ':</p>'
		. '<p>Como la cuota ' . (int) $anio . ' no se completó hasta el ' . esc_html( rps_dia_mes( rps_ajuste( 'fecha_corte' ) ) ) . ', tu membresía pasó a inactiva y tu ficha dejó de mostrarse en el Directorio. No se borra nada.</p>'
		. '<p>Podés regularizarla cuando quieras: al confirmarse tu pago vuelve a estar activa.</p>'
		. rps_bloque_cuota( $s, $anio );
	return rps_enviar( $s->email, 'Tu membresía en la REPAE pasó a inactiva', $cuerpo );
}

function rps_correo_pedido_excepcion( $s, $mensaje ) {
	$cuerpo = '<p><strong>' . esc_html( $s->nombre ) . '</strong>' . ( $s->numero ? ' (socio n° ' . (int) $s->numero . ')' : '' ) . ' pide facilidades de pago para la cuota ' . rps_anio_actual() . ':</p>'
		. '<blockquote style="border-left:3px solid #d6dae3;margin:0;padding:4px 12px;color:#374151">' . nl2br( esc_html( $mensaje ) ) . '</blockquote>'
		. '<p>Si la Comisión Directiva la aprueba, registrá la excepción en la ficha: el socio no pasa a inactivo en el corte.</p>'
		. rps_boton( admin_url( 'admin.php?page=rps-socios&ver=' . (int) $s->id ), 'Ver la ficha' );
	return rps_enviar( rps_para_secretaria(), 'Pedido de facilidades de pago: ' . $s->nombre, $cuerpo );
}

function rps_correo_ficha_nueva( $s, $post_id ) {
	$cuerpo = '<p><strong>' . esc_html( $s->nombre ) . '</strong> completó por primera vez su ficha del Directorio.</p>'
		. '<p>Revisala: si algo no corresponde, se puede ocultar desde la ficha del socio (quitando la autorización) o editar en Profesionales.</p>'
		. rps_boton( get_permalink( $post_id ), 'Ver la ficha publicada' );
	return rps_enviar( rps_para_secretaria(), 'Ficha nueva en el Directorio: ' . $s->nombre, $cuerpo );
}
