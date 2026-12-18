<?php
/**
 * Escritorio: Socios > Comunicados (redactar, enviar, seguir la cola, archivo)
 * y comparación con la lista de Google Groups.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'rps-socios', 'Comunicados a socios', 'Comunicados', 'rps_ver', 'rps-comunicados', 'rps_pantalla_comunicados' );
	},
	11
);

function rps_estados_envio() {
	return array(
		'borrador'  => 'Borrador',
		'moderacion' => 'Esperando moderación',
		'rechazado' => 'Rechazado por moderación',
		'en_cola'   => 'En cola',
		'enviando'  => 'Enviando',
		'enviado'   => 'Enviado',
		'cancelado' => 'Cancelado',
	);
}

function rps_url_comunicados( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=rps-comunicados' ) );
}

function rps_pantalla_comunicados() {
	if ( ! current_user_can( 'rps_ver' ) ) {
		wp_die( 'Sin permiso.' );
	}
	$msgs = array(
		'guardado'  => 'Borrador guardado.',
		'prueba'    => 'Prueba enviada a tu correo.',
		'encolado'  => 'Comunicado en cola. Mantené esta pantalla abierta para que salga más rápido; si la cerrás, la cola sigue sola.',
		'cancelado' => 'Envío cancelado. Los que ya salieron no se pueden recuperar.',
		'borrado'   => 'Borrador eliminado.',
		'vacio'     => 'Faltan el asunto o el texto.',
		'sinlista'  => 'La lista elegida no tiene destinatarios.',
	);
	$m = sanitize_key( $_GET['rps_msg'] ?? '' );
	echo '<div class="wrap">';
	if ( isset( $msgs[ $m ] ) ) {
		$cls = in_array( $m, array( 'vacio', 'sinlista' ), true ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $cls ) . ' is-dismissible"><p>' . esc_html( $msgs[ $m ] ) . '</p></div>';
	}
	if ( isset( $_GET['comparar'] ) ) {
		rps_pantalla_comparar_grupo();
	} elseif ( isset( $_GET['ver'] ) ) {
		rps_pantalla_comunicado( absint( $_GET['ver'] ) );
	} elseif ( isset( $_GET['nuevo'] ) || isset( $_GET['editar'] ) ) {
		rps_formulario_comunicado( absint( $_GET['editar'] ?? 0 ) );
	} else {
		rps_lista_comunicados();
	}
	echo '</div>';
}

function rps_lista_comunicados() {
	global $wpdb;
	echo '<h1 class="wp-heading-inline">Comunicados a socios</h1>';
	if ( current_user_can( 'rps_enviar' ) ) {
		echo ' <a class="page-title-action" href="' . esc_url( rps_url_comunicados( array( 'nuevo' => 1 ) ) ) . '">Nuevo comunicado</a>';
	}
	echo ' <a class="page-title-action" href="' . esc_url( rps_url_comunicados( array( 'comparar' => 1 ) ) ) . '">Comparar con Google Groups</a>';
	echo '<hr class="wp-header-end">';
	printf(
		'<p>Las listas se arman solas desde el padrón. Cupo de hoy: <strong>%d</strong> de %d comunicados (el resto sale al día siguiente). Las respuestas llegan a %s.</p>',
		(int) rps_cupo_hoy(),
		(int) rps_ajuste( 'envios_diarios' ),
		esc_html( rps_ajuste( 'correo_responder' ) )
	);
	$filas = $wpdb->get_results( 'SELECT * FROM ' . rps_tabla( 'envios' ) . ' ORDER BY id DESC LIMIT 100' );
	if ( ! $filas ) {
		echo '<p>Todavía no hay comunicados.</p>';
		return;
	}
	$est = rps_estados_envio();
	echo '<table class="widefat striped"><thead><tr><th>Fecha</th><th>Asunto</th><th>Lista</th><th>Tipo</th><th>Estado</th><th>Enviados</th><th>Archivo</th></tr></thead><tbody>';
	foreach ( $filas as $e ) {
		$url = 'borrador' === $e->estado && current_user_can( 'rps_enviar' ) ? rps_url_comunicados( array( 'editar' => $e->id ) ) : rps_url_comunicados( array( 'ver' => $e->id ) );
		printf(
			'<tr><td>%s</td><td><a href="%s"><strong>%s</strong></a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
			esc_html( mysql2date( 'j/n/Y H:i', $e->encolado_at ?: $e->created_at ) ),
			esc_url( $url ),
			esc_html( $e->asunto ?: '(sin asunto)' ),
			esc_html( rps_lista_nombre( $e->lista ) ),
			esc_html( ucfirst( $e->tipo ) ),
			esc_html( $est[ $e->estado ] ?? $e->estado ),
			'borrador' === $e->estado ? '' : esc_html( $e->enviados . ' de ' . $e->total . ( $e->fallidos ? ' (' . $e->fallidos . ' fallidos)' : '' ) ),
			$e->publicar ? 'Sí' : ''
		);
	}
	echo '</tbody></table>';
}

function rps_formulario_comunicado( $id ) {
	if ( ! current_user_can( 'rps_enviar' ) ) {
		wp_die( 'Solo Secretaría, Presidencia y el administrador envían comunicados.' );
	}
	$e = $id ? rps_envio( $id ) : null;
	if ( $e && 'borrador' !== $e->estado ) {
		rps_pantalla_comunicado( $id );
		return;
	}
	$e = $e ?: (object) array( 'id' => 0, 'asunto' => '', 'cuerpo' => "<p>Hola, {nombre}:</p>\n<p></p>", 'lista' => 'vigentes', 'tipo' => 'informativo', 'publicar' => 1 );

	$conteos = array();
	foreach ( array_keys( rps_listas() ) as $k ) {
		$conteos[ $k ] = array(
			'informativo'    => count( rps_destinatarios( $k, 'informativo' ) ),
			'administrativo' => count( rps_destinatarios( $k, 'administrativo' ) ),
		);
	}

	echo '<h1>' . ( $e->id ? 'Editar comunicado' : 'Nuevo comunicado' ) . '</h1>';
	echo '<p><a href="' . esc_url( rps_url_comunicados() ) . '">← Comunicados</a></p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="rps-comunicado">';
	wp_nonce_field( 'rps_comunicado' );
	echo '<input type="hidden" name="action" value="rps_comunicado"><input type="hidden" name="id" value="' . (int) $e->id . '">';
	echo '<table class="form-table">';
	echo '<tr><th><label for="rps_asunto">Asunto</label></th><td><input class="large-text" id="rps_asunto" name="asunto" maxlength="200" value="' . esc_attr( $e->asunto ) . '" required></td></tr>';
	echo '<tr><th><label for="rps_lista">Destinatarios</label></th><td><select id="rps_lista" name="lista">';
	foreach ( rps_listas() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $e->lista, $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select> <strong id="rps_conteo"></strong></td></tr>';
	echo '<tr><th>Tipo</th><td>'
		. '<label><input type="radio" name="tipo" value="informativo"' . checked( $e->tipo, 'informativo', false ) . '> Informativo: noticias, eventos, oportunidades. Lleva enlace de baja y no llega a quien la pidió.</label><br>'
		. '<label><input type="radio" name="tipo" value="administrativo"' . checked( $e->tipo, 'administrativo', false ) . '> Administrativo: asambleas, cuotas, cambios en la membresía. Llega a todos.</label></td></tr>';
	echo '<tr><th>Archivo</th><td><label><input type="checkbox" name="publicar" value="1"' . checked( (int) $e->publicar, 1, false ) . '> Publicar en el archivo de comunicados para socios (' . esc_html( rps_url_pagina( 'comunicados', '/comunicados/' ) ) . ')</label></td></tr>';
	echo '</table>';
	echo '<p class="description">Escribí {nombre} para saludar a cada persona por su nombre. Para adjuntar un documento, subilo con "Añadir medios" y se inserta como enlace.</p>';
	wp_editor(
		$e->cuerpo,
		'rps_cuerpo',
		array(
			'textarea_name' => 'cuerpo',
			'textarea_rows' => 16,
			'media_buttons' => current_user_can( 'upload_files' ),
			'teeny'         => false,
		)
	);
	echo '<p class="submit">'
		. '<button class="button" name="hacer" value="guardar">Guardar borrador</button> '
		. '<button class="button" name="hacer" value="vista" formtarget="_blank">Vista previa</button> '
		. '<button class="button" name="hacer" value="prueba">Enviarme una prueba</button> '
		. '<button class="button button-primary" name="hacer" value="enviar" id="rps_enviar">Enviar</button>';
	if ( $e->id ) {
		echo ' <button class="button-link button-link-delete" name="hacer" value="borrar" onclick="return confirm(\'¿Eliminar el borrador?\')">Eliminar borrador</button>';
	}
	echo '</p></form>';
	?>
	<script>
	(function(){
		var c = <?php echo wp_json_encode( $conteos ); ?>;
		var cupo = <?php echo (int) rps_cupo_hoy(); ?>, diario = <?php echo (int) rps_ajuste( 'envios_diarios' ); ?>;
		var f = document.getElementById('rps-comunicado'), out = document.getElementById('rps_conteo');
		function n(){ var t = (f.querySelector('input[name=tipo]:checked')||{}).value || 'informativo'; return c[f.lista.value][t]; }
		function pinta(){ var k = n(); out.textContent = k + (k === 1 ? ' persona' : ' personas'); }
		f.lista.addEventListener('change', pinta);
		f.querySelectorAll('input[name=tipo]').forEach(function(r){ r.addEventListener('change', pinta); });
		pinta();
		document.getElementById('rps_enviar').addEventListener('click', function(ev){
			var k = n(), txt = '¿Enviar este comunicado a ' + k + ' personas?';
			if (k > cupo) { txt += '\n\nHoy quedan ' + cupo + ' envíos: el resto sale en los días siguientes (' + diario + ' por día).'; }
			if (!confirm(txt)) { ev.preventDefault(); }
		});
	})();
	</script>
	<?php
}

add_action(
	'admin_post_rps_comunicado',
	function () {
		if ( ! current_user_can( 'rps_enviar' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'rps_comunicado' );
		$id    = absint( $_POST['id'] ?? 0 );
		$hacer = sanitize_key( $_POST['hacer'] ?? 'guardar' );
		$prev  = $id ? rps_envio( $id ) : null;
		if ( $prev && 'borrador' !== $prev->estado ) {
			wp_safe_redirect( rps_url_comunicados( array( 'ver' => $id ) ) );
			exit;
		}
		$listas = rps_listas();
		$datos  = array(
			'asunto'   => sanitize_text_field( wp_unslash( $_POST['asunto'] ?? '' ) ),
			'cuerpo'   => wp_kses_post( wp_unslash( $_POST['cuerpo'] ?? '' ) ),
			'lista'    => isset( $listas[ $_POST['lista'] ?? '' ] ) ? sanitize_text_field( wp_unslash( $_POST['lista'] ) ) : 'vigentes',
			'tipo'     => 'administrativo' === ( $_POST['tipo'] ?? '' ) ? 'administrativo' : 'informativo',
			'publicar' => empty( $_POST['publicar'] ) ? 0 : 1,
		);

		if ( 'vista' === $hacer ) {
			$s      = rps_obtener_por_usuario( get_current_user_id() );
			$e      = (object) array_merge( $datos, array( 'id' => $id ) );
			$nombre = $s ? $s->nombre : wp_get_current_user()->display_name;
			list( $cuerpo, $extra ) = rps_comunicado_armado( $e, $s ? $s->id : 0, $nombre );
			nocache_headers();
			echo '<title>' . esc_html( $datos['asunto'] ) . '</title><div style="font:13px Arial;padding:8px 12px;background:#fff8e1;border-bottom:1px solid #e0c060">Vista previa · Asunto: <strong>' . esc_html( $datos['asunto'] ) . '</strong> · ' . esc_html( rps_lista_nombre( $datos['lista'] ) ) . '</div>';
			echo rps_html_correo( $cuerpo, $extra['pie'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML ya filtrado con wp_kses_post.
			exit;
		}

		if ( 'borrar' === $hacer && $id ) {
			global $wpdb;
			$wpdb->delete( rps_tabla( 'envios' ), array( 'id' => $id, 'estado' => 'borrador' ) );
			wp_safe_redirect( rps_url_comunicados( array( 'rps_msg' => 'borrado' ) ) );
			exit;
		}

		$id = rps_envio_guardar( $datos, $id );
		if ( in_array( $hacer, array( 'prueba', 'enviar' ), true ) && ( '' === $datos['asunto'] || '' === trim( wp_strip_all_tags( $datos['cuerpo'] ) ) ) ) {
			wp_safe_redirect( rps_url_comunicados( array( 'editar' => $id, 'rps_msg' => 'vacio' ) ) );
			exit;
		}
		if ( 'prueba' === $hacer ) {
			$u      = wp_get_current_user();
			$s      = rps_obtener_por_usuario( $u->ID );
			$e      = rps_envio( $id );
			list( $cuerpo, $extra ) = rps_comunicado_armado( $e, $s ? $s->id : null, $s ? $s->nombre : $u->display_name );
			rps_enviar( $u->user_email, '[Prueba] ' . $e->asunto, $cuerpo, $extra );
			wp_safe_redirect( rps_url_comunicados( array( 'editar' => $id, 'rps_msg' => 'prueba' ) ) );
			exit;
		}
		if ( 'enviar' === $hacer ) {
			if ( ! rps_destinatarios( $datos['lista'], $datos['tipo'] ) ) {
				wp_safe_redirect( rps_url_comunicados( array( 'editar' => $id, 'rps_msg' => 'sinlista' ) ) );
				exit;
			}
			rps_envio_encolar( $id );
			wp_safe_redirect( rps_url_comunicados( array( 'ver' => $id, 'rps_msg' => 'encolado' ) ) );
			exit;
		}
		wp_safe_redirect( rps_url_comunicados( array( 'editar' => $id, 'rps_msg' => 'guardado' ) ) );
		exit;
	}
);

add_action(
	'admin_post_rps_comunicado_cancelar',
	function () {
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! current_user_can( 'rps_enviar' ) || ! check_admin_referer( 'rps_cancelar_' . $id ) ) {
			wp_die( 'Sin permiso.' );
		}
		rps_envio_cancelar( $id );
		wp_safe_redirect( rps_url_comunicados( array( 'ver' => $id, 'rps_msg' => 'cancelado' ) ) );
		exit;
	}
);

/**
 * Tanda de la cola desde la pantalla del comunicado (además del cron).
 */
add_action(
	'wp_ajax_rps_cola_tanda',
	function () {
		if ( ! current_user_can( 'rps_enviar' ) || ! check_ajax_referer( 'rps_cola', 'n', false ) ) {
			wp_send_json_error( null, 403 );
		}
		$r = rps_procesar_cola( 10 );
		$e = rps_envio( absint( $_POST['id'] ?? 0 ) );
		if ( $e ) {
			$r['envio'] = array( 'estado' => $e->estado, 'enviados' => (int) $e->enviados, 'total' => (int) $e->total, 'fallidos' => (int) $e->fallidos );
		}
		wp_send_json_success( $r );
	}
);

function rps_pantalla_comunicado( $id ) {
	global $wpdb;
	$e = rps_envio( $id );
	if ( ! $e ) {
		echo '<p>No existe ese comunicado.</p>';
		return;
	}
	$est = rps_estados_envio();
	echo '<h1>' . esc_html( $e->asunto ) . '</h1><p><a href="' . esc_url( rps_url_comunicados() ) . '">← Comunicados</a></p>';
	$autor = $e->autor_id ? get_userdata( $e->autor_id ) : null;
	echo '<table class="rps-ficha">';
	echo '<tr><th>Estado</th><td><strong id="rps_estado">' . esc_html( $est[ $e->estado ] ?? $e->estado ) . '</strong></td></tr>';
	if ( $e->remitente_email ) {
		echo '<tr><th>Escribió a la lista</th><td>' . esc_html( $e->remitente_nombre . ' <' . $e->remitente_email . '>' ) . '</td></tr>';
	}
	echo '<tr><th>Destinatarios</th><td>' . esc_html( rps_lista_nombre( $e->lista ) ) . ' · ' . esc_html( ucfirst( $e->tipo ) ) . '</td></tr>';
	echo '<tr><th>Enviados</th><td><span id="rps_prog">' . (int) $e->enviados . ' de ' . (int) $e->total . '</span>' . ( $e->fallidos ? ' · ' . (int) $e->fallidos . ' fallidos' : '' ) . '</td></tr>';
	echo '<tr><th>Puesto en cola</th><td>' . esc_html( $e->encolado_at ? mysql2date( 'j/n/Y H:i', $e->encolado_at ) : '' ) . ( $autor ? ' por ' . esc_html( $autor->display_name ) : '' ) . '</td></tr>';
	if ( $e->enviado_at ) {
		echo '<tr><th>Terminado</th><td>' . esc_html( mysql2date( 'j/n/Y H:i', $e->enviado_at ) ) . '</td></tr>';
	}
	echo '<tr><th>Archivo para socios</th><td>' . ( $e->publicar ? '<a href="' . esc_url( add_query_arg( 'comunicado', (int) $e->id, rps_url_pagina( 'comunicados', '/comunicados/' ) ) ) . '" target="_blank">Publicado</a>' : 'No' ) . '</td></tr>';
	echo '</table>';

	if ( 'moderacion' === $e->estado && current_user_can( 'rps_enviar' ) ) {
		echo '<p><a class="button button-primary" href="' . esc_url( rps_lista_url_moderar( $e->id ) ) . '" target="_blank">Aprobar o rechazar</a></p>';
	}
	if ( in_array( $e->estado, array( 'en_cola', 'enviando' ), true ) ) {
		echo '<div class="rps-caja"><div style="height:12px;background:#e3e3e3;border-radius:6px;overflow:hidden"><div id="rps_barra" style="height:12px;background:#2e7d32;width:' . ( $e->total ? round( 100 * $e->enviados / $e->total ) : 0 ) . '%"></div></div>'
			. '<p id="rps_nota">Enviando…</p>';
		if ( current_user_can( 'rps_enviar' ) ) {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rps_comunicado_cancelar&id=' . $e->id ), 'rps_cancelar_' . $e->id ) ) . '" onclick="return confirm(\'¿Cancelar el envío de lo que falta?\')">Cancelar lo que falta</a></p>';
		}
		echo '</div>';
		if ( current_user_can( 'rps_enviar' ) ) {
			?>
			<script>
			(function(){
				var id = <?php echo (int) $e->id; ?>, n = <?php echo wp_json_encode( wp_create_nonce( 'rps_cola' ) ); ?>;
				function tanda(){
					var fd = new FormData(); fd.append('action','rps_cola_tanda'); fd.append('n', n); fd.append('id', id);
					fetch(ajaxurl, {method:'POST', body:fd, credentials:'same-origin'}).then(function(r){ return r.json(); }).then(function(j){
						if (!j.success) { document.getElementById('rps_nota').textContent = 'La cola sigue en segundo plano.'; return; }
						var d = j.data, e = d.envio || {};
						if (e.total) {
							document.getElementById('rps_prog').textContent = e.enviados + ' de ' + e.total;
							document.getElementById('rps_barra').style.width = Math.round(100*e.enviados/e.total) + '%';
						}
						if (e.estado === 'enviado') { location.reload(); return; }
						if (!d.cupo) { document.getElementById('rps_nota').textContent = 'Se alcanzó el tope de hoy. Lo que falta sale mañana, solo.'; return; }
						setTimeout(tanda, d.ocupada ? 5000 : 1500);
					}).catch(function(){ setTimeout(tanda, 8000); });
				}
				tanda();
			})();
			</script>
			<?php
		}
	}

	echo '<h2>Texto</h2><div class="rps-caja" style="max-width:700px">' . wpautop( wp_kses_post( $e->cuerpo ) ) . '</div>';

	$dest = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'envios_dest' ) . ' WHERE envio_id = %d ORDER BY estado DESC, nombre', $id ) );
	if ( $dest ) {
		$cuenta = array();
		foreach ( $dest as $d ) {
			$k            = $d->entrega ?: $d->estado;
			$cuenta[ $k ] = ( $cuenta[ $k ] ?? 0 ) + 1;
		}
		$etq = array( 'pendiente' => 'pendientes', 'enviado' => 'enviados (sin aviso de Brevo)', 'entregado' => 'entregados', 'abierto' => 'abiertos', 'fallido' => 'fallidos', 'cancelado' => 'cancelados', 'rebote' => 'rebotados', 'rebote_temporal' => 'rebote temporal', 'bloqueado' => 'bloqueados', 'spam' => 'marcados como spam', 'baja' => 'bajas' );
		$res = array();
		foreach ( $cuenta as $k => $n ) {
			$res[] = $n . ' ' . ( $etq[ $k ] ?? $k );
		}
		echo '<h2>Destinatarios (' . count( $dest ) . ')</h2><p>' . esc_html( implode( ' · ', $res ) ) . '</p>';
		echo '<details><summary>Ver la lista</summary><table class="widefat striped" style="max-width:900px"><thead><tr><th>Nombre</th><th>Correo</th><th>Estado</th><th>Entrega</th><th>Detalle</th></tr></thead><tbody>';
		foreach ( $dest as $d ) {
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				$d->socio_id && current_user_can( 'rps_ver' ) ? '<a href="' . esc_url( admin_url( 'admin.php?page=rps-socios&ver=' . (int) $d->socio_id ) ) . '">' . esc_html( $d->nombre ) . '</a>' : esc_html( $d->nombre ),
				esc_html( $d->email ),
				esc_html( $d->estado ),
				esc_html( (string) $d->entrega ),
				esc_html( trim( ( $d->enviado_at ? mysql2date( 'j/n H:i', $d->enviado_at ) : '' ) . ' ' . (string) $d->error ) )
			);
		}
		echo '</tbody></table></details>';
	}
}

/**
 * Compara la lista de miembros de Google Groups (pegada o exportada en CSV) con el padrón.
 */
function rps_pantalla_comparar_grupo() {
	global $wpdb;
	echo '<h1>Comparar con Google Groups</h1><p><a href="' . esc_url( rps_url_comunicados() ) . '">← Comunicados</a></p>';
	echo '<p>Pegá los correos del grupo (o el CSV que exporta Google Groups en "Miembros" > "Exportar"). Nada se guarda.</p>';
	echo '<form method="post"><textarea name="grupo" rows="10" class="large-text">' . esc_textarea( wp_unslash( $_POST['grupo'] ?? '' ) ) . '</textarea>';
	wp_nonce_field( 'rps_comparar' );
	echo '<p><button class="button button-primary">Comparar</button></p></form>';
	if ( empty( $_POST['grupo'] ) || ! check_admin_referer( 'rps_comparar' ) ) {
		return;
	}
	preg_match_all( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', wp_unslash( $_POST['grupo'] ), $m );
	$grupo = array_unique( array_map( 'strtolower', $m[0] ) );
	$por   = array();
	foreach ( $wpdb->get_results( 'SELECT id, nombre, email, email_alt, estado FROM ' . rps_tabla( 'socios' ) ) as $s ) {
		foreach ( array( $s->email, $s->email_alt ) as $c ) {
			if ( $c ) {
				$por[ strtolower( $c ) ] = $s;
			}
		}
	}
	$fuera = array();
	$viejo = array();
	foreach ( $grupo as $c ) {
		if ( ! isset( $por[ $c ] ) ) {
			$fuera[] = $c;
		} elseif ( ! in_array( $por[ $c ]->estado, array( 'activo', 'por_renovar' ), true ) ) {
			$viejo[] = $c . ' · ' . $por[ $c ]->nombre . ' (' . rps_estado_nombre( $por[ $c ]->estado ) . ')';
		}
	}
	$faltan = array();
	foreach ( rps_destinatarios( 'vigentes', 'administrativo' ) as $d ) {
		$s = $por[ $d['email'] ] ?? null;
		if ( ! in_array( $d['email'], $grupo, true ) && ! ( $s && $s->email_alt && in_array( strtolower( $s->email_alt ), $grupo, true ) ) ) {
			$faltan[] = $d['email'] . ' · ' . $d['nombre'];
		}
	}
	$bloque = function ( $titulo, $items, $nota ) {
		echo '<h2>' . esc_html( $titulo ) . ' (' . count( $items ) . ')</h2><p class="description">' . esc_html( $nota ) . '</p>';
		echo $items ? '<textarea readonly rows="' . min( 12, count( $items ) + 1 ) . '" class="large-text">' . esc_textarea( implode( "\n", $items ) ) . '</textarea>' : '<p>Ninguno.</p>';
	};
	echo '<p>' . count( $grupo ) . ' correos en el grupo.</p>';
	$bloque( 'En el grupo pero no en el padrón', $fuera, 'Direcciones viejas o personas que nunca fueron socias: no reciben los comunicados nuevos.' );
	$bloque( 'En el grupo pero sin membresía vigente', $viejo, 'Socios inactivos, admitidos sin pago o con baja.' );
	$bloque( 'Socios vigentes que no estaban en el grupo', $faltan, 'Con el sistema nuevo sí reciben los comunicados.' );
}
