<?php
/**
 * Lista de socios moderada.
 *
 * Un socio al día escribe a la dirección de la lista (por ejemplo socios@repae.org.py). El sitio
 * lee ese buzón por IMAP cada 5 minutos, guarda el mensaje como comunicado "en moderación" y avisa
 * a los moderadores con un enlace para aprobar o rechazar. Al aprobarse, sale por la cola de
 * comunicados a los socios vigentes, a nombre de quien escribió y con las respuestas dirigidas a esa
 * persona. Los mensajes de quien no es socio vigente se descartan y quedan en la bitácora.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rps_cola_envios', 'rps_lista_leer_buzon', 5 );

function rps_lista_activa() {
	return (bool) rps_ajuste( 'lista_direccion' );
}

/**
 * Correos que moderan: el ajuste, o Secretaría y sus copias.
 *
 * @return string[]
 */
function rps_lista_moderadores() {
	$m = preg_split( '/[\s,;]+/', (string) rps_ajuste( 'lista_moderadores' ), -1, PREG_SPLIT_NO_EMPTY );
	return $m ? array_values( array_filter( $m, 'is_email' ) ) : rps_para_secretaria();
}

/**
 * Quién puede escribir a la lista: socio vigente (correo principal o alternativo) o integrante de la Comisión.
 *
 * @return object|null Socio (o un objeto con nombre y email para la Comisión).
 */
function rps_lista_autor( $email ) {
	global $wpdb;
	$email = strtolower( trim( $email ) );
	$s     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'socios' ) . " WHERE (email = %s OR email_alt = %s) AND estado IN ('activo','por_renovar') LIMIT 1", $email, $email ) );
	if ( $s ) {
		return $s;
	}
	$cd = array_map( 'strtolower', preg_split( '/[\s,;]+/', (string) rps_ajuste( 'lista_comision' ), -1, PREG_SPLIT_NO_EMPTY ) );
	if ( in_array( $email, $cd, true ) ) {
		$s = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'socios' ) . ' WHERE email = %s OR email_alt = %s LIMIT 1', $email, $email ) );
		return $s ?: (object) array( 'id' => null, 'nombre' => $email, 'email' => $email );
	}
	return null;
}

/**
 * Recibe un mensaje ya leído del buzón y lo deja en moderación.
 *
 * @param array $m from_email, from_name, subject, html, text, message_id, headers (array minúsculas), adjuntos (lista de [nombre, datos]).
 * @return array{estado:string, id?:int, motivo?:string}
 */
function rps_lista_recibir( $m ) {
	global $wpdb;
	$de      = strtolower( sanitize_email( $m['from_email'] ?? '' ) );
	$headers = array_change_key_case( (array) ( $m['headers'] ?? array() ) );
	$asunto  = trim( wp_strip_all_tags( (string) ( $m['subject'] ?? '' ) ) );

	// Bucles y respuestas automáticas.
	$propios = array_filter( array( strtolower( (string) rps_ajuste( 'lista_direccion' ) ), strtolower( (string) rps_ajuste( 'correo_responder' ) ), strtolower( (string) apply_filters( 'wp_mail_from', 'wordpress@' . wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ) );
	$auto    = strtolower( (string) ( $headers['auto-submitted'] ?? 'no' ) );
	if ( ! $de || in_array( $de, $propios, true ) || isset( $headers['list-id'] ) || isset( $headers['x-rps-lista'] ) || ( 'no' !== $auto && '' !== $auto )
		|| preg_match( '/^(bulk|junk|list|auto_reply)$/', strtolower( (string) ( $headers['precedence'] ?? '' ) ) ) || preg_match( '/^(mailer-daemon|postmaster|no-?reply)@/', $de ) ) {
		return array( 'estado' => 'ignorado', 'motivo' => 'automático o propio' );
	}
	if ( ! empty( $m['message_id'] ) && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . rps_tabla( 'envios' ) . ' WHERE mensaje_id = %s', $m['message_id'] ) ) ) {
		return array( 'estado' => 'ignorado', 'motivo' => 'ya recibido' );
	}

	$autor = rps_lista_autor( $de );
	if ( ! $autor ) {
		rps_registrar( null, 'lista', sprintf( 'Mensaje de %s a la lista descartado: no es socio vigente. Asunto: %s', $de, $asunto ) );
		return array( 'estado' => 'descartado', 'motivo' => 'no es socio vigente' );
	}

	// Cuerpo: HTML filtrado, o texto convertido a párrafos. Se corta lo citado de mensajes anteriores.
	$html = (string) ( $m['html'] ?? '' );
	if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
		$texto = preg_replace( '/\n(On|El) .{5,200}(wrote|escribió):.*$/s', '', (string) ( $m['text'] ?? '' ) );
		$html  = wpautop( esc_html( trim( $texto ) ) );
	} else {
		$html = preg_replace( '#<div class="gmail_quote.*$#s', '', $html );
		$html = preg_replace( '#<(head|style|script)[^>]*>.*?</\1>#si', '', $html );
		$html = wp_kses_post( $html );
	}
	if ( '' === trim( wp_strip_all_tags( $html ) ) && empty( $m['adjuntos'] ) ) {
		return array( 'estado' => 'descartado', 'motivo' => 'vacío' );
	}

	// Adjuntos: se guardan en una carpeta con nombre al azar y se enlazan al pie del mensaje.
	$enlaces = array();
	$max     = 8 * MB_IN_BYTES;
	foreach ( (array) ( $m['adjuntos'] ?? array() ) as $a ) {
		list( $nombre, $datos ) = $a;
		$nombre = sanitize_file_name( $nombre ?: 'adjunto' );
		$tipo   = wp_check_filetype( $nombre );
		if ( ! $tipo['type'] || strlen( $datos ) > $max ) {
			$enlaces[] = esc_html( $nombre ) . ' (no se adjunta: tipo o tamaño no permitido)';
			continue;
		}
		$up  = wp_upload_dir();
		$dir = $up['basedir'] . '/rps-lista/' . wp_generate_password( 16, false );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/' . $nombre, $datos ); // phpcs:ignore
		$url       = str_replace( $up['basedir'], $up['baseurl'], $dir ) . '/' . rawurlencode( $nombre );
		$enlaces[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $nombre ) . '</a>';
	}
	if ( $enlaces ) {
		$html .= '<p><b>Adjuntos:</b><br>' . implode( '<br>', $enlaces ) . '</p>';
	}

	$nombre = trim( (string) ( $autor->nombre ?: ( $m['from_name'] ?? $de ) ) );
	$id     = rps_envio_guardar(
		array(
			'asunto'           => $asunto ?: '(sin asunto)',
			'cuerpo'           => $html,
			'lista'            => 'vigentes',
			'tipo'             => 'lista',
			'estado'           => 'moderacion',
			'publicar'         => 0,
			'remitente_nombre' => $nombre,
			'remitente_email'  => $de,
			'mensaje_id'       => substr( (string) ( $m['message_id'] ?? '' ), 0, 250 ) ?: null,
		)
	);
	rps_registrar( $autor->id ?: null, 'lista', sprintf( 'Mensaje %d de %s a la lista, en moderación: %s', $id, $de, $asunto ) );
	rps_lista_avisar_moderadores( rps_envio( $id ) );
	return array( 'estado' => 'moderacion', 'id' => $id );
}

/* ---------------------------------------------------------------------------
 * Moderación por enlace firmado (sin iniciar sesión)
 * ------------------------------------------------------------------------- */

function rps_lista_token( $id ) {
	return substr( hash_hmac( 'sha256', 'moderar|' . (int) $id, wp_salt( 'auth' ) ), 0, 20 );
}

function rps_lista_url_moderar( $id ) {
	return add_query_arg( 'rps_moderar', (int) $id . '-' . rps_lista_token( $id ), home_url( '/' ) );
}

function rps_lista_avisar_moderadores( $e ) {
	$n      = count( rps_destinatarios( 'vigentes', 'informativo' ) );
	$cuerpo = '<p><b>' . esc_html( $e->remitente_nombre ) . '</b> (' . esc_html( $e->remitente_email ) . ') escribió a la lista de socios. Si se aprueba, llega a ' . (int) $n . ' socios vigentes.</p>'
		. '<p style="margin:20px 0"><a href="' . esc_url( rps_lista_url_moderar( $e->id ) ) . '" style="background:#d9534f;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-weight:bold;display:inline-block">Revisar y aprobar o rechazar</a></p>'
		. '<p><b>Asunto:</b> ' . esc_html( $e->asunto ) . '</p><div style="border-left:3px solid #e5e7eb;padding-left:12px">' . $e->cuerpo . '</div>';
	rps_enviar( rps_lista_moderadores(), 'Para moderar: ' . $e->asunto, $cuerpo );
}

/**
 * Aprueba (pone en cola) o rechaza un mensaje de la lista.
 */
function rps_lista_moderar( $id, $accion, $motivo = '' ) {
	$e = rps_envio( $id );
	if ( ! $e || 'lista' !== $e->tipo || 'moderacion' !== $e->estado ) {
		return new WP_Error( 'rps', 'Ese mensaje ya fue moderado.' );
	}
	$uid = get_current_user_id() ?: null;
	if ( 'aprobar' === $accion ) {
		rps_envio_guardar( array( 'moderado_por' => $uid, 'moderado_at' => rps_ahora() ), $id );
		$n = rps_envio_encolar( $id );
		rps_enviar( $e->remitente_email, 'Tu mensaje a la lista de socios fue aprobado', '<p>Hola, ' . esc_html( preg_split( '/\s+/', $e->remitente_nombre )[0] ) . ':</p><p>Tu mensaje «' . esc_html( $e->asunto ) . '» fue aprobado y se está enviando a ' . (int) $n . ' socios. Las respuestas te llegan directamente a vos.</p>' );
		return $n;
	}
	rps_envio_guardar( array( 'estado' => 'rechazado', 'moderado_por' => $uid, 'moderado_at' => rps_ahora() ), $id );
	rps_registrar( null, 'lista', sprintf( 'Mensaje %d de %s rechazado en moderación. %s', $id, $e->remitente_email, $motivo ) );
	rps_enviar(
		$e->remitente_email,
		'Sobre tu mensaje a la lista de socios',
		'<p>Hola, ' . esc_html( preg_split( '/\s+/', $e->remitente_nombre )[0] ) . ':</p><p>Tu mensaje «' . esc_html( $e->asunto ) . '» no se reenvió a la lista de socios.</p>'
		. ( $motivo ? '<p>' . esc_html( $motivo ) . '</p>' : '' ) . '<p>Si tenés dudas, respondé a este correo.</p>'
	);
	return 0;
}

add_action(
	'template_redirect',
	function () {
		if ( ! isset( $_GET['rps_moderar'] ) ) {
			return;
		}
		nocache_headers();
		$cod = sanitize_text_field( wp_unslash( $_GET['rps_moderar'] ) );
		if ( ! preg_match( '/^(\d+)-([a-f0-9]{20})$/', $cod, $mm ) || ! hash_equals( rps_lista_token( (int) $mm[1] ), $mm[2] ) ) {
			wp_die( 'El enlace no es válido.', 'Lista de socios', array( 'response' => 400 ) );
		}
		$id  = (int) $mm[1];
		$e   = rps_envio( $id );
		$msg = '';
		// La acción va por POST: los antivirus del correo abren los enlaces y no deben aprobar nada.
		if ( 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) && isset( $_POST['accion'] ) ) {
			$accion = 'aprobar' === $_POST['accion'] ? 'aprobar' : 'rechazar';
			$r      = rps_lista_moderar( $id, $accion, sanitize_text_field( wp_unslash( $_POST['motivo'] ?? '' ) ) );
			$msg    = is_wp_error( $r ) ? $r->get_error_message() : ( 'aprobar' === $accion ? "Aprobado: sale a $r socios en las próximas tandas." : 'Rechazado. Se avisó a quien lo envió.' );
			$e      = rps_envio( $id );
		}
		$est  = rps_estados_envio_publico();
		$html = '<h1 style="font-size:22px">Lista de socios: moderación</h1>';
		if ( $msg ) {
			$html .= '<p style="background:#eef7ee;border-left:4px solid #2e7d32;padding:10px 14px">' . esc_html( $msg ) . '</p>';
		}
		$html .= '<p><b>De:</b> ' . esc_html( $e->remitente_nombre . ' <' . $e->remitente_email . '>' ) . '<br><b>Asunto:</b> ' . esc_html( $e->asunto ) . '<br><b>Estado:</b> ' . esc_html( $est[ $e->estado ] ?? $e->estado ) . '</p>';
		$html .= '<div style="border:1px solid #ddd;padding:12px;border-radius:6px;max-height:420px;overflow:auto">' . wp_kses_post( $e->cuerpo ) . '</div>';
		if ( 'moderacion' === $e->estado ) {
			$html .= '<form method="post" style="margin-top:16px"><button name="accion" value="aprobar" style="padding:10px 18px;background:#2e7d32;color:#fff;border:0;border-radius:4px;cursor:pointer">Aprobar y enviar a los socios</button></form>'
				. '<form method="post" style="margin-top:12px"><input name="motivo" placeholder="Motivo (opcional, se le envía a quien escribió)" style="width:100%;max-width:420px;padding:6px"><br><button name="accion" value="rechazar" style="margin-top:6px;padding:8px 16px;background:#b32d2e;color:#fff;border:0;border-radius:4px;cursor:pointer">Rechazar</button></form>';
		}
		wp_die( $html, 'Lista de socios', array( 'response' => 200 ) ); // phpcs:ignore
	},
	1
);

function rps_estados_envio_publico() {
	return array(
		'moderacion' => 'Esperando moderación',
		'en_cola'    => 'Aprobado, en cola',
		'enviando'   => 'Aprobado, enviándose',
		'enviado'    => 'Enviado',
		'rechazado'  => 'Rechazado',
		'cancelado'  => 'Cancelado',
	);
}

/**
 * Cuerpo y encabezados de un mensaje de la lista: a nombre de quien escribió, respuestas a esa persona.
 *
 * @return array{0:string,1:array}
 */
function rps_lista_armado( $e, $socio_id, $nombre ) {
	$dir   = (string) rps_ajuste( 'lista_direccion' );
	$pie   = '<br>Mensaje de ' . esc_html( $e->remitente_nombre ) . ' a la lista de socios de la REPAE. Responder te comunica solo con esa persona. Para escribir a todos los socios: <a href="mailto:' . esc_attr( $dir ) . '" style="color:#6b7280">' . esc_html( $dir ) . '</a>.';
	$extra = array(
		'responder' => $e->remitente_nombre . ' <' . $e->remitente_email . '>',
		'de_nombre' => $e->remitente_nombre . ' vía REPAE',
		'headers'   => array( 'X-RPS-Lista: 1', 'List-Id: Socios REPAE <socios.repae.org.py>' ),
	);
	if ( $socio_id ) {
		$baja              = rps_url_baja( $socio_id );
		$pie              .= ' <a href="' . esc_url( $baja ) . '" style="color:#6b7280">No quiero recibir más mensajes de la lista</a>.';
		$extra['headers'][] = 'List-Unsubscribe: <' . esc_url_raw( $baja ) . '>';
		$extra['headers'][] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
	}
	$extra['pie'] = $pie;
	return array( $e->cuerpo, $extra );
}

/* ---------------------------------------------------------------------------
 * Recepción por tubería (forwarder de cPanel): el correo crudo llega por la entrada estándar
 * ------------------------------------------------------------------------- */

/**
 * Procesa un correo crudo (RFC 822). Lo escribe como buzón mbox temporal y lo lee con la extensión imap.
 */
function rps_lista_recibir_crudo( $crudo ) {
	if ( ! rps_lista_activa() ) {
		return array( 'estado' => 'ignorado', 'motivo' => 'lista apagada' );
	}
	if ( ! function_exists( 'imap_open' ) ) {
		rps_registrar( null, 'lista', 'No se pudo leer un correo de la lista: falta la extensión imap de PHP.' );
		return array( 'estado' => 'error' );
	}
	$tmp   = tempnam( get_temp_dir(), 'rps-lista' );
	$crudo = preg_replace( '/^(>*From )/m', '>$1', str_replace( "\r\n", "\n", $crudo ) );
	file_put_contents( $tmp, 'From rps-lista ' . gmdate( 'D M j H:i:s Y' ) . "\n" . $crudo . "\n" ); // phpcs:ignore
	$imap = @imap_open( $tmp, '', '', OP_READONLY ); // phpcs:ignore
	if ( ! $imap ) {
		rps_registrar( null, 'lista', 'No se pudo leer un correo de la lista: ' . imap_last_error() );
		imap_errors();
		@unlink( $tmp ); // phpcs:ignore
		return array( 'estado' => 'error' );
	}
	$m = rps_lista_parsear( $imap, 1 );
	imap_close( $imap );
	imap_errors();
	@unlink( $tmp ); // phpcs:ignore
	$r = rps_lista_recibir( $m );
	update_option( 'rps_lista_ultimo', wp_date( 'j/n/Y H:i' ) . ': último correo recibido de ' . ( $m['from_email'] ?: '?' ) . ' (' . $r['estado'] . ')', false );
	return $r;
}

/* ---------------------------------------------------------------------------
 * Lectura del buzón por IMAP
 * ------------------------------------------------------------------------- */

function rps_lista_leer_buzon() {
	if ( ! rps_lista_activa() || ! function_exists( 'imap_open' ) || ! rps_ajuste( 'imap_usuario' ) || ! get_option( 'rps_imap_clave' ) ) {
		return null;
	}
	if ( get_transient( 'rps_lista_leyendo' ) ) {
		return null;
	}
	set_transient( 'rps_lista_leyendo', 1, 240 );
	$caja = sprintf( '{%s:%d/imap/ssl}%s', rps_ajuste( 'imap_servidor' ), (int) rps_ajuste( 'imap_puerto' ), rps_ajuste( 'imap_carpeta' ) ?: 'INBOX' );
	$imap = @imap_open( $caja, rps_ajuste( 'imap_usuario' ), get_option( 'rps_imap_clave' ), 0, 1 ); // phpcs:ignore
	if ( ! $imap ) {
		$err = imap_last_error();
		imap_errors();
		update_option( 'rps_lista_ultimo', wp_date( 'j/n/Y H:i' ) . ': no se pudo abrir el buzón (' . $err . ')', false );
		delete_transient( 'rps_lista_leyendo' );
		return new WP_Error( 'rps', (string) $err );
	}
	$nuevos = imap_search( $imap, 'UNSEEN' ) ?: array();
	$res    = array();
	foreach ( array_slice( $nuevos, 0, 20 ) as $n ) {
		$m     = rps_lista_parsear( $imap, $n );
		$r     = rps_lista_recibir( $m );
		$res[] = $r['estado'];
		imap_setflag_full( $imap, (string) $n, '\\Seen' );
	}
	imap_close( $imap );
	imap_errors();
	$conteo = array();
	foreach ( array_count_values( $res ) as $k => $v ) {
		$conteo[] = "$v $k";
	}
	update_option( 'rps_lista_ultimo', wp_date( 'j/n/Y H:i' ) . ': buzón leído, ' . count( $res ) . ' mensajes nuevos' . ( $conteo ? ' (' . implode( ', ', $conteo ) . ')' : '' ), false );
	delete_transient( 'rps_lista_leyendo' );
	return $res;
}

add_action(
	'admin_post_rps_lista_leer',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'rps_lista_leer' ) ) {
			wp_die( 'Sin permiso.' );
		}
		rps_lista_leer_buzon();
		wp_safe_redirect( admin_url( 'admin.php?page=rps-ajustes' ) );
		exit;
	}
);

function rps_lista_decodificar( $datos, $codificacion ) {
	switch ( (int) $codificacion ) {
		case 3:
			return base64_decode( $datos ); // phpcs:ignore
		case 4:
			return quoted_printable_decode( $datos );
		default:
			return $datos;
	}
}

function rps_lista_a_utf8( $texto, $estructura ) {
	$charset = 'UTF-8';
	foreach ( array_merge( (array) ( $estructura->parameters ?? array() ), (array) ( $estructura->dparameters ?? array() ) ) as $p ) {
		if ( 'charset' === strtolower( $p->attribute ) ) {
			$charset = $p->value;
		}
	}
	return 'UTF-8' === strtoupper( $charset ) ? $texto : (string) @mb_convert_encoding( $texto, 'UTF-8', $charset ); // phpcs:ignore
}

/**
 * Convierte un mensaje IMAP en el arreglo que espera rps_lista_recibir().
 */
function rps_lista_parsear( $imap, $n ) {
	$h    = imap_headerinfo( $imap, $n );
	$crudo = (string) imap_fetchheader( $imap, $n );
	$heads = array();
	foreach ( preg_split( "/\r?\n(?![ \t])/", $crudo ) as $linea ) {
		if ( strpos( $linea, ':' ) ) {
			list( $k, $v )               = explode( ':', $linea, 2 );
			$heads[ strtolower( trim( $k ) ) ] = trim( preg_replace( '/\s+/', ' ', $v ) );
		}
	}
	$de    = $h->from[0] ?? null;
	$m     = array(
		'from_email' => $de ? $de->mailbox . '@' . $de->host : '',
		'from_name'  => $de && isset( $de->personal ) ? iconv_mime_decode( $de->personal, 0, 'UTF-8' ) : '',
		'subject'    => isset( $h->subject ) ? iconv_mime_decode( $h->subject, 0, 'UTF-8' ) : '',
		'message_id' => $h->message_id ?? '',
		'headers'    => $heads,
		'html'       => '',
		'text'       => '',
		'adjuntos'   => array(),
	);
	$est   = imap_fetchstructure( $imap, $n );
	$recorrer = function ( $parte, $num ) use ( &$recorrer, $imap, $n, &$m ) {
		if ( ! empty( $parte->parts ) ) {
			foreach ( $parte->parts as $i => $sub ) {
				$recorrer( $sub, '' === $num ? (string) ( $i + 1 ) : $num . '.' . ( $i + 1 ) );
			}
			return;
		}
		$datos  = rps_lista_decodificar( '' === $num ? imap_body( $imap, $n, FT_PEEK ) : imap_fetchbody( $imap, $n, $num, FT_PEEK ), $parte->encoding ?? 0 );
		$nombre = '';
		foreach ( array_merge( (array) ( $parte->dparameters ?? array() ), (array) ( $parte->parameters ?? array() ) ) as $p ) {
			if ( in_array( strtolower( $p->attribute ), array( 'filename', 'name' ), true ) ) {
				$nombre = iconv_mime_decode( $p->value, 0, 'UTF-8' );
			}
		}
		$sub = strtolower( $parte->subtype ?? '' );
		if ( $nombre || ( ! empty( $parte->disposition ) && 'attachment' === strtolower( $parte->disposition ) ) ) {
			$m['adjuntos'][] = array( $nombre, $datos );
		} elseif ( 0 === (int) $parte->type && 'html' === $sub && '' === $m['html'] ) {
			$m['html'] = rps_lista_a_utf8( $datos, $parte );
		} elseif ( 0 === (int) $parte->type && 'plain' === $sub && '' === $m['text'] ) {
			$m['text'] = rps_lista_a_utf8( $datos, $parte );
		}
	};
	$recorrer( $est, '' );
	return $m;
}
