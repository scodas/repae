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
 */
function rps_enviar( $para, $asunto, $cuerpo ) {
	$responder = rps_ajuste( 'correo_responder' );
	$headers   = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( $responder ) {
		$headers[] = 'Reply-To: Red Paraguaya de Evaluación <' . $responder . '>';
	}
	$html = '<!doctype html><html><body style="margin:0;padding:0;background:#f4f5f7">'
		. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f5f7;padding:24px 0"><tr><td align="center">'
		. '<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1f2937">'
		. '<tr><td style="background:#d9534f;color:#ffffff;padding:16px 24px;border-radius:8px 8px 0 0;font-size:17px;font-weight:bold">Red Paraguaya de Evaluación</td></tr>'
		. '<tr><td style="padding:24px">' . $cuerpo . '</td></tr>'
		. '<tr><td style="padding:16px 24px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280">REPAE · <a href="' . esc_url( home_url( '/' ) ) . '" style="color:#6b7280">repae.org.py</a> · ' . esc_html( $responder ) . '</td></tr>'
		. '</table></td></tr></table></body></html>';
	return wp_mail( $para, $asunto, $html, $headers );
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
	return rps_enviar( rps_ajuste( 'correo_secretaria' ), 'Solicitud de membresía: ' . $socio->nombre, $cuerpo );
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
		. '<p>Después de pagar, enviá el comprobante a ' . esc_html( rps_ajuste( 'correo_tesoreria' ) ) . '. Tu membresía se activa cuando Tesorería lo confirma.</p>'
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
	return rps_enviar( rps_ajuste( 'correo_secretaria' ), 'Solicitudes de membresía pendientes', $cuerpo );
}
