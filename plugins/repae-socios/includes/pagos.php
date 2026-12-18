<?php
/**
 * Pagos de cuotas: comprobantes del socio, confirmación de Tesorería, pagos en efectivo,
 * cálculo de lo que debe cada socio en el año y estado resultante.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function rps_estados_pago() {
	return array(
		'en_revision' => 'En revisión',
		'confirmado'  => 'Confirmado',
		'rechazado'   => 'Rechazado',
	);
}

/* ---------------------------------------------------------------------------
 * Carpeta privada de comprobantes: fuera de la carpeta pública del sitio.
 * ------------------------------------------------------------------------- */

function rps_dir_privado() {
	$base = dirname( untrailingslashit( ABSPATH ) ) . '/rps-privado/' . sanitize_key( DB_NAME );
	if ( ! wp_mkdir_p( $base ) || ! wp_is_writable( $base ) ) {
		// Respaldo: dentro de uploads, con acceso web bloqueado.
		$base = WP_CONTENT_DIR . '/uploads/rps-privado';
		wp_mkdir_p( $base );
		if ( ! file_exists( $base . '/.htaccess' ) ) {
			file_put_contents( $base . '/.htaccess', "Require all denied\nDeny from all\n" );
		}
	}
	@chmod( $base, 0700 ); // phpcs:ignore
	if ( ! file_exists( $base . '/index.php' ) ) {
		file_put_contents( $base . '/index.php', "<?php // Silencio.\n" );
	}
	return $base;
}

/* ---------------------------------------------------------------------------
 * Datos
 * ------------------------------------------------------------------------- */

function rps_pago_obtener( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'pagos' ) . ' WHERE id = %d', $id ) );
}

function rps_pagos_socio( $socio_id, $anio = null ) {
	global $wpdb;
	$t = rps_tabla( 'pagos' );
	if ( $anio ) {
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE socio_id = %d AND anio = %d ORDER BY fecha_pago DESC, id DESC", $socio_id, $anio ) );
	}
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE socio_id = %d ORDER BY fecha_pago DESC, id DESC", $socio_id ) );
}

function rps_anio_actual() {
	return (int) wp_date( 'Y' );
}

/**
 * Lo que el socio debe y pagó en un año.
 *
 * - Ingreso por primera vez entre julio y diciembre de ese año: cuota del segundo semestre.
 * - Si lo confirmado con fecha de pago hasta el fin del descuento alcanza la cuota con
 *   descuento, la anualidad está completa con ese monto.
 * - Si no, corresponde la cuota anual completa.
 *
 * @return array{requerido:int,pagado:int,en_revision:int,saldo:int,completa:bool,detalle:string,excepcion:bool}
 */
function rps_estado_cuota( $socio, $anio = null, $corte = null ) {
	$anio   = $anio ? (int) $anio : rps_anio_actual();
	$pagos  = rps_pagos_socio( $socio->id, $anio );
	if ( $corte ) {
		$pagos = array_filter( $pagos, fn( $p ) => $p->fecha_pago <= $corte );
	}
	$pagado = 0;
	$revis  = 0;
	$hasta  = $anio . '-' . rps_ajuste( 'cuota_temprana_hasta' );
	$temp   = 0;
	foreach ( $pagos as $p ) {
		if ( 'confirmado' === $p->estado ) {
			$pagado += (int) $p->monto;
			if ( $p->fecha_pago <= $hasta ) {
				$temp += (int) $p->monto;
			}
		} elseif ( 'en_revision' === $p->estado ) {
			$revis += (int) $p->monto;
		}
	}

	$ingreso_semestre = ! $socio->es_reactivacion && $socio->fecha_ingreso
		&& (int) substr( $socio->fecha_ingreso, 0, 4 ) === $anio && (int) substr( $socio->fecha_ingreso, 5, 2 ) >= 7;

	if ( $ingreso_semestre ) {
		$req     = (int) rps_ajuste( 'cuota_segundo_semestre' );
		$detalle = sprintf( 'Cuota de ingreso del segundo semestre %d', $anio );
	} elseif ( $temp >= (int) rps_ajuste( 'cuota_temprana' ) ) {
		$req     = (int) rps_ajuste( 'cuota_temprana' );
		$detalle = sprintf( 'Cuota anual %d con descuento por pago temprano', $anio );
	} else {
		$en_plazo = wp_date( 'Y-m-d' ) <= $hasta && rps_anio_actual() === $anio;
		$req      = (int) rps_ajuste( 'cuota_anual' );
		$detalle  = sprintf( 'Cuota anual %d', $anio );
		if ( $en_plazo ) {
			$detalle .= sprintf( ' (%s si completás el pago hasta el %s)', rps_guaranies( rps_ajuste( 'cuota_temprana' ) ), rps_dia_mes( rps_ajuste( 'cuota_temprana_hasta' ) ) );
		}
	}

	return array(
		'anio'        => $anio,
		'requerido'   => $req,
		'pagado'      => $pagado,
		'en_revision' => $revis,
		'saldo'       => max( 0, $req - $pagado ),
		'completa'    => $pagado >= $req && $req > 0,
		'detalle'     => $detalle,
		'excepcion'   => (int) $socio->excepcion_anio === $anio,
	);
}

/**
 * Registra un pago. Si lo carga Tesorería (efectivo o transferencia sin comprobante)
 * puede entrar ya confirmado.
 *
 * @return int|WP_Error id del pago
 */
function rps_cargar_pago( $socio, $datos ) {
	global $wpdb;
	$monto = absint( $datos['monto'] ?? 0 );
	$fecha = (string) ( $datos['fecha_pago'] ?? '' );
	if ( $monto < 1000 ) {
		return new WP_Error( 'rps', 'Indicá el monto en guaraníes.' );
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $fecha ) || $fecha > wp_date( 'Y-m-d' ) ) {
		return new WP_Error( 'rps', 'Indicá la fecha del pago (no puede ser futura).' );
	}
	$fila = array(
		'socio_id'           => (int) $socio->id,
		'anio'               => absint( $datos['anio'] ?? 0 ) ?: (int) substr( $fecha, 0, 4 ),
		'monto'              => $monto,
		'fecha_pago'         => $fecha,
		'medio'              => in_array( $datos['medio'] ?? '', array( 'transferencia', 'efectivo', 'deposito' ), true ) ? $datos['medio'] : 'transferencia',
		'comprobante'        => $datos['comprobante'] ?? null,
		'comprobante_nombre' => $datos['comprobante_nombre'] ?? null,
		'estado'             => 'en_revision',
		'nota'               => $datos['nota'] ?? null,
		'cargado_por'        => get_current_user_id() ?: null,
		'created_at'         => rps_ahora(),
	);
	$wpdb->insert( rps_tabla( 'pagos' ), $fila );
	$id = (int) $wpdb->insert_id;
	if ( ! $id ) {
		return new WP_Error( 'rps', 'No se pudo guardar el pago.' );
	}
	rps_registrar( $socio->id, 'pago', sprintf( 'Pago cargado: %s del %s, cuota %d (%s)', rps_guaranies( $monto ), mysql2date( 'j/n/Y', $fecha ), $fila['anio'], $fila['medio'] ) );
	return $id;
}

function rps_confirmar_pago( $id, $anio = null, $avisar = true ) {
	global $wpdb;
	$p = rps_pago_obtener( $id );
	if ( ! $p || 'confirmado' === $p->estado ) {
		return new WP_Error( 'rps', 'El pago no existe o ya está confirmado.' );
	}
	$datos = array(
		'estado'       => 'confirmado',
		'motivo'       => null,
		'revisado_por' => get_current_user_id() ?: null,
		'revisado_at'  => rps_ahora(),
	);
	if ( $anio ) {
		$datos['anio'] = (int) $anio;
	}
	$wpdb->update( rps_tabla( 'pagos' ), $datos, array( 'id' => $id ) );
	$p = rps_pago_obtener( $id );
	rps_registrar( $p->socio_id, 'pago_confirmado', sprintf( 'Tesorería confirmó %s (cuota %d)', rps_guaranies( $p->monto ), $p->anio ) );

	$antes = rps_obtener( $p->socio_id );
	rps_recalcular_estado( $p->socio_id );
	$socio = rps_obtener( $p->socio_id );
	if ( in_array( $socio->estado, array( 'activo', 'por_renovar' ), true ) ) {
		$c = rps_asegurar_usuario( $socio );
		if ( is_wp_error( $c ) ) {
			rps_registrar( $socio->id, 'error', 'No se pudo crear la cuenta: ' . $c->get_error_message() );
		}
	}
	if ( $avisar ) {
		rps_correo_pago_confirmado( $socio, $p, $antes->estado );
	}
	return true;
}

function rps_rechazar_pago( $id, $motivo, $avisar = true ) {
	global $wpdb;
	$p = rps_pago_obtener( $id );
	if ( ! $p || 'en_revision' !== $p->estado ) {
		return new WP_Error( 'rps', 'Solo se rechaza un pago en revisión.' );
	}
	if ( '' === trim( (string) $motivo ) ) {
		return new WP_Error( 'rps', 'Indicá el motivo: se envía al socio.' );
	}
	$wpdb->update(
		rps_tabla( 'pagos' ),
		array(
			'estado'       => 'rechazado',
			'motivo'       => $motivo,
			'revisado_por' => get_current_user_id() ?: null,
			'revisado_at'  => rps_ahora(),
		),
		array( 'id' => $id )
	);
	rps_registrar( $p->socio_id, 'pago_rechazado', sprintf( 'Tesorería rechazó %s: %s', rps_guaranies( $p->monto ), $motivo ) );
	if ( $avisar ) {
		rps_correo_pago_rechazado( rps_obtener( $p->socio_id ), rps_pago_obtener( $id ) );
	}
	return true;
}

/**
 * Un pago confirmado del año en curso activa a quien estaba admitido, por renovar o inactivo.
 * La anualidad completa solo cuenta para votar en asamblea y para el corte.
 */
function rps_recalcular_estado( $socio_id ) {
	$s = rps_obtener( $socio_id );
	if ( ! $s || ! in_array( $s->estado, array( 'admitido', 'por_renovar', 'inactivo' ), true ) ) {
		return;
	}
	$st = rps_estado_cuota( $s, rps_anio_actual() );
	if ( $st['pagado'] > 0 ) {
		rps_actualizar( $s->id, array( 'estado' => 'activo' ) );
		rps_registrar( $s->id, 'estado', sprintf( 'Estado: %s → Activo (pago confirmado de la cuota %d)', rps_estado_nombre( $s->estado ), $st['anio'] ) );
	}
}

/* ---------------------------------------------------------------------------
 * Socio: carga de comprobante y pedido de facilidades (desde Mi cuenta)
 * ------------------------------------------------------------------------- */

function rps_html_pagos_socio( $socio ) {
	$anio = rps_anio_actual();
	$st   = rps_estado_cuota( $socio, $anio );
	$pct  = $st['requerido'] ? min( 100, round( 100 * $st['pagado'] / $st['requerido'] ) ) : 0;
	$h    = '<div class="rps-bloque" id="pagos"><h3>Cuota ' . (int) $anio . '</h3>';
	$h   .= '<div class="rps-saldo"><p><strong>' . esc_html( $st['detalle'] ) . ':</strong> ' . esc_html( rps_guaranies( $st['requerido'] ) ) . '. Pagado: <strong>' . esc_html( rps_guaranies( $st['pagado'] ) ) . '</strong>';
	if ( $st['saldo'] ) {
		$h .= '. Saldo: <strong>' . esc_html( rps_guaranies( $st['saldo'] ) ) . '</strong>';
	}
	$h .= '.</p><div class="rps-barra"><span style="width:' . (int) $pct . '%"></span></div>';
	if ( $st['en_revision'] ) {
		$h .= '<p class="rps-nota">' . esc_html( rps_guaranies( $st['en_revision'] ) ) . ' en revisión por Tesorería.</p>';
	}
	if ( $st['completa'] ) {
		$h .= '<p class="rps-nota">Anualidad completa: te habilita para votar en la asamblea.</p>';
	} elseif ( $st['pagado'] ) {
		$h .= '<p class="rps-nota">Con la anualidad completa quedás habilitado para votar en la asamblea.</p>';
	}
	$h .= '</div>';

	$pagos = rps_pagos_socio( $socio->id );
	if ( $pagos ) {
		$h .= '<table class="rps-tabla rps-lista"><thead><tr><th>Fecha</th><th>Cuota</th><th>Monto</th><th>Estado</th></tr></thead><tbody>';
		foreach ( $pagos as $p ) {
			$e  = rps_estados_pago()[ $p->estado ] ?? $p->estado;
			$h .= '<tr><td>' . esc_html( mysql2date( 'j/n/Y', $p->fecha_pago ) ) . '</td><td>' . (int) $p->anio . '</td><td>' . esc_html( rps_guaranies( $p->monto ) ) . '</td><td><span class="rps-estado rps-pago-' . esc_attr( $p->estado ) . '">' . esc_html( $e ) . '</span>';
			if ( $p->comprobante ) {
				$h .= ' <a class="rps-ver-comprobante" target="_blank" href="' . esc_url( rps_url_comprobante( $p ) ) . '">ver comprobante</a>';
			}
			if ( 'rechazado' === $p->estado && $p->motivo ) {
				$h .= '<br><small>' . esc_html( $p->motivo ) . '</small>';
			}
			$h .= '</td></tr>';
		}
		$h .= '</tbody></table>';
	}

	if ( ! $st['completa'] && in_array( $socio->estado, array( 'admitido', 'activo', 'por_renovar', 'inactivo' ), true ) ) {
		$h .= '<h4>Datos para el pago</h4>' . rps_datos_bancarios_html();
		$h .= '<form class="rps-form" method="post" enctype="multipart/form-data"><h4>Subir un comprobante</h4>';
		$h .= wp_nonce_field( 'rps_comprobante', 'rps_nonce', true, false ) . '<input type="hidden" name="rps_accion" value="comprobante">';
		$h .= '<p><label for="rps_fecha_pago">Fecha del pago</label><input type="date" id="rps_fecha_pago" name="fecha_pago" max="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" required></p>';
		$h .= '<p><label for="rps_monto">Monto (Gs.)</label><input type="text" inputmode="numeric" id="rps_monto" name="monto" placeholder="' . esc_attr( number_format( $st['saldo'] ?: $st['requerido'], 0, ',', '.' ) ) . '" required></p>';
		$h .= '<p><label for="rps_archivo">Comprobante (imagen o PDF, hasta ' . (int) rps_ajuste( 'comprobante_mb' ) . ' MB)</label><input type="file" id="rps_archivo" name="comprobante" accept=".jpg,.jpeg,.png,.webp,.pdf" required><small>Solo lo ven Tesorería y vos.</small></p>';
		$h .= '<p><button type="submit" class="rps-boton">Enviar a Tesorería</button></p></form>';
	}

	if ( ! $st['completa'] && ! $st['excepcion'] && in_array( $socio->estado, array( 'activo', 'por_renovar' ), true ) ) {
		$h .= '<details class="rps-detalles"><summary>¿Necesitás facilidades de pago?</summary><form class="rps-form" method="post">';
		$h .= wp_nonce_field( 'rps_excepcion', 'rps_nonce', true, false ) . '<input type="hidden" name="rps_accion" value="excepcion">';
		$h .= '<p><label for="rps_exc">Contanos tu situación. La Comisión Directiva lo resuelve con reserva.</label><textarea id="rps_exc" name="mensaje" rows="3" maxlength="1500" required></textarea></p>';
		$h .= '<p><button type="submit" class="rps-boton">Enviar pedido</button></p></form></details>';
	} elseif ( $st['excepcion'] ) {
		$h .= '<p class="rps-nota">La Comisión Directiva aprobó facilidades de pago para tu cuota ' . (int) $anio . '.</p>';
	}
	return str_replace( 'Gs..', 'Gs.', $h . '</div>' );
}

add_action( 'template_redirect', 'rps_procesar_formularios_pago' );

function rps_procesar_formularios_pago() {
	$accion = $_POST['rps_accion'] ?? '';
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! in_array( $accion, array( 'comprobante', 'excepcion' ), true ) ) {
		return;
	}
	$volver = remove_query_arg( 'rps', get_permalink() ?: rps_url_pagina( 'mi_cuenta', '/mi-cuenta/' ) );
	if ( ! is_user_logged_in() || ! wp_verify_nonce( $_POST['rps_nonce'] ?? '', 'rps_' . $accion ) ) {
		wp_safe_redirect( add_query_arg( 'rps', 'sesion', $volver ) );
		exit;
	}
	$socio = rps_obtener_por_usuario( get_current_user_id() );
	if ( ! $socio ) {
		wp_safe_redirect( $volver );
		exit;
	}

	if ( 'excepcion' === $accion ) {
		$msg = sanitize_textarea_field( wp_unslash( $_POST['mensaje'] ?? '' ) );
		if ( '' !== $msg ) {
			rps_registrar( $socio->id, 'excepcion_pedida', 'Pidió facilidades de pago: ' . $msg );
			rps_correo_pedido_excepcion( $socio, $msg );
		}
		wp_safe_redirect( add_query_arg( 'rps', 'excepcion', $volver ) . '#pagos' );
		exit;
	}

	// Comprobante.
	$monto = absint( preg_replace( '/\D/', '', (string) ( $_POST['monto'] ?? '' ) ) );
	$fecha = sanitize_text_field( wp_unslash( $_POST['fecha_pago'] ?? '' ) );
	$f     = $_FILES['comprobante'] ?? null;
	$error = '';
	$max   = max( 1, (int) rps_ajuste( 'comprobante_mb' ) ) * MB_IN_BYTES;
	if ( ! $f || UPLOAD_ERR_OK !== ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
		$error = 'archivo';
	} elseif ( $f['size'] > $max ) {
		$error = 'tamano';
	} else {
		$tipos = array(
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
			'pdf'      => 'application/pdf',
		);
		$chk = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], $tipos );
		if ( empty( $chk['ext'] ) || empty( $chk['type'] ) ) {
			$error = 'tipo';
		}
	}
	if ( ! $error ) {
		$dir    = rps_dir_privado() . '/' . wp_date( 'Y' );
		wp_mkdir_p( $dir );
		$nombre = (int) $socio->id . '-' . wp_generate_password( 20, false, false ) . '.' . $chk['ext'];
		if ( ! move_uploaded_file( $f['tmp_name'], $dir . '/' . $nombre ) ) {
			$error = 'archivo';
		} else {
			chmod( $dir . '/' . $nombre, 0600 );
			$id = rps_cargar_pago(
				$socio,
				array(
					'monto'              => $monto,
					'fecha_pago'         => $fecha,
					'anio'               => rps_anio_actual(),
					'medio'              => 'transferencia',
					'comprobante'        => wp_date( 'Y' ) . '/' . $nombre,
					'comprobante_nombre' => sanitize_file_name( $f['name'] ),
				)
			);
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $dir . '/' . $nombre );
				$error = 'datos';
			} else {
				rps_correo_comprobante_tesoreria( $socio, rps_pago_obtener( $id ) );
			}
		}
	}
	wp_safe_redirect( add_query_arg( 'rps', $error ? 'error_' . $error : 'comprobante', $volver ) . '#pagos' );
	exit;
}

/**
 * Descarga del comprobante: solo Tesorería (y administradores) o el propio socio.
 */
add_action(
	'admin_post_rps_comprobante',
	function () {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'rps_comprobante_' . $id );
		$p = rps_pago_obtener( $id );
		if ( ! $p || ! $p->comprobante ) {
			wp_die( 'Comprobante no encontrado.' );
		}
		$propio = ( $s = rps_obtener_por_usuario( get_current_user_id() ) ) && (int) $s->id === (int) $p->socio_id;
		if ( ! current_user_can( 'rps_tesoreria' ) && ! $propio ) {
			wp_die( 'Sin permiso.' );
		}
		$ruta = realpath( rps_dir_privado() . '/' . $p->comprobante );
		if ( ! $ruta || 0 !== strpos( $ruta, realpath( rps_dir_privado() ) ) || ! is_readable( $ruta ) ) {
			wp_die( 'Archivo no disponible.' );
		}
		$tipo = wp_check_filetype( $ruta );
		nocache_headers();
		header( 'Content-Type: ' . ( $tipo['type'] ?: 'application/octet-stream' ) );
		header( 'Content-Disposition: inline; filename="comprobante-' . (int) $p->id . '.' . $tipo['ext'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . filesize( $ruta ) );
		readfile( $ruta );
		exit;
	}
);

function rps_url_comprobante( $pago ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=rps_comprobante&id=' . (int) $pago->id ), 'rps_comprobante_' . (int) $pago->id );
}
