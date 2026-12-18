<?php
/**
 * Fase 3: comunicados a socios sin Google Groups.
 * Listas armadas desde el padrón, cola de envío con tope diario (Brevo gratuito),
 * baja voluntaria de los comunicados informativos, archivo para socios y avisos de Brevo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------------------
 * Listas
 * ------------------------------------------------------------------------- */

/**
 * Listas disponibles: clave => etiqueta.
 */
function rps_listas() {
	$listas = array(
		'vigentes'    => 'Socios con membresía vigente (activos y por renovar)',
		'activos'     => 'Socios al día (activos)',
		'por_renovar' => 'Socios por renovar',
		'admitidos'   => 'Admitidos con pago pendiente',
		'inactivos'   => 'Socios inactivos',
		'todos'       => 'Todos los socios (vigentes, admitidos e inactivos)',
		'comision'    => 'Comisión Directiva',
	);
	foreach ( rps_opciones_intereses() as $k => $l ) {
		$listas[ 'interes:' . $k ] = 'Vigentes interesados en: ' . $l;
	}
	return $listas;
}

function rps_lista_nombre( $clave ) {
	$l = rps_listas();
	return $l[ $clave ] ?? $clave;
}

/**
 * Destinatarios de una lista, sin correos repetidos.
 *
 * @param string $clave Lista.
 * @param string $tipo  'informativo' excluye a quien pidió no recibir comunicaciones; 'administrativo' no.
 * @return array<int, array{socio_id:int|null, nombre:string, email:string}>
 */
function rps_destinatarios( $clave, $tipo = 'informativo' ) {
	global $wpdb;
	$t      = rps_tabla( 'socios' );
	$estados = array(
		'vigentes'    => array( 'activo', 'por_renovar' ),
		'activos'     => array( 'activo' ),
		'por_renovar' => array( 'por_renovar' ),
		'admitidos'   => array( 'admitido' ),
		'inactivos'   => array( 'inactivo' ),
		'todos'       => array( 'activo', 'por_renovar', 'admitido', 'inactivo' ),
	);
	$filas = array();
	if ( isset( $estados[ $clave ] ) ) {
		$in    = implode( ',', array_fill( 0, count( $estados[ $clave ] ), '%s' ) );
		$filas = $wpdb->get_results( $wpdb->prepare( "SELECT id, nombre, email, acepta_comunicaciones FROM $t WHERE estado IN ($in) ORDER BY nombre", $estados[ $clave ] ) );
	} elseif ( str_starts_with( $clave, 'interes:' ) ) {
		$interes = substr( $clave, 8 );
		if ( isset( rps_opciones_intereses()[ $interes ] ) ) {
			$filas = $wpdb->get_results(
				$wpdb->prepare( "SELECT id, nombre, email, acepta_comunicaciones FROM $t WHERE estado IN ('activo','por_renovar') AND intereses LIKE %s ORDER BY nombre", '%"' . $wpdb->esc_like( $interes ) . '"%' )
			);
		}
	} elseif ( 'comision' === $clave ) {
		foreach ( preg_split( '/[\s,;]+/', (string) rps_ajuste( 'lista_comision' ), -1, PREG_SPLIT_NO_EMPTY ) as $correo ) {
			$s       = $wpdb->get_row( $wpdb->prepare( "SELECT id, nombre, email FROM $t WHERE email = %s OR email_alt = %s LIMIT 1", $correo, $correo ) );
			$filas[] = (object) array(
				'id'                    => $s ? $s->id : null,
				'nombre'                => $s ? $s->nombre : '',
				'email'                 => $correo,
				'acepta_comunicaciones' => 1, // La Comisión recibe todo lo que se le envía.
			);
		}
	}

	$out  = array();
	$vist = array();
	foreach ( $filas as $f ) {
		$email = strtolower( trim( (string) $f->email ) );
		if ( ! is_email( $email ) || isset( $vist[ $email ] ) ) {
			continue;
		}
		if ( 'informativo' === $tipo && ! (int) $f->acepta_comunicaciones ) {
			continue;
		}
		$vist[ $email ] = true;
		$out[]          = array(
			'socio_id' => $f->id ? (int) $f->id : null,
			'nombre'   => (string) $f->nombre,
			'email'    => $email,
		);
	}
	return $out;
}

/* ---------------------------------------------------------------------------
 * Comunicados
 * ------------------------------------------------------------------------- */

function rps_envio( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'envios' ) . ' WHERE id = %d', $id ) );
}

function rps_envio_guardar( $datos, $id = 0 ) {
	global $wpdb;
	$datos['updated_at'] = rps_ahora();
	if ( $id ) {
		$wpdb->update( rps_tabla( 'envios' ), $datos, array( 'id' => $id ) );
		return (int) $id;
	}
	$datos['created_at'] = $datos['updated_at'];
	$datos['autor_id']   = get_current_user_id() ?: null;
	$wpdb->insert( rps_tabla( 'envios' ), $datos );
	return (int) $wpdb->insert_id;
}

/**
 * Pasa un borrador a la cola: congela la lista de destinatarios en ese momento.
 *
 * @return int Cantidad de destinatarios.
 */
function rps_envio_encolar( $id ) {
	global $wpdb;
	$e = rps_envio( $id );
	if ( ! $e || ! in_array( $e->estado, array( 'borrador', 'moderacion' ), true ) ) {
		return 0;
	}
	$dest = rps_destinatarios( $e->lista, 'lista' === $e->tipo ? 'informativo' : $e->tipo );
	foreach ( $dest as $d ) {
		$wpdb->insert(
			rps_tabla( 'envios_dest' ),
			array(
				'envio_id' => $id,
				'socio_id' => $d['socio_id'],
				'nombre'   => $d['nombre'],
				'email'    => $d['email'],
			)
		);
	}
	rps_envio_guardar(
		array(
			'estado'      => $dest ? 'en_cola' : 'enviado',
			'total'       => count( $dest ),
			'encolado_at' => rps_ahora(),
			'enviado_at'  => $dest ? null : rps_ahora(),
		),
		$id
	);
	rps_registrar( null, 'comunicado', sprintf( 'Comunicado %d "%s" en cola para %d destinatarios (%s)', $id, $e->asunto, count( $dest ), rps_lista_nombre( $e->lista ) ) );
	if ( ! wp_next_scheduled( 'rps_cola_envios_ya' ) ) {
		wp_schedule_single_event( time(), 'rps_cola_envios_ya' );
	}
	return count( $dest );
}

function rps_envio_cancelar( $id ) {
	global $wpdb;
	$e = rps_envio( $id );
	if ( ! $e || ! in_array( $e->estado, array( 'en_cola', 'enviando' ), true ) ) {
		return false;
	}
	$wpdb->update( rps_tabla( 'envios_dest' ), array( 'estado' => 'cancelado' ), array( 'envio_id' => $id, 'estado' => 'pendiente' ) );
	rps_envio_guardar( array( 'estado' => 'cancelado' ), $id );
	rps_registrar( null, 'comunicado', sprintf( 'Comunicado %d cancelado con %d de %d enviados', $id, $e->enviados, $e->total ) );
	return true;
}

/**
 * Enlace de baja de los comunicados informativos (no vence; firmado con las sales del sitio).
 */
function rps_url_baja( $socio_id ) {
	$codigo = (int) $socio_id . '-' . substr( hash_hmac( 'sha256', 'baja|' . (int) $socio_id, wp_salt( 'auth' ) ), 0, 16 );
	return add_query_arg( 'rps_baja', $codigo, home_url( '/' ) );
}

function rps_socio_de_codigo_baja( $codigo ) {
	if ( ! preg_match( '/^(\d+)-([a-f0-9]{16})$/', (string) $codigo, $m ) ) {
		return null;
	}
	$esperado = substr( hash_hmac( 'sha256', 'baja|' . (int) $m[1], wp_salt( 'auth' ) ), 0, 16 );
	return hash_equals( $esperado, $m[2] ) ? rps_obtener( (int) $m[1] ) : null;
}

/**
 * Cuerpo de un comunicado para una persona: reemplaza {nombre}.
 */
function rps_cuerpo_personal( $cuerpo, $nombre ) {
	$corto = preg_split( '/\s+/', trim( (string) $nombre ) )[0] ?? '';
	return str_replace( array( '{nombre}', '{nombre_completo}' ), array( esc_html( $corto ?: 'socia o socio' ), esc_html( $nombre ?: 'socia o socio' ) ), $cuerpo );
}

/**
 * Prepara cuerpo y extras (pie, encabezados de baja) de un comunicado.
 *
 * @return array{0:string,1:array}
 */
function rps_comunicado_armado( $e, $socio_id, $nombre ) {
	$cuerpo = rps_cuerpo_personal( wpautop( $e->cuerpo ), $nombre );
	$extra  = array( 'pie' => '' );
	if ( 'lista' === $e->tipo ) {
		return rps_lista_armado( $e, $socio_id, $nombre );
	}
	if ( 'informativo' === $e->tipo && $socio_id ) {
		$baja           = rps_url_baja( $socio_id );
		$extra['pie']   = '<br>Recibís este comunicado como socia o socio de la REPAE. <a href="' . esc_url( $baja ) . '" style="color:#6b7280">No quiero recibir más comunicados informativos</a>.';
		$extra['headers'] = array( 'List-Unsubscribe: <' . esc_url_raw( $baja ) . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' );
	} elseif ( 'administrativo' === $e->tipo ) {
		$extra['pie'] = '<br>Aviso administrativo para socias y socios de la REPAE.';
	}
	return array( $cuerpo, $extra );
}

/* ---------------------------------------------------------------------------
 * Cola
 * ------------------------------------------------------------------------- */

add_filter(
	'cron_schedules',
	function ( $s ) {
		$s['rps_5min'] = array( 'interval' => 300, 'display' => 'Cada 5 minutos (cola de comunicados)' );
		return $s;
	}
);
add_action( 'rps_cola_envios', 'rps_procesar_cola' );
add_action( 'rps_cola_envios_ya', 'rps_procesar_cola' );

$GLOBALS['rps_ultimo_error'] = '';
add_action(
	'wp_mail_failed',
	function ( $err ) {
		$GLOBALS['rps_ultimo_error'] = is_wp_error( $err ) ? $err->get_error_message() : 'Error de envío';
	}
);

/**
 * Comunicados enviados hoy (hora de Paraguay), para respetar el tope diario.
 */
function rps_enviados_hoy() {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . rps_tabla( 'envios_dest' ) . " WHERE estado = 'enviado' AND enviado_at >= %s", wp_date( 'Y-m-d 00:00:00' ) ) );
}

function rps_cupo_hoy() {
	return max( 0, (int) rps_ajuste( 'envios_diarios' ) - rps_enviados_hoy() );
}

/**
 * Envía la próxima tanda de la cola.
 *
 * @param int $max Máximo de correos en esta llamada (0: el tamaño de tanda de los ajustes).
 * @return array{enviados:int, fallidos:int, pendientes:int, cupo:int}
 */
function rps_procesar_cola( $max = 0 ) {
	global $wpdb;
	$max = $max ?: max( 1, (int) rps_ajuste( 'envios_lote' ) );
	if ( get_transient( 'rps_cola_ocupada' ) ) {
		return array( 'enviados' => 0, 'fallidos' => 0, 'pendientes' => rps_pendientes_cola(), 'cupo' => rps_cupo_hoy(), 'ocupada' => true );
	}
	set_transient( 'rps_cola_ocupada', 1, 120 );

	$td    = rps_tabla( 'envios_dest' );
	$te    = rps_tabla( 'envios' );
	$n     = min( $max, rps_cupo_hoy() );
	$ok    = 0;
	$mal   = 0;
	$filas = $n ? $wpdb->get_results(
		$wpdb->prepare( "SELECT d.* FROM $td d JOIN $te e ON e.id = d.envio_id WHERE d.estado = 'pendiente' AND e.estado IN ('en_cola','enviando') ORDER BY d.envio_id, d.id LIMIT %d", $n )
	) : array();
	$cache = array();
	foreach ( $filas as $d ) {
		if ( ! isset( $cache[ $d->envio_id ] ) ) {
			$cache[ $d->envio_id ] = rps_envio( $d->envio_id );
			if ( 'en_cola' === $cache[ $d->envio_id ]->estado ) {
				rps_envio_guardar( array( 'estado' => 'enviando' ), $d->envio_id );
			}
		}
		$e                           = $cache[ $d->envio_id ];
		list( $cuerpo, $extra )      = rps_comunicado_armado( $e, $d->socio_id, $d->nombre );
		$GLOBALS['rps_ultimo_error'] = '';
		$enviado                     = rps_enviar( $d->email, $e->asunto, $cuerpo, $extra );
		$intentos                    = (int) $d->intentos + 1;
		if ( $enviado ) {
			$wpdb->update( $td, array( 'estado' => 'enviado', 'intentos' => $intentos, 'error' => null, 'enviado_at' => rps_ahora() ), array( 'id' => $d->id ) );
			$wpdb->query( $wpdb->prepare( "UPDATE $te SET enviados = enviados + 1 WHERE id = %d", $d->envio_id ) );
			++$ok;
		} else {
			$final = $intentos >= 3;
			$wpdb->update( $td, array( 'estado' => $final ? 'fallido' : 'pendiente', 'intentos' => $intentos, 'error' => substr( (string) $GLOBALS['rps_ultimo_error'], 0, 250 ) ), array( 'id' => $d->id ) );
			if ( $final ) {
				$wpdb->query( $wpdb->prepare( "UPDATE $te SET fallidos = fallidos + 1 WHERE id = %d", $d->envio_id ) );
			}
			++$mal;
		}
	}

	// Cierra los comunicados que ya no tienen pendientes.
	$abiertos = $wpdb->get_col( "SELECT id FROM $te WHERE estado IN ('en_cola','enviando')" );
	foreach ( $abiertos as $id ) {
		$quedan = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $td WHERE envio_id = %d AND estado = 'pendiente'", $id ) );
		if ( ! $quedan ) {
			rps_envio_guardar( array( 'estado' => 'enviado', 'enviado_at' => rps_ahora() ), $id );
			$e = rps_envio( $id );
			rps_registrar( null, 'comunicado', sprintf( 'Comunicado %d enviado: %d de %d entregados al proveedor, %d fallidos', $id, $e->enviados, $e->total, $e->fallidos ) );
		}
	}
	delete_transient( 'rps_cola_ocupada' );

	$pend = rps_pendientes_cola();
	// Si quedan pendientes y hay cupo, la próxima tanda sale en un minuto (además del cron de 5 minutos).
	if ( $pend && rps_cupo_hoy() && ! wp_next_scheduled( 'rps_cola_envios_ya' ) ) {
		wp_schedule_single_event( time() + 60, 'rps_cola_envios_ya' );
	}
	return array( 'enviados' => $ok, 'fallidos' => $mal, 'pendientes' => $pend, 'cupo' => rps_cupo_hoy() );
}

function rps_pendientes_cola() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . rps_tabla( 'envios_dest' ) . ' d JOIN ' . rps_tabla( 'envios' ) . " e ON e.id = d.envio_id WHERE d.estado = 'pendiente' AND e.estado IN ('en_cola','enviando')" );
}

/* ---------------------------------------------------------------------------
 * Baja voluntaria
 * ------------------------------------------------------------------------- */

add_action(
	'template_redirect',
	function () {
		if ( ! isset( $_GET['rps_baja'] ) ) {
			return;
		}
		$s = rps_socio_de_codigo_baja( sanitize_text_field( wp_unslash( $_GET['rps_baja'] ) ) );
		if ( ! $s ) {
			wp_die( 'El enlace no es válido. Escribí a ' . esc_html( rps_ajuste( 'correo_responder' ) ) . ' para dejar de recibir comunicados.', 'REPAE', array( 'response' => 400 ) );
		}
		$metodo = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		// Baja en un clic desde el programa de correo (RFC 8058).
		if ( 'POST' === $metodo && isset( $_POST['List-Unsubscribe'] ) ) {
			rps_baja_aplicar( $s, 0 );
			status_header( 200 );
			exit;
		}
		$msg = '';
		if ( 'POST' === $metodo && isset( $_POST['rps_baja_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rps_baja_nonce'] ) ), 'rps_baja_' . $s->id ) ) {
			$valor = empty( $_POST['volver'] ) ? 0 : 1;
			rps_baja_aplicar( $s, $valor );
			$s   = rps_obtener( $s->id );
			$msg = $valor ? 'Listo: vas a volver a recibir los comunicados informativos.' : 'Listo: no vas a recibir más comunicados informativos.';
		}
		$suscrito = (int) $s->acepta_comunicaciones;
		$html     = '<h1 style="font-size:22px">Comunicados de la REPAE</h1>';
		if ( $msg ) {
			$html .= '<p style="background:#eef7ee;border-left:4px solid #2e7d32;padding:10px 14px">' . esc_html( $msg ) . '</p>';
		}
		$html .= '<p>' . esc_html( $s->nombre ) . ' (' . esc_html( $s->email ) . ')</p>';
		$html .= $suscrito
			? '<p>Recibís los comunicados informativos de la red: noticias, eventos y oportunidades.</p>'
			: '<p>No recibís los comunicados informativos.</p>';
		$html .= '<p style="color:#555">Los avisos administrativos (cuotas, asambleas y cambios en tu membresía) se envían siempre a socias y socios.</p>';
		$html .= '<form method="post">' . wp_nonce_field( 'rps_baja_' . $s->id, 'rps_baja_nonce', false, false )
			. ( $suscrito
				? '<button style="padding:10px 18px;background:#d9534f;color:#fff;border:0;border-radius:4px;cursor:pointer">No quiero recibir más comunicados informativos</button>'
				: '<input type="hidden" name="volver" value="1"><button style="padding:10px 18px;background:#2b3a67;color:#fff;border:0;border-radius:4px;cursor:pointer">Volver a recibirlos</button>' )
			. '</form>';
		wp_die( $html, 'Comunicados de la REPAE', array( 'response' => 200 ) );
	},
	1
);

function rps_baja_aplicar( $s, $valor ) {
	if ( (int) $s->acepta_comunicaciones === (int) $valor ) {
		return;
	}
	rps_actualizar( (int) $s->id, array( 'acepta_comunicaciones' => (int) $valor ) );
	rps_registrar( (int) $s->id, 'comunicaciones', $valor ? 'Vuelve a recibir comunicados informativos' : 'Pide no recibir comunicados informativos' );
}

/* ---------------------------------------------------------------------------
 * Avisos de entrega de Brevo (webhook)
 * ------------------------------------------------------------------------- */

function rps_clave_webhook() {
	$c = get_option( 'rps_webhook_clave' );
	if ( ! $c ) {
		$c = wp_generate_password( 32, false );
		update_option( 'rps_webhook_clave', $c, false );
	}
	return $c;
}

function rps_url_webhook() {
	return add_query_arg( 'clave', rps_clave_webhook(), rest_url( 'repae/v1/brevo' ) );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'repae/v1',
			'/brevo',
			array(
				'methods'             => 'POST',
				'permission_callback' => function ( WP_REST_Request $r ) {
					return hash_equals( rps_clave_webhook(), (string) $r->get_param( 'clave' ) );
				},
				'callback'            => 'rps_webhook_brevo',
			)
		);
	}
);

/**
 * Brevo informa entregas, aperturas, rebotes, spam y bajas. Se asocian al último
 * comunicado enviado a ese correo en los 14 días previos.
 */
function rps_webhook_brevo( WP_REST_Request $r ) {
	global $wpdb;
	$ev    = $r->get_json_params();
	$lista = isset( $ev[0] ) ? $ev : array( $ev );
	$mapa  = array(
		'delivered'     => 'entregado',
		'opened'        => 'abierto',
		'unique_opened' => 'abierto',
		'click'         => 'abierto',
		'soft_bounce'   => 'rebote_temporal',
		'hard_bounce'   => 'rebote',
		'invalid_email' => 'rebote',
		'blocked'       => 'bloqueado',
		'spam'          => 'spam',
		'unsubscribed'  => 'baja',
	);
	$rango = array( 'entregado' => 1, 'rebote_temporal' => 1, 'abierto' => 2, 'rebote' => 3, 'bloqueado' => 3, 'spam' => 3, 'baja' => 3 );
	$n     = 0;
	foreach ( $lista as $e ) {
		$tipo  = $mapa[ $e['event'] ?? '' ] ?? null;
		$email = strtolower( sanitize_email( $e['email'] ?? '' ) );
		if ( ! $tipo || ! $email ) {
			continue;
		}
		$d = $wpdb->get_row( $wpdb->prepare( 'SELECT id, entrega, socio_id, envio_id FROM ' . rps_tabla( 'envios_dest' ) . " WHERE email = %s AND estado = 'enviado' AND enviado_at >= %s ORDER BY enviado_at DESC LIMIT 1", $email, wp_date( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS ) ) );
		if ( $d && ( $rango[ $tipo ] >= ( $rango[ $d->entrega ] ?? 0 ) ) ) {
			$wpdb->update( rps_tabla( 'envios_dest' ), array( 'entrega' => $tipo ), array( 'id' => $d->id ) );
		}
		$socio_id = $d->socio_id ?? $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . rps_tabla( 'socios' ) . ' WHERE email = %s LIMIT 1', $email ) );
		if ( $socio_id && in_array( $tipo, array( 'rebote', 'bloqueado', 'spam' ), true ) ) {
			rps_registrar( (int) $socio_id, 'correo', sprintf( 'Brevo informa "%s" para %s', $e['event'], $email ) );
		}
		if ( $socio_id && in_array( $tipo, array( 'baja', 'spam' ), true ) ) {
			$s = rps_obtener( (int) $socio_id );
			if ( $s ) {
				rps_baja_aplicar( $s, 0 );
			}
		}
		++$n;
	}
	return new WP_REST_Response( array( 'procesados' => $n ), 200 );
}

/* ---------------------------------------------------------------------------
 * Archivo de comunicados para socios [repae_comunicados]
 * ------------------------------------------------------------------------- */

add_shortcode( 'repae_comunicados', 'rps_shortcode_comunicados' );

function rps_puede_ver_archivo() {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	if ( current_user_can( 'rps_ver' ) ) {
		return true;
	}
	$s = rps_obtener_por_usuario( get_current_user_id() );
	return $s && in_array( $s->estado, array( 'activo', 'por_renovar', 'admitido', 'inactivo' ), true );
}

function rps_shortcode_comunicados() {
	global $wpdb;
	wp_enqueue_style( 'repae-socios' );
	if ( ! is_user_logged_in() ) {
		return '<div class="rps-aviso">El archivo de comunicados es para socias y socios. <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Iniciá sesión</a> para verlo.</div>';
	}
	if ( ! rps_puede_ver_archivo() ) {
		return '<div class="rps-aviso">Tu usuario no está vinculado a una membresía de la REPAE.</div>';
	}
	$te = rps_tabla( 'envios' );
	$id = absint( $_GET['comunicado'] ?? 0 );
	if ( $id ) {
		$e = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $te WHERE id = %d AND publicar = 1 AND estado IN ('enviando','enviado')", $id ) );
		if ( ! $e ) {
			return '<div class="rps-aviso">No encontramos ese comunicado.</div>';
		}
		$s      = rps_obtener_por_usuario( get_current_user_id() );
		$nombre = $s ? $s->nombre : wp_get_current_user()->display_name;
		return '<p><a href="' . esc_url( get_permalink() ) . '">← Todos los comunicados</a></p>'
			. '<article class="rps-comunicado"><h2>' . esc_html( $e->asunto ) . '</h2><p class="rps-nota">' . esc_html( mysql2date( 'j/n/Y', $e->encolado_at ) ) . '</p>'
			. rps_cuerpo_personal( wpautop( wp_kses_post( $e->cuerpo ) ), $nombre ) . '</article>';
	}
	$filas = $wpdb->get_results( "SELECT id, asunto, encolado_at FROM $te WHERE publicar = 1 AND estado IN ('enviando','enviado') ORDER BY encolado_at DESC LIMIT 200" );
	if ( ! $filas ) {
		return '<p>Todavía no hay comunicados publicados.</p>';
	}
	$html = '<table class="rps-lista"><thead><tr><th>Fecha</th><th>Comunicado</th></tr></thead><tbody>';
	foreach ( $filas as $f ) {
		$html .= '<tr><td>' . esc_html( mysql2date( 'j/n/Y', $f->encolado_at ) ) . '</td><td><a href="' . esc_url( add_query_arg( 'comunicado', (int) $f->id, get_permalink() ) ) . '">' . esc_html( $f->asunto ) . '</a></td></tr>';
	}
	return $html . '</tbody></table>';
}
