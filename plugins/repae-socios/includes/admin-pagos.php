<?php
/**
 * Panel de Tesorería: pagos por confirmar, registro de pagos, resumen y exportación.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function rps_pantalla_pagos() {
	if ( ! current_user_can( 'rps_ver' ) ) {
		wp_die( 'Sin permiso.' );
	}
	echo '<div class="wrap">';
	$msg = sanitize_key( $_GET['rps_msg'] ?? '' );
	$txt = array(
		'confirmado' => 'Pago confirmado. El socio recibió la constancia.',
		'confirmado_sc' => 'Pago confirmado sin aviso al socio.',
		'rechazado'  => 'Pago rechazado. El socio recibió el motivo.',
		'registrado' => 'Pago registrado.',
		'error'      => sanitize_text_field( wp_unslash( $_GET['rps_err'] ?? 'No se pudo completar la acción.' ) ),
	);
	if ( isset( $txt[ $msg ] ) ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', 'error' === $msg ? 'error' : 'success', esc_html( $txt[ $msg ] ) );
	}
	if ( ! empty( $_GET['pago'] ) ) {
		rps_pantalla_pago( absint( $_GET['pago'] ) );
	} elseif ( ! empty( $_GET['nuevo'] ) ) {
		rps_pantalla_pago_nuevo( absint( $_GET['socio'] ?? 0 ) );
	} else {
		rps_pantalla_pagos_lista();
	}
	echo '</div>';
}

function rps_pantalla_pagos_lista() {
	global $wpdb;
	$tp     = rps_tabla( 'pagos' );
	$ts     = rps_tabla( 'socios' );
	$estado = sanitize_key( $_GET['estado'] ?? 'en_revision' );
	$anio   = absint( $_GET['anio'] ?? 0 ) ?: rps_anio_actual();
	if ( ! isset( rps_estados_pago()[ $estado ] ) ) {
		$estado = 'en_revision';
	}
	echo '<h1 class="wp-heading-inline">Pagos de cuotas</h1>';
	if ( current_user_can( 'rps_tesoreria' ) ) {
		echo ' <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=rps-pagos&nuevo=1' ) ) . '">Registrar un pago</a>';
	}
	echo ' <a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rps_exportar_pagos&anio=' . $anio ), 'rps_exportar_pagos' ) ) . '">Exportar ' . (int) $anio . ' (CSV)</a><hr class="wp-header-end">';

	$cuentas = $wpdb->get_results( $wpdb->prepare( "SELECT estado, COUNT(*) n FROM $tp WHERE estado = 'en_revision' OR anio = %d GROUP BY estado", $anio ), OBJECT_K );
	$links   = array();
	foreach ( rps_estados_pago() as $k => $l ) {
		$n       = isset( $cuentas[ $k ] ) ? (int) $cuentas[ $k ]->n : 0;
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=rps-pagos&estado=' . $k . '&anio=' . $anio ) ) . '"' . ( $k === $estado ? ' class="current"' : '' ) . '>' . esc_html( $l ) . ' <span class="count">(' . $n . ')</span></a>';
	}
	echo '<ul class="subsubsub"><li>' . implode( ' | </li><li>', $links ) . '</li></ul>';
	echo '<form method="get" style="float:right;margin:6px 0"><input type="hidden" name="page" value="rps-pagos"><input type="hidden" name="estado" value="' . esc_attr( $estado ) . '">Cuota <input type="number" name="anio" value="' . (int) $anio . '" style="width:90px"> <button class="button">Ver</button></form>';

	$filas = 'en_revision' === $estado
		? $wpdb->get_results( "SELECT p.*, s.nombre, s.numero FROM $tp p JOIN $ts s ON s.id = p.socio_id WHERE p.estado = 'en_revision' ORDER BY p.created_at ASC" )
		: $wpdb->get_results( $wpdb->prepare( "SELECT p.*, s.nombre, s.numero FROM $tp p JOIN $ts s ON s.id = p.socio_id WHERE p.estado = %s AND p.anio = %d ORDER BY p.fecha_pago DESC", $estado, $anio ) );

	echo '<table class="wp-list-table widefat fixed striped" style="clear:both"><thead><tr><th>Socio</th><th style="width:110px">Fecha del pago</th><th style="width:120px">Monto</th><th style="width:70px">Cuota</th><th style="width:110px">Medio</th><th style="width:130px">Estado</th></tr></thead><tbody>';
	if ( ! $filas ) {
		echo '<tr><td colspan="6">' . ( 'en_revision' === $estado ? 'No hay pagos por confirmar.' : 'No hay pagos.' ) . '</td></tr>';
	}
	foreach ( $filas as $p ) {
		printf(
			'<tr><td><strong><a href="%s">%s</a></strong>%s</td><td>%s</td><td>%s</td><td>%d</td><td>%s%s</td><td><span class="rps-estado rps-pago-%s">%s</span></td></tr>',
			esc_url( admin_url( 'admin.php?page=rps-pagos&pago=' . (int) $p->id ) ),
			esc_html( $p->nombre ),
			$p->numero ? ' <span class="description">n° ' . (int) $p->numero . '</span>' : '',
			esc_html( mysql2date( 'j/n/Y', $p->fecha_pago ) ),
			esc_html( rps_guaranies( $p->monto ) ),
			(int) $p->anio,
			esc_html( ucfirst( $p->medio ) ),
			$p->comprobante ? ' · comprobante' : '',
			esc_attr( $p->estado ),
			esc_html( rps_estados_pago()[ $p->estado ] ?? $p->estado )
		);
	}
	echo '</tbody></table>';

	// Resumen del año.
	$meses = $wpdb->get_results( $wpdb->prepare( "SELECT MONTH(fecha_pago) m, SUM(monto) t, COUNT(*) n FROM $tp WHERE estado = 'confirmado' AND YEAR(fecha_pago) = %d GROUP BY MONTH(fecha_pago) ORDER BY m", $anio ), OBJECT_K );
	$total = 0;
	$nom   = array( 1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic' );
	$max   = 1;
	foreach ( $meses as $m ) {
		$max = max( $max, (int) $m->t );
	}
	echo '<h2 style="margin-top:28px">Ingresos por cuotas en ' . (int) $anio . ' (pagos confirmados, por fecha de pago)</h2><table class="widefat" style="max-width:720px"><tbody>';
	for ( $i = 1; $i <= 12; $i++ ) {
		$t      = isset( $meses[ $i ] ) ? (int) $meses[ $i ]->t : 0;
		$total += $t;
		printf( '<tr><td style="width:50px">%s</td><td><div style="background:#2271b1;height:12px;width:%d%%"></div></td><td style="width:140px;text-align:right">%s</td></tr>', esc_html( $nom[ $i ] ), (int) round( 100 * $t / $max ), $t ? esc_html( rps_guaranies( $t ) ) : '' );
	}
	echo '<tr><td><strong>Total</strong></td><td></td><td style="text-align:right"><strong>' . esc_html( rps_guaranies( $total ) ) . '</strong></td></tr></tbody></table>';
	$al_dia = 0;
	foreach ( rps_socios_en( array( 'activo', 'por_renovar' ) ) as $s ) {
		if ( rps_estado_cuota( $s, $anio )['completa'] ) {
			++$al_dia;
		}
	}
	echo '<p>Socios con la anualidad ' . (int) $anio . ' completa: <strong>' . (int) $al_dia . '</strong>.</p>';
}

function rps_pantalla_pago( $id ) {
	$p = rps_pago_obtener( $id );
	if ( ! $p ) {
		echo '<p>Pago no encontrado.</p>';
		return;
	}
	$s  = rps_obtener( $p->socio_id );
	$st = rps_estado_cuota( $s, $p->anio );
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=rps-pagos' ) ) . '">&larr; Volver a pagos</a></p>';
	echo '<h1>' . esc_html( rps_guaranies( $p->monto ) ) . ' · ' . esc_html( $s->nombre ) . ' <span class="rps-estado rps-pago-' . esc_attr( $p->estado ) . '">' . esc_html( rps_estados_pago()[ $p->estado ] ) . '</span></h1>';
	echo '<div class="rps-cols"><div>';
	echo '<div class="rps-caja"><h2 style="margin-top:0">Pago</h2><table class="rps-ficha">';
	$cargo = $p->cargado_por ? get_userdata( $p->cargado_por ) : null;
	$rev   = $p->revisado_por ? get_userdata( $p->revisado_por ) : null;
	foreach ( array(
		'Socio'          => '<a href="' . esc_url( admin_url( 'admin.php?page=rps-socios&ver=' . (int) $s->id ) ) . '">' . esc_html( $s->nombre ) . '</a>' . ( $s->numero ? ' (n° ' . (int) $s->numero . ')' : '' ) . ' · ' . esc_html( rps_estado_nombre( $s->estado ) ),
		'Fecha del pago' => esc_html( mysql2date( 'j/n/Y', $p->fecha_pago ) ),
		'Monto'          => esc_html( rps_guaranies( $p->monto ) ),
		'Cuota'          => (int) $p->anio,
		'Medio'          => esc_html( ucfirst( $p->medio ) ),
		'Cargado'        => esc_html( mysql2date( 'j/n/Y H:i', $p->created_at ) . ( $cargo ? ' por ' . $cargo->display_name : '' ) ),
		'Revisado'       => $rev ? esc_html( mysql2date( 'j/n/Y H:i', $p->revisado_at ) . ' por ' . $rev->display_name ) : '',
		'Motivo'         => esc_html( (string) $p->motivo ),
		'Nota'           => esc_html( (string) $p->nota ),
	) as $l => $v ) {
		if ( '' !== (string) $v ) {
			echo '<tr><th>' . esc_html( $l ) . '</th><td>' . $v . '</td></tr>'; // phpcs:ignore
		}
	}
	echo '</table></div>';
	echo '<div class="rps-caja"><h2 style="margin-top:0">Cuota ' . (int) $p->anio . ' del socio</h2><p>' . esc_html( $st['detalle'] ) . ': ' . esc_html( rps_guaranies( $st['requerido'] ) ) . '. Confirmado: ' . esc_html( rps_guaranies( $st['pagado'] ) ) . '. Saldo: ' . esc_html( rps_guaranies( $st['saldo'] ) ) . '.</p></div>';

	if ( 'en_revision' === $p->estado && current_user_can( 'rps_tesoreria' ) ) {
		echo '<div class="rps-caja" style="border-left:4px solid #dba617"><h2 style="margin-top:0">Confirmar</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'rps_pago_' . $p->id );
		echo '<input type="hidden" name="action" value="rps_pago_decision"><input type="hidden" name="id" value="' . (int) $p->id . '"><input type="hidden" name="decision" value="confirmar">';
		echo '<p>Imputar a la cuota <input type="number" name="anio" value="' . (int) $p->anio . '" style="width:90px"> &nbsp; <label><input type="checkbox" name="avisar" value="1" checked> Enviar la constancia al socio</label></p>';
		echo '<p><button class="button button-primary">Confirmar pago</button></p></form>';
		echo '<hr><h2>Rechazar</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'rps_pago_' . $p->id );
		echo '<input type="hidden" name="action" value="rps_pago_decision"><input type="hidden" name="id" value="' . (int) $p->id . '"><input type="hidden" name="decision" value="rechazar">';
		echo '<p><label>Motivo (se envía al socio)<br><textarea name="motivo" rows="2" style="width:100%" required></textarea></label></p>';
		echo '<p><button class="button">Rechazar comprobante</button></p></form></div>';
	}
	echo '</div><div>';
	if ( $p->comprobante ) {
		$url = rps_url_comprobante( $p );
		echo '<div class="rps-caja"><h2 style="margin-top:0">Comprobante</h2>';
		if ( preg_match( '/\.(jpe?g|png|webp)$/i', $p->comprobante ) ) {
			echo '<a href="' . esc_url( $url ) . '" target="_blank"><img src="' . esc_url( $url ) . '" style="max-width:100%;border:1px solid #dcdcde" alt="Comprobante"></a>';
		} else {
			echo '<p><a class="button" href="' . esc_url( $url ) . '" target="_blank">Abrir el PDF</a></p><iframe src="' . esc_url( $url ) . '" style="width:100%;height:520px;border:1px solid #dcdcde"></iframe>';
		}
		echo '<p class="description">' . esc_html( (string) $p->comprobante_nombre ) . '</p></div>';
	} else {
		echo '<div class="rps-caja"><p>Pago registrado por Tesorería, sin comprobante.</p></div>';
	}
	echo '</div></div>';
}

function rps_pantalla_pago_nuevo( $socio_id ) {
	if ( ! current_user_can( 'rps_tesoreria' ) ) {
		wp_die( 'Solo Tesorería registra pagos.' );
	}
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=rps-pagos' ) ) . '">&larr; Volver a pagos</a></p><h1>Registrar un pago</h1>';
	echo '<p>Para pagos en efectivo o transferencias que no llegaron por Mi cuenta.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'rps_pago_nuevo' );
	echo '<input type="hidden" name="action" value="rps_pago_nuevo"><table class="form-table">';
	echo '<tr><th>Socio</th><td><select name="socio" required><option value="">Elegir</option>';
	foreach ( rps_socios_en( array( 'admitido', 'activo', 'por_renovar', 'inactivo' ) ) as $s ) {
		echo '<option value="' . (int) $s->id . '"' . selected( $socio_id, (int) $s->id, false ) . '>' . esc_html( $s->nombre . ( $s->numero ? ' (n° ' . $s->numero . ')' : '' ) . ' · ' . rps_estado_nombre( $s->estado ) ) . '</option>';
	}
	echo '</select></td></tr>';
	echo '<tr><th>Monto (Gs.)</th><td><input type="number" name="monto" min="1000" step="1" required></td></tr>';
	echo '<tr><th>Fecha del pago</th><td><input type="date" name="fecha_pago" max="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" required></td></tr>';
	echo '<tr><th>Cuota</th><td><input type="number" name="anio" value="' . (int) rps_anio_actual() . '" style="width:90px"></td></tr>';
	echo '<tr><th>Medio</th><td><select name="medio"><option value="efectivo">Efectivo</option><option value="transferencia">Transferencia</option><option value="deposito">Depósito</option></select></td></tr>';
	echo '<tr><th>Nota</th><td><input class="regular-text" name="nota"></td></tr>';
	echo '<tr><th></th><td><label><input type="checkbox" name="avisar" value="1" checked> Enviar la constancia al socio</label></td></tr>';
	echo '</table><p><button class="button button-primary">Registrar y confirmar</button></p></form>';
}

add_action(
	'admin_post_rps_pago_decision',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! current_user_can( 'rps_tesoreria' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_pago_' . $id );
		$avisar = ! empty( $_POST['avisar'] );
		if ( 'confirmar' === ( $_POST['decision'] ?? '' ) ) {
			$r   = rps_confirmar_pago( $id, absint( $_POST['anio'] ?? 0 ) ?: null, $avisar );
			$msg = $avisar ? 'confirmado' : 'confirmado_sc';
		} else {
			$r   = rps_rechazar_pago( $id, sanitize_textarea_field( wp_unslash( $_POST['motivo'] ?? '' ) ) );
			$msg = 'rechazado';
		}
		$args = array( 'page' => 'rps-pagos', 'pago' => $id, 'rps_msg' => is_wp_error( $r ) ? 'error' : $msg );
		if ( is_wp_error( $r ) ) {
			$args['rps_err'] = rawurlencode( $r->get_error_message() );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
);

add_action(
	'admin_post_rps_pago_nuevo',
	function () {
		if ( ! current_user_can( 'rps_tesoreria' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_pago_nuevo' );
		$s = rps_obtener( absint( $_POST['socio'] ?? 0 ) );
		$r = $s ? rps_cargar_pago(
			$s,
			array(
				'monto'      => absint( $_POST['monto'] ?? 0 ),
				'fecha_pago' => sanitize_text_field( wp_unslash( $_POST['fecha_pago'] ?? '' ) ),
				'anio'       => absint( $_POST['anio'] ?? 0 ),
				'medio'      => sanitize_key( $_POST['medio'] ?? 'efectivo' ),
				'nota'       => sanitize_text_field( wp_unslash( $_POST['nota'] ?? '' ) ),
			)
		) : new WP_Error( 'rps', 'Elegí el socio.' );
		if ( ! is_wp_error( $r ) ) {
			$c = rps_confirmar_pago( $r, null, ! empty( $_POST['avisar'] ) );
			if ( is_wp_error( $c ) ) {
				$r = $c;
			}
		}
		$args = is_wp_error( $r )
			? array( 'page' => 'rps-pagos', 'nuevo' => 1, 'rps_msg' => 'error', 'rps_err' => rawurlencode( $r->get_error_message() ) )
			: array( 'page' => 'rps-pagos', 'pago' => $r, 'rps_msg' => 'registrado' );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
);

add_action(
	'admin_post_rps_exportar_pagos',
	function () {
		if ( ! current_user_can( 'rps_ver' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_exportar_pagos' );
		global $wpdb;
		$anio  = absint( $_GET['anio'] ?? 0 ) ?: rps_anio_actual();
		$filas = $wpdb->get_results( $wpdb->prepare( 'SELECT p.*, s.nombre, s.numero, s.ruc, s.cedula FROM ' . rps_tabla( 'pagos' ) . ' p JOIN ' . rps_tabla( 'socios' ) . ' s ON s.id = p.socio_id WHERE p.anio = %d ORDER BY p.fecha_pago', $anio ) );
		rps_registrar( 0, 'exportacion', "Exportación de pagos $anio, " . count( $filas ) . ' filas' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="pagos-repae-' . $anio . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'pago', 'fecha_pago', 'socio_numero', 'socio', 'cedula', 'ruc', 'cuota', 'monto', 'medio', 'estado', 'confirmado_el', 'nota' ), ';' );
		foreach ( $filas as $p ) {
			fputcsv( $out, array( $p->id, $p->fecha_pago, $p->numero, $p->nombre, $p->cedula, $p->ruc, $p->anio, $p->monto, $p->medio, rps_estados_pago()[ $p->estado ] ?? $p->estado, $p->revisado_at, $p->nota ), ';' );
		}
		fclose( $out );
		exit;
	}
);

/**
 * Excepción de pago aprobada por la Comisión (desde la ficha del socio).
 */
add_action(
	'admin_post_rps_excepcion',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! current_user_can( 'rps_gestionar' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_excepcion_' . $id );
		$anio = ! empty( $_POST['quitar'] ) ? null : ( absint( $_POST['anio'] ?? 0 ) ?: rps_anio_actual() );
		$mot  = sanitize_textarea_field( wp_unslash( $_POST['motivo'] ?? '' ) );
		rps_actualizar( $id, array( 'excepcion_anio' => $anio, 'excepcion_motivo' => $anio ? $mot : null ) );
		rps_registrar( $id, 'excepcion', $anio ? "Excepción de pago aprobada por la Comisión para la cuota $anio. $mot" : 'Excepción de pago retirada' );
		wp_safe_redirect( add_query_arg( array( 'page' => 'rps-socios', 'ver' => $id, 'rps_msg' => 'guardado' ), admin_url( 'admin.php' ) ) );
		exit;
	}
);

/**
 * Cajas de la ficha del socio: pagos y excepción.
 */
function rps_cajas_ficha_pagos( $s ) {
	$anio = rps_anio_actual();
	$st   = rps_estado_cuota( $s, $anio );
	echo '<div class="rps-caja"><h2 style="margin-top:0">Pagos</h2>';
	echo '<p>' . esc_html( $st['detalle'] ) . ': ' . esc_html( rps_guaranies( $st['requerido'] ) ) . '. Confirmado: <strong>' . esc_html( rps_guaranies( $st['pagado'] ) ) . '</strong>' . ( $st['completa'] ? ' (completa)' : '. Saldo: ' . esc_html( rps_guaranies( $st['saldo'] ) ) ) . '.</p>';
	$pagos = rps_pagos_socio( $s->id );
	if ( $pagos ) {
		echo '<table class="widefat striped"><tbody>';
		foreach ( $pagos as $p ) {
			printf( '<tr><td>%s</td><td>Cuota %d</td><td>%s</td><td><a href="%s">%s</a></td></tr>', esc_html( mysql2date( 'j/n/Y', $p->fecha_pago ) ), (int) $p->anio, esc_html( rps_guaranies( $p->monto ) ), esc_url( admin_url( 'admin.php?page=rps-pagos&pago=' . (int) $p->id ) ), esc_html( rps_estados_pago()[ $p->estado ] ) );
		}
		echo '</tbody></table>';
	}
	if ( current_user_can( 'rps_tesoreria' ) && ! in_array( $s->estado, array( 'postulante', 'rechazado', 'baja' ), true ) ) {
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=rps-pagos&nuevo=1&socio=' . (int) $s->id ) ) . '">Registrar un pago</a></p>';
	}
	if ( in_array( $s->estado, array( 'activo', 'por_renovar' ), true ) && $s->numero ) {
		echo '<p><a target="_blank" href="' . esc_url( add_query_arg( array( 'rps_constancia' => 1, 'socio' => (int) $s->id ), home_url( '/' ) ) ) . '">Constancia de membresía</a></p>';
	}
	echo '</div>';

	if ( current_user_can( 'rps_gestionar' ) && in_array( $s->estado, array( 'activo', 'por_renovar' ), true ) ) {
		echo '<div class="rps-caja"><h2 style="margin-top:0">Excepción de pago</h2>';
		if ( (int) $s->excepcion_anio ) {
			echo '<p>Aprobada para la cuota ' . (int) $s->excepcion_anio . '. ' . esc_html( (string) $s->excepcion_motivo ) . '</p>';
		} else {
			echo '<p class="description">Si la Comisión aprueba facilidades, el socio no pasa a inactivo en el corte del ' . esc_html( rps_dia_mes( rps_ajuste( 'fecha_corte' ) ) ) . '.</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'rps_excepcion_' . $s->id );
		echo '<input type="hidden" name="action" value="rps_excepcion"><input type="hidden" name="id" value="' . (int) $s->id . '">';
		if ( (int) $s->excepcion_anio ) {
			echo '<button class="button" name="quitar" value="1">Retirar la excepción</button>';
		} else {
			echo 'Cuota <input type="number" name="anio" value="' . (int) $anio . '" style="width:90px"> <input class="regular-text" name="motivo" placeholder="Sesión y condiciones acordadas"> <button class="button">Registrar excepción</button>';
		}
		echo '</form></div>';
	}
}
