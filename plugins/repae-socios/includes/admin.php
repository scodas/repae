<?php
/**
 * Panel de administración: padrón, solicitudes, decisiones, exportación y ajustes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/admin-pagos.php';

add_action( 'admin_menu', 'rps_menu' );

function rps_menu() {
	$pend  = count( rps_solicitudes_pendientes() );
	$burbu = $pend ? ' <span class="awaiting-mod">' . (int) $pend . '</span>' : '';
	add_menu_page( 'Socios REPAE', 'Socios' . $burbu, 'rps_ver', 'rps-socios', 'rps_pantalla_socios', 'dashicons-groups', 26 );
	add_submenu_page( 'rps-socios', 'Padrón de socios', 'Padrón', 'rps_ver', 'rps-socios', 'rps_pantalla_socios' );
	add_submenu_page( 'rps-socios', 'Solicitudes pendientes', 'Solicitudes' . $burbu, 'rps_ver', 'rps-socios&estado=postulante', '__return_null' );
	global $wpdb;
	$revision = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . rps_tabla( 'pagos' ) . " WHERE estado = 'en_revision'" );
	$burbu_p  = $revision ? ' <span class="awaiting-mod">' . $revision . '</span>' : '';
	add_submenu_page( 'rps-socios', 'Pagos de cuotas', 'Pagos' . $burbu_p, 'rps_ver', 'rps-pagos', 'rps_pantalla_pagos' );
	add_submenu_page( 'rps-socios', 'Padrón para asamblea', 'Asamblea', 'rps_ver', 'rps-asamblea', 'rps_pantalla_asamblea' );
	add_submenu_page( 'rps-socios', 'Ajustes de socios', 'Ajustes', 'manage_options', 'rps-ajustes', 'rps_pantalla_ajustes' );
}

/**
 * Los roles de Secretaría y Comisión no tienen acceso al resto del escritorio:
 * al entrar a wp-admin van directo al padrón.
 */
add_filter(
	'login_redirect',
	function ( $destino, $pedido, $user ) {
		if ( $user instanceof WP_User && in_array( 'tesoreria_repae', (array) $user->roles, true ) && ! $user->has_cap( 'edit_posts' ) ) {
			return admin_url( 'admin.php?page=rps-pagos' );
		}
		if ( $user instanceof WP_User && in_array( 'secretaria_repae', (array) $user->roles, true ) && ! $user->has_cap( 'edit_posts' ) ) {
			return admin_url( 'admin.php?page=rps-socios' );
		}
		if ( $user instanceof WP_User && array_intersect( array( 'comision_repae', 'presidencia_repae' ), (array) $user->roles ) && ! $user->has_cap( 'edit_posts' ) ) {
			return admin_url( 'admin.php?page=rps-panel' );
		}
		return $destino;
	},
	10,
	3
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( false === strpos( (string) $hook, 'rps-' ) ) {
			return;
		}
		wp_add_inline_style(
			'common',
			'.rps-estado{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;background:#f0f0f1}
			.rps-estado-activo{background:#d1f0d8}.rps-estado-postulante{background:#fff3c4}.rps-estado-admitido{background:#dbe9ff}
			.rps-estado-inactivo,.rps-estado-baja{background:#eee;color:#666}.rps-estado-rechazado{background:#fbdada}
			.rps-ficha th{text-align:left;width:220px;vertical-align:top;padding:4px 8px 4px 0;color:#50575e;font-weight:normal}
			.rps-ficha td{padding:4px 0}.rps-cols{display:flex;gap:24px;flex-wrap:wrap}.rps-cols>div{flex:1;min-width:340px}
			.rps-caja{background:#fff;border:1px solid #dcdcde;padding:12px 16px;margin:12px 0}
			.rps-estado-por_renovar{background:#ffe2c6}.rps-pago-confirmado{background:#d1f0d8}.rps-pago-en_revision{background:#fff3c4}.rps-pago-rechazado{background:#fbdada}
			@media print{#adminmenumain,#wpadminbar,.page-title-action,form,.notice{display:none!important}#wpcontent{margin:0!important}}'
		);
	}
);

function rps_pantalla_socios() {
	if ( ! current_user_can( 'rps_ver' ) ) {
		wp_die( 'Sin permiso.' );
	}
	echo '<div class="wrap">';
	$aviso = sanitize_key( $_GET['rps_msg'] ?? '' );
	$msgs  = array(
		'decision'   => 'Decisión registrada y correo enviado.',
		'decision_sc'=> 'Decisión registrada. No se envió correo.',
		'guardado'   => 'Cambios guardados.',
		'reenviado'  => 'Correo reenviado.',
		'error'      => sanitize_text_field( wp_unslash( $_GET['rps_err'] ?? 'No se pudo completar la acción.' ) ),
	);
	if ( isset( $msgs[ $aviso ] ) ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', 'error' === $aviso ? 'error' : 'success', esc_html( $msgs[ $aviso ] ) );
	}
	if ( ! empty( $_GET['ver'] ) ) {
		rps_pantalla_ficha( absint( $_GET['ver'] ) );
	} else {
		rps_pantalla_lista();
	}
	echo '</div>';
}

function rps_pantalla_lista() {
	global $wpdb;
	$t       = rps_tabla( 'socios' );
	$estado  = sanitize_key( $_GET['estado'] ?? '' );
	$buscar  = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
	$pagina  = max( 1, absint( $_GET['paged'] ?? 1 ) );
	$por_pag = 50;
	$conteo  = rps_contar_por_estado();

	echo '<h1 class="wp-heading-inline">Socios REPAE</h1>';
	echo ' <a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rps_exportar&estado=' . $estado ), 'rps_exportar' ) ) . '">Exportar CSV</a>';
	echo '<hr class="wp-header-end">';

	$pend = rps_solicitudes_pendientes();
	if ( $pend && 'postulante' !== $estado ) {
		echo '<div class="notice notice-warning"><p><strong>' . count( $pend ) . ' solicitud(es) esperan la decisión de la Comisión Directiva.</strong> <a href="' . esc_url( admin_url( 'admin.php?page=rps-socios&estado=postulante' ) ) . '">Ver solicitudes</a></p></div>';
	}

	$links = array( '<a href="' . esc_url( admin_url( 'admin.php?page=rps-socios' ) ) . '"' . ( '' === $estado ? ' class="current"' : '' ) . '>Todos <span class="count">(' . array_sum( $conteo ) . ')</span></a>' );
	foreach ( rps_estados() as $k => $l ) {
		if ( ! $conteo[ $k ] && $k !== $estado ) {
			continue;
		}
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=rps-socios&estado=' . $k ) ) . '"' . ( $k === $estado ? ' class="current"' : '' ) . '>' . esc_html( $l ) . ' <span class="count">(' . (int) $conteo[ $k ] . ')</span></a>';
	}
	echo '<ul class="subsubsub"><li>' . implode( ' | </li><li>', $links ) . '</li></ul>';

	echo '<form method="get" style="float:right;margin:8px 0"><input type="hidden" name="page" value="rps-socios">';
	if ( $estado ) {
		echo '<input type="hidden" name="estado" value="' . esc_attr( $estado ) . '">';
	}
	echo '<input type="search" name="s" value="' . esc_attr( $buscar ) . '" placeholder="Nombre, correo, cédula o RUC"> <button class="button">Buscar</button></form>';

	$where  = array( '1=1' );
	$params = array();
	if ( $estado && isset( rps_estados()[ $estado ] ) ) {
		$where[]  = 'estado = %s';
		$params[] = $estado;
	}
	if ( $buscar ) {
		$like     = '%' . $wpdb->esc_like( $buscar ) . '%';
		$where[]  = '(nombre LIKE %s OR email LIKE %s OR email_alt LIKE %s OR cedula LIKE %s OR ruc LIKE %s OR institucion LIKE %s)';
		$params   = array_merge( $params, array( $like, $like, $like, $like, $like, $like ) );
	}
	$sql_w = implode( ' AND ', $where );
	$orden = 'postulante' === $estado ? 'fecha_solicitud ASC' : 'numero IS NULL, numero ASC, nombre ASC';
	$total = (int) $wpdb->get_var( $params ? $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $sql_w", $params ) : "SELECT COUNT(*) FROM $t WHERE $sql_w" );
	$sql   = "SELECT * FROM $t WHERE $sql_w ORDER BY $orden LIMIT %d OFFSET %d";
	$filas = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, array( $por_pag, ( $pagina - 1 ) * $por_pag ) ) ) );

	echo '<table class="wp-list-table widefat fixed striped" style="clear:both"><thead><tr>'
		. '<th style="width:50px">N°</th><th>Nombre</th><th>Correo</th><th>Institución</th><th style="width:150px">Estado</th><th style="width:90px">Ingreso</th><th style="width:120px">Solicitud</th>'
		. '</tr></thead><tbody>';
	if ( ! $filas ) {
		echo '<tr><td colspan="7">No hay registros.</td></tr>';
	}
	foreach ( $filas as $s ) {
		$url    = admin_url( 'admin.php?page=rps-socios&ver=' . (int) $s->id );
		$marcas = '';
		if ( 'postulante' === $s->estado ) {
			$marcas = $s->email_verificado_at ? ' <span title="Correo confirmado">✓</span>' : ' <em>(sin confirmar correo)</em>';
		}
		if ( $s->es_reactivacion && 'postulante' === $s->estado ) {
			$marcas .= ' <em>reactivación</em>';
		}
		printf(
			'<tr><td>%s</td><td><strong><a href="%s">%s</a></strong>%s</td><td>%s</td><td>%s</td><td><span class="rps-estado rps-estado-%s">%s</span></td><td>%s</td><td>%s</td></tr>',
			$s->numero ? (int) $s->numero : '',
			esc_url( $url ),
			esc_html( $s->nombre ),
			( $s->fundador ? ' <span title="Socio fundador">★</span>' : '' ) . $marcas,
			esc_html( $s->email ),
			esc_html( (string) $s->institucion ),
			esc_attr( $s->estado ),
			esc_html( rps_estado_nombre( $s->estado ) ),
			$s->anio_ingreso ? (int) $s->anio_ingreso : '',
			$s->fecha_solicitud ? esc_html( mysql2date( 'j/n/Y', $s->fecha_solicitud ) ) : ''
		);
	}
	echo '</tbody></table>';

	$paginas = (int) ceil( $total / $por_pag );
	if ( $paginas > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $pagina,
				'total'   => $paginas,
			)
		) . '</div></div>';
	}
}

function rps_pantalla_ficha( $id ) {
	$s = rps_obtener( $id );
	if ( ! $s ) {
		echo '<p>Registro no encontrado.</p>';
		return;
	}
	$gestiona = current_user_can( 'rps_gestionar' );
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=rps-socios' ) ) . '">&larr; Volver al padrón</a></p>';
	echo '<h1>' . esc_html( $s->nombre ) . ' <span class="rps-estado rps-estado-' . esc_attr( $s->estado ) . '">' . esc_html( rps_estado_nombre( $s->estado ) ) . '</span></h1>';

	// Decisión de la Comisión.
	if ( 'postulante' === $s->estado && $gestiona ) {
		echo '<div class="rps-caja" style="border-left:4px solid #dba617"><h2 style="margin-top:0">Registrar la decisión de la Comisión Directiva</h2>';
		if ( ! $s->email_verificado_at ) {
			echo '<p><strong>Atención:</strong> la persona todavía no confirmó su correo. Podés registrar la decisión igual, pero conviene esperar o reenviar la confirmación.</p>';
		}
		if ( $s->es_reactivacion ) {
			echo '<p>Es un <strong>exsocio que pide reactivarse</strong>' . ( $s->numero ? ' (conserva el número ' . (int) $s->numero . ')' : '' ) . '. Le corresponde la anualidad completa.</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'rps_decision_' . $s->id );
		echo '<input type="hidden" name="action" value="rps_decision"><input type="hidden" name="id" value="' . (int) $s->id . '">';
		echo '<p><label><input type="radio" name="decision" value="aprobada" required> Aprobada</label> &nbsp; <label><input type="radio" name="decision" value="rechazada"> No aprobada</label></p>';
		echo '<p><label>Fecha de la sesión <input type="date" name="fecha_sesion" required value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label></p>';
		echo '<p><label>Observación interna (no se envía al postulante)<br><textarea name="motivo" rows="2" style="width:100%;max-width:600px"></textarea></label></p>';
		echo '<p><label><input type="checkbox" name="avisar" value="1" checked> Enviar el correo al postulante</label></p>';
		echo '<p><button class="button button-primary">Registrar decisión</button></p></form></div>';
	}

	echo '<div class="rps-cols"><div>';
	echo '<div class="rps-caja"><h2 style="margin-top:0">Datos</h2><table class="rps-ficha">';
	$filas = array(
		'Número de socio'      => $s->numero,
		'Correo'               => $s->email,
		'Correo alternativo'   => $s->email_alt,
		'Cédula'               => $s->cedula,
		'RUC'                  => $s->ruc,
		'Celular'              => $s->celular,
		'País'                 => $s->pais,
		'Institución'          => $s->institucion,
		'Tipo de institución'  => $s->tipo_institucion,
		'Formación'            => $s->formacion,
		'Ocupación'            => $s->ocupacion,
		'Especialización'      => $s->especializacion,
		'Vínculo con la evaluación' => rps_lista_legible( $s->vinculo, rps_opciones_vinculo() ),
		'Intereses'            => rps_lista_legible( $s->intereses, rps_opciones_intereses() ),
		'Motivación'           => $s->motivacion,
		'Año de ingreso'       => $s->anio_ingreso,
		'Fecha de ingreso'     => $s->fecha_ingreso ? mysql2date( 'j/n/Y', $s->fecha_ingreso ) : '',
		'Socio fundador'       => $s->fundador ? 'Sí' : '',
		'Solicitud'            => $s->fecha_solicitud ? mysql2date( 'j/n/Y H:i', $s->fecha_solicitud ) : '',
		'Correo confirmado'    => $s->email_verificado_at ? mysql2date( 'j/n/Y H:i', $s->email_verificado_at ) : 'No',
		'Sesión de la Comisión'=> $s->fecha_sesion ? mysql2date( 'j/n/Y', $s->fecha_sesion ) : '',
		'Observación de la decisión' => $s->decision_motivo,
		'Publica en el Directorio' => $s->autoriza_directorio ? 'Autoriza' : 'No autoriza',
		'Comunicaciones informativas' => $s->acepta_comunicaciones ? 'Acepta' : 'No acepta',
		'Aceptó aviso y código' => $s->acepta_aviso_at ? mysql2date( 'j/n/Y H:i', $s->acepta_aviso_at ) : '',
		'Origen del registro'  => $s->origen,
	);
	foreach ( $filas as $l => $v ) {
		if ( '' === (string) $v ) {
			continue;
		}
		echo '<tr><th>' . esc_html( $l ) . '</th><td>' . nl2br( esc_html( (string) $v ) ) . '</td></tr>';
	}
	if ( $s->user_id ) {
		$u = get_user_by( 'id', $s->user_id );
		if ( $u ) {
			$enlace = current_user_can( 'edit_users' ) ? '<a href="' . esc_url( get_edit_user_link( $u->ID ) ) . '">' . esc_html( $u->user_login ) . '</a>' : esc_html( $u->user_login );
			echo '<tr><th>Usuario del sitio</th><td>' . $enlace . '</td></tr>';
		}
	}
	echo '</table></div>';

	if ( $s->notas ) {
		echo '<div class="rps-caja"><h2 style="margin-top:0">Notas</h2><p>' . nl2br( esc_html( $s->notas ) ) . '</p></div>';
	}
	echo '</div><div>';

	if ( ! in_array( $s->estado, array( 'postulante', 'rechazado' ), true ) ) {
		rps_cajas_ficha_pagos( $s );
	}
	if ( $gestiona ) {
		rps_formulario_edicion( $s );
	}

	echo '<div class="rps-caja"><h2 style="margin-top:0">Bitácora</h2>';
	$bit = rps_bitacora( $s->id );
	if ( ! $bit ) {
		echo '<p>Sin movimientos.</p>';
	} else {
		echo '<table class="widefat striped"><tbody>';
		foreach ( $bit as $b ) {
			$actor = $b->actor_id ? get_userdata( $b->actor_id ) : null;
			printf(
				'<tr><td style="width:120px">%s</td><td style="width:110px">%s</td><td>%s<br><small>%s</small></td></tr>',
				esc_html( mysql2date( 'j/n/Y H:i', $b->created_at ) ),
				esc_html( $b->accion ),
				esc_html( (string) $b->detalle ),
				esc_html( $actor ? $actor->display_name : 'Sistema o el propio socio' )
			);
		}
		echo '</tbody></table>';
	}
	echo '</div></div></div>';
}

function rps_formulario_edicion( $s ) {
	echo '<div class="rps-caja"><h2 style="margin-top:0">Gestionar</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'rps_editar_' . $s->id );
	echo '<input type="hidden" name="action" value="rps_editar"><input type="hidden" name="id" value="' . (int) $s->id . '">';
	echo '<table class="form-table" role="presentation">';
	$estados = rps_estados();
	if ( 'postulante' !== $s->estado ) {
		echo '<tr><th>Estado</th><td><select name="estado">';
		foreach ( $estados as $k => $l ) {
			if ( 'postulante' === $k ) {
				continue;
			}
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s->estado, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select><p class="description">El estado lo calculan los pagos y el ciclo anual. Cambialo a mano solo para corregir o registrar una baja.</p></td></tr>';
	}
	$campos = array(
		'nombre'      => 'Nombre',
		'email'       => 'Correo',
		'email_alt'   => 'Correo alternativo',
		'cedula'      => 'Cédula',
		'ruc'         => 'RUC',
		'celular'     => 'Celular',
		'pais'        => 'País',
		'institucion' => 'Institución',
	);
	foreach ( $campos as $k => $l ) {
		echo '<tr><th><label for="rps_e_' . esc_attr( $k ) . '">' . esc_html( $l ) . '</label></th><td><input class="regular-text" id="rps_e_' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $s->$k ) . '"></td></tr>';
	}
	echo '<tr><th>Año de ingreso</th><td><input type="number" name="anio_ingreso" min="2010" max="2100" value="' . esc_attr( (string) $s->anio_ingreso ) . '"></td></tr>';
	echo '<tr><th>Directorio</th><td><label><input type="checkbox" name="autoriza_directorio" value="1"' . checked( (int) $s->autoriza_directorio, 1, false ) . '> Publicar su ficha mientras esté activo</label></td></tr>';
	echo '<tr><th>Notas internas</th><td><textarea name="notas" rows="3" class="large-text">' . esc_textarea( (string) $s->notas ) . '</textarea></td></tr>';
	echo '</table><p><button class="button button-primary">Guardar cambios</button></p></form>';

	$acciones = array();
	if ( 'postulante' === $s->estado && ! $s->email_verificado_at ) {
		$acciones['verificacion'] = 'Reenviar el correo de confirmación';
	}
	if ( in_array( $s->estado, array( 'admitido', 'activo', 'por_renovar' ), true ) ) {
		$acciones['bienvenida'] = 'Reenviar la bienvenida (cuota, acceso y Directorio)';
	}
	foreach ( $acciones as $tipo => $texto ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">';
		wp_nonce_field( 'rps_reenviar_' . $s->id );
		echo '<input type="hidden" name="action" value="rps_reenviar"><input type="hidden" name="id" value="' . (int) $s->id . '"><input type="hidden" name="tipo" value="' . esc_attr( $tipo ) . '">';
		echo '<button class="button">' . esc_html( $texto ) . '</button></form>';
	}
	echo '</div>';
}

function rps_volver( $id, $msg, $err = '' ) {
	$args = array( 'page' => 'rps-socios', 'rps_msg' => $msg );
	if ( $id ) {
		$args['ver'] = (int) $id;
	}
	if ( $err ) {
		$args['rps_err'] = rawurlencode( $err );
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
}

add_action(
	'admin_post_rps_decision',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! current_user_can( 'rps_gestionar' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_decision_' . $id );
		$avisar = ! empty( $_POST['avisar'] );
		$r      = rps_registrar_decision(
			$id,
			sanitize_key( $_POST['decision'] ?? '' ),
			sanitize_text_field( wp_unslash( $_POST['fecha_sesion'] ?? '' ) ),
			sanitize_textarea_field( wp_unslash( $_POST['motivo'] ?? '' ) ),
			$avisar
		);
		if ( is_wp_error( $r ) ) {
			rps_volver( $id, 'error', $r->get_error_message() );
		}
		rps_volver( $id, $avisar ? 'decision' : 'decision_sc' );
	}
);

add_action(
	'admin_post_rps_editar',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! current_user_can( 'rps_gestionar' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_editar_' . $id );
		$s = rps_obtener( $id );
		if ( ! $s ) {
			rps_volver( 0, 'error', 'Registro no encontrado.' );
		}
		$in    = wp_unslash( $_POST );
		$datos = array();
		foreach ( array( 'nombre', 'cedula', 'ruc', 'celular', 'pais', 'institucion' ) as $k ) {
			$datos[ $k ] = sanitize_text_field( $in[ $k ] ?? '' );
		}
		$datos['email']        = sanitize_email( $in['email'] ?? '' );
		$datos['email_alt']    = sanitize_email( $in['email_alt'] ?? '' );
		$datos['notas']        = sanitize_textarea_field( $in['notas'] ?? '' );
		$datos['anio_ingreso'] = absint( $in['anio_ingreso'] ?? 0 ) ?: null;
		$datos['autoriza_directorio'] = empty( $in['autoriza_directorio'] ) ? 0 : 1;
		if ( ! is_email( $datos['email'] ) ) {
			rps_volver( $id, 'error', 'El correo no es válido.' );
		}
		if ( 'postulante' !== $s->estado && isset( $in['estado'] ) && isset( rps_estados()[ $in['estado'] ] ) && 'postulante' !== $in['estado'] ) {
			$datos['estado'] = $in['estado'];
		}

		$cambios = array();
		foreach ( $datos as $k => $v ) {
			if ( (string) $s->$k !== (string) $v ) {
				$cambios[] = 'estado' === $k ? sprintf( 'estado: %s → %s', rps_estado_nombre( $s->estado ), rps_estado_nombre( $v ) ) : $k;
			}
		}
		if ( $cambios ) {
			rps_actualizar( $id, $datos );
			rps_registrar( $id, isset( $datos['estado'] ) && $datos['estado'] !== $s->estado ? 'estado' : 'edicion', implode( ', ', $cambios ) );

			// Activo sin cuenta (por ejemplo, importado): se crea la cuenta y la ficha en borrador.
			$nuevo = rps_obtener( $id );
			if ( in_array( $nuevo->estado, array( 'activo', 'admitido', 'por_renovar' ), true ) ) {
				$c = rps_asegurar_usuario( $nuevo );
				if ( is_wp_error( $c ) ) {
					rps_registrar( $id, 'error', 'No se pudo crear la cuenta: ' . $c->get_error_message() );
				}
			}
			// El correo de la cuenta sigue al correo principal del padrón.
			if ( $nuevo->user_id && $nuevo->email !== $s->email ) {
				$r = wp_update_user( array( 'ID' => (int) $nuevo->user_id, 'user_email' => $nuevo->email ) );
				if ( is_wp_error( $r ) ) {
					rps_registrar( $id, 'error', 'No se pudo cambiar el correo de la cuenta: ' . $r->get_error_message() );
				}
			}
		}
		rps_volver( $id, 'guardado' );
	}
);

add_action(
	'admin_post_rps_reenviar',
	function () {
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! current_user_can( 'rps_gestionar' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_reenviar_' . $id );
		$s    = rps_obtener( $id );
		$tipo = sanitize_key( $_POST['tipo'] ?? '' );
		if ( ! $s ) {
			rps_volver( 0, 'error', 'Registro no encontrado.' );
		}
		if ( 'verificacion' === $tipo && 'postulante' === $s->estado ) {
			$token = wp_generate_password( 40, false, false );
			rps_actualizar(
				$id,
				array(
					'token'        => $token,
					'token_expira' => gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 7 * DAY_IN_SECONDS ),
				)
			);
			rps_correo_verificacion( rps_obtener( $id ) );
			rps_registrar( $id, 'correo', 'Reenvío de la confirmación de correo' );
		} elseif ( 'bienvenida' === $tipo ) {
			$c = rps_asegurar_usuario( $s );
			if ( is_wp_error( $c ) ) {
				rps_volver( $id, 'error', $c->get_error_message() );
			}
			rps_correo_bienvenida( rps_obtener( $id ), rps_url_definir_clave( $c['user'] ) );
			rps_registrar( $id, 'correo', 'Reenvío de la bienvenida' );
		}
		rps_volver( $id, 'reenviado' );
	}
);

/**
 * Exportación CSV del padrón (separador ";" para Excel en español).
 */
add_action(
	'admin_post_rps_exportar',
	function () {
		if ( ! current_user_can( 'rps_ver' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_exportar' );
		global $wpdb;
		$estado = sanitize_key( $_GET['estado'] ?? '' );
		$t      = rps_tabla( 'socios' );
		$filas  = $estado && isset( rps_estados()[ $estado ] )
			? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE estado = %s ORDER BY numero IS NULL, numero, nombre", $estado ) )
			: $wpdb->get_results( "SELECT * FROM $t ORDER BY numero IS NULL, numero, nombre" );

		rps_registrar( 0, 'exportacion', 'Exportación del padrón' . ( $estado ? ' (' . $estado . ')' : '' ) . ', ' . count( $filas ) . ' filas' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="padron-repae-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		$cols = array( 'numero', 'nombre', 'estado', 'email', 'email_alt', 'cedula', 'ruc', 'celular', 'pais', 'institucion', 'formacion', 'ocupacion', 'especializacion', 'vinculo', 'intereses', 'anio_ingreso', 'fecha_ingreso', 'fundador', 'autoriza_directorio', 'acepta_comunicaciones', 'fecha_solicitud', 'fecha_sesion', 'notas' );
		fputcsv( $out, $cols, ';' );
		foreach ( $filas as $f ) {
			$linea = array();
			foreach ( $cols as $c ) {
				$v = $f->$c;
				if ( 'estado' === $c ) {
					$v = rps_estado_nombre( $v );
				} elseif ( 'vinculo' === $c ) {
					$v = rps_lista_legible( $v, rps_opciones_vinculo() );
				} elseif ( 'intereses' === $c ) {
					$v = rps_lista_legible( $v, rps_opciones_intereses() );
				}
				// Evita que Excel interprete fórmulas.
				if ( is_string( $v ) && '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) {
					$v = "'" . $v;
				}
				$linea[] = $v;
			}
			fputcsv( $out, $linea, ';' );
		}
		fclose( $out );
		exit;
	}
);
