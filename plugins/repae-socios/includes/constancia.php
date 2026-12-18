<?php
/**
 * Constancia de membresía (con código de verificación) y padrón habilitado para asamblea.
 * Ambas se imprimen o se guardan como PDF desde el navegador.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function rps_codigo_constancia( $socio, $anio ) {
	$h = strtoupper( substr( hash_hmac( 'sha256', $socio->id . '|' . $anio, wp_salt( 'auth' ) ), 0, 6 ) );
	return (int) $socio->numero . '-' . (int) $anio . '-' . $h;
}

function rps_verificar_codigo( $codigo ) {
	if ( ! preg_match( '/^(\d+)-(\d{4})-([0-9A-F]{6})$/', strtoupper( trim( (string) $codigo ) ), $m ) ) {
		return null;
	}
	global $wpdb;
	$s = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'socios' ) . ' WHERE numero = %d', $m[1] ) );
	if ( ! $s || ! hash_equals( rps_codigo_constancia( $s, $m[2] ), $m[1] . '-' . $m[2] . '-' . $m[3] ) ) {
		return null;
	}
	return array( 'socio' => $s, 'anio' => (int) $m[2] );
}

function rps_html_documento( $titulo, $cuerpo ) {
	$css = 'body{font-family:Georgia,"Times New Roman",serif;color:#1f2433;max-width:720px;margin:40px auto;padding:0 24px;line-height:1.6}
	.membrete{display:flex;align-items:center;gap:12px;border-bottom:2px solid #2b3a67;padding-bottom:14px;margin-bottom:28px;font-family:Arial,sans-serif}
	.membrete .sq{width:44px;height:44px;background:linear-gradient(135deg,#e2403a 55%,#2b3a67 55%)}
	.membrete b{font-size:18px;color:#2b3a67}.membrete small{display:block;color:#5b6785}
	h1{font-size:24px;margin:0 0 20px}table{border-collapse:collapse;width:100%;font-family:Arial,sans-serif;font-size:13px}
	th,td{border-bottom:1px solid #d6dae3;padding:6px 8px;text-align:left}.pie{margin-top:40px;font-size:12px;color:#5b6785;font-family:Arial,sans-serif}
	.boton{font-family:Arial,sans-serif;background:#d9534f;color:#fff;border:0;border-radius:4px;padding:8px 16px;cursor:pointer}
	@media print{.no-imprimir{display:none}body{margin:0}}';
	return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>' . esc_html( $titulo ) . '</title><style>' . $css . '</style></head><body>'
		. '<p class="no-imprimir"><button class="boton" onclick="window.print()">Imprimir o guardar como PDF</button></p>'
		. '<div class="membrete"><div class="sq"></div><div><b>Red Paraguaya de Evaluación</b><small>RUC 80075479 · Calle Itapúa 1.372, Asunción · repae.org.py</small></div></div>'
		. $cuerpo . '</body></html>';
}

add_action(
	'template_redirect',
	function () {
		// Verificación pública: /?rps_verificar_constancia=CODIGO
		if ( isset( $_GET['rps_verificar_constancia'] ) ) {
			$codigo = sanitize_text_field( wp_unslash( $_GET['rps_verificar_constancia'] ) );
			$r      = rps_verificar_codigo( $codigo );
			if ( ! $r ) {
				$cuerpo = '<h1>Constancia no válida</h1><p>El código <strong>' . esc_html( $codigo ) . '</strong> no corresponde a una constancia emitida por la REPAE.</p>';
			} else {
				$s      = $r['socio'];
				$vigente = in_array( $s->estado, array( 'activo', 'por_renovar' ), true );
				$cuerpo = '<h1>Constancia válida</h1><p>El código <strong>' . esc_html( strtoupper( $codigo ) ) . '</strong> corresponde a la constancia de membresía de <strong>' . esc_html( $s->nombre ) . '</strong>, socio n° ' . (int) $s->numero . ', emitida para el año ' . (int) $r['anio'] . '.</p>'
					. '<p>Estado actual de la membresía: <strong>' . ( $vigente ? 'vigente' : 'no vigente' ) . '</strong> (' . esc_html( wp_date( 'j/n/Y' ) ) . ').</p>';
			}
			nocache_headers();
			echo rps_html_documento( 'Verificación de constancia', $cuerpo ); // phpcs:ignore
			exit;
		}

		// Constancia del socio con sesión iniciada: /?rps_constancia=1
		if ( ! isset( $_GET['rps_constancia'] ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		$s = null;
		if ( ! empty( $_GET['socio'] ) && current_user_can( 'rps_gestionar' ) ) {
			$s = rps_obtener( absint( $_GET['socio'] ) );
		} else {
			$s = rps_obtener_por_usuario( get_current_user_id() );
		}
		if ( ! $s || ! in_array( $s->estado, array( 'activo', 'por_renovar' ), true ) || ! $s->numero ) {
			wp_die( 'La constancia se emite para socios con la membresía vigente.', 'Constancia de membresía', array( 'response' => 403 ) );
		}
		$anio   = rps_anio_actual();
		$st     = rps_estado_cuota( $s, $anio );
		$codigo = rps_codigo_constancia( $s, $anio );
		$url    = add_query_arg( 'rps_verificar_constancia', $codigo, home_url( '/' ) );
		$cuota  = $st['completa'] ? sprintf( 'con la cuota %d al día', $anio ) : ( 'por_renovar' === $s->estado ? sprintf( 'con la renovación de la cuota %d en curso', $anio ) : sprintf( 'con la cuota %d en curso de pago', $anio ) );
		$desde  = $s->anio_ingreso ? sprintf( ', socio desde %d', $s->anio_ingreso ) : '';
		$cuerpo = '<h1>Constancia de membresía</h1>'
			. '<p>La Red Paraguaya de Evaluación (REPAE) hace constar que <strong>' . esc_html( $s->nombre ) . '</strong>'
			. ( $s->cedula ? ', con cédula de identidad n° ' . esc_html( number_format( (float) preg_replace( '/\D/', '', $s->cedula ), 0, ',', '.' ) ) : '' )
			. ', es miembro de la red con el número de socio ' . (int) $s->numero . esc_html( $desde ) . ', ' . esc_html( $cuota ) . '.</p>'
			. '<p>Se expide a pedido de la persona interesada, en Asunción, el ' . esc_html( rps_dia_mes( wp_date( 'm-d' ) ) . ' de ' . wp_date( 'Y' ) ) . '.</p>'
			. '<div class="pie"><p>Código de verificación: <strong>' . esc_html( $codigo ) . '</strong><br>Verificá esta constancia en ' . esc_html( $url ) . '</p><p>Constancia emitida por el sistema de socios de la REPAE. No requiere firma.</p></div>';
		rps_registrar( $s->id, 'constancia', 'Constancia de membresía emitida (' . $codigo . ')' );
		nocache_headers();
		echo rps_html_documento( 'Constancia de membresía', $cuerpo ); // phpcs:ignore
		exit;
	},
	2
);

/**
 * Padrón habilitado para asamblea (menú Socios > Asamblea).
 */
function rps_pantalla_asamblea() {
	if ( ! current_user_can( 'rps_ver' ) ) {
		wp_die( 'Sin permiso.' );
	}
	$anio  = absint( $_GET['anio'] ?? 0 ) ?: rps_anio_actual();
	$corte = sanitize_text_field( wp_unslash( $_GET['corte'] ?? '' ) );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $corte ) ) {
		$corte = wp_date( 'Y-m-d' );
	}
	$hab = array();
	$par = array();
	foreach ( rps_socios_en( array( 'activo', 'por_renovar' ) ) as $s ) {
		$st = rps_estado_cuota( $s, $anio, $corte );
		if ( $st['completa'] ) {
			$hab[] = array( $s, $st );
		} else {
			$par[] = array( $s, $st );
		}
	}
	$filas = function ( $lista, $vota ) {
		$h = '';
		foreach ( $lista as list( $s, $st ) ) {
			$h .= '<tr><td>' . ( $s->numero ? (int) $s->numero : '' ) . '</td><td>' . esc_html( $s->nombre ) . '</td><td>' . esc_html( rps_guaranies( $st['pagado'] ) ) . ' de ' . esc_html( rps_guaranies( $st['requerido'] ) ) . '</td><td>' . ( $vota ? 'Sí' : 'No' ) . '</td><td style="width:180px"></td></tr>';
		}
		return $h;
	};
	$tabla = '<table class="widefat striped rps-padron"><thead><tr><th style="width:50px">N°</th><th>Socio</th><th>Pagado al corte</th><th>Vota</th><th>Firma</th></tr></thead><tbody>' . $filas( $hab, true ) . '</tbody></table>';

	if ( ! empty( $_GET['imprimir'] ) ) {
		$cuerpo = '<h1>Padrón habilitado para la asamblea</h1><p>Socios con la anualidad ' . (int) $anio . ' completa al ' . esc_html( mysql2date( 'j/n/Y', $corte ) ) . ': <strong>' . count( $hab ) . '</strong>. Quórum (mitad más uno): ' . ( intdiv( count( $hab ), 2 ) + 1 ) . '.</p>'
			. str_replace( 'widefat striped ', '', $tabla )
			. '<div class="pie">Generado el ' . esc_html( wp_date( 'j/n/Y H:i' ) ) . ' desde el sistema de socios.</div>';
		echo rps_html_documento( 'Padrón habilitado ' . $anio, $cuerpo ); // phpcs:ignore
		exit;
	}

	echo '<div class="wrap"><h1 class="wp-heading-inline">Padrón habilitado para la asamblea</h1>';
	echo ' <a class="page-title-action" target="_blank" href="' . esc_url( add_query_arg( array( 'page' => 'rps-asamblea', 'anio' => $anio, 'corte' => $corte, 'imprimir' => 1 ), admin_url( 'admin.php' ) ) ) . '">Imprimir o guardar PDF</a><hr class="wp-header-end">';
	echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="rps-asamblea">Cuota <input type="number" name="anio" value="' . (int) $anio . '" style="width:90px"> pagos confirmados hasta el <input type="date" name="corte" value="' . esc_attr( $corte ) . '"> <button class="button">Calcular</button></form>';
	echo '<p><strong>' . count( $hab ) . '</strong> socios con la anualidad completa (votan). Quórum: ' . ( intdiv( count( $hab ), 2 ) + 1 ) . '. ' . count( $par ) . ' activos o por renovar sin la anualidad completa (pueden participar sin voto).</p>';
	echo $tabla; // phpcs:ignore
	if ( $par ) {
		echo '<h2>Sin la anualidad completa</h2><table class="widefat striped"><thead><tr><th style="width:50px">N°</th><th>Socio</th><th>Pagado al corte</th><th>Vota</th><th></th></tr></thead><tbody>' . $filas( $par, false ) . '</tbody></table>'; // phpcs:ignore
	}
	echo '</div>';
}
