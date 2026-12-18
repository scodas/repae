<?php
/**
 * Panel de la Comisión Directiva (Socios > Panel): lo que se informa en cada reunión.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'rps-socios', 'Panel de la Comisión', 'Panel', 'rps_ver', 'rps-panel', 'rps_pantalla_panel', 1 );
	},
	11
);

/**
 * Cifras del panel para un año.
 */
function rps_panel_datos( $anio ) {
	global $wpdb;
	$tp     = rps_tabla( 'pagos' );
	$ts     = rps_tabla( 'socios' );
	$meses  = array_fill( 1, 12, 0 );
	$filas  = $wpdb->get_results( $wpdb->prepare( "SELECT MONTH(fecha_pago) m, SUM(monto) total FROM $tp WHERE estado = 'confirmado' AND YEAR(fecha_pago) = %d GROUP BY MONTH(fecha_pago)", $anio ) );
	foreach ( $filas as $f ) {
		$meses[ (int) $f->m ] = (int) $f->total;
	}
	$completas = 0;
	$parciales = 0;
	foreach ( $wpdb->get_results( "SELECT * FROM $ts WHERE estado IN ('activo','por_renovar')" ) as $s ) {
		$st = rps_estado_cuota( $s, $anio );
		if ( $st['completa'] ) {
			++$completas;
		} elseif ( $st['pagado'] ) {
			++$parciales;
		}
	}
	return array(
		'estados'      => rps_contar_por_estado(),
		'pendientes'   => count( rps_solicitudes_pendientes() ),
		'en_revision'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tp WHERE estado = 'en_revision'" ),
		'meses'        => $meses,
		'por_cuota'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(monto),0) FROM $tp WHERE estado = 'confirmado' AND anio = %d", $anio ) ),
		'completas'    => $completas,
		'parciales'    => $parciales,
		'nuevos'       => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $ts WHERE YEAR(fecha_ingreso) = %d AND es_reactivacion = 0", $anio ) ),
		'directorio'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $ts WHERE estado IN ('activo','por_renovar') AND autoriza_directorio = 1" ),
	);
}

function rps_pantalla_panel() {
	global $wpdb;
	if ( ! current_user_can( 'rps_ver' ) ) {
		wp_die( 'Sin permiso.' );
	}
	$anio = absint( $_GET['anio'] ?? 0 ) ?: rps_anio_actual();
	$d    = rps_panel_datos( $anio );
	$e    = $d['estados'];
	$tarj = function ( $n, $etq, $url = '', $alerta = false ) {
		$n = '<div style="font-size:30px;font-weight:600;line-height:1.1' . ( $alerta ? ';color:#b32d2e' : '' ) . '">' . esc_html( $n ) . '</div><div style="color:#50575e">' . esc_html( $etq ) . '</div>';
		echo '<div class="rps-caja" style="flex:1;min-width:150px;margin:0">' . ( $url ? '<a href="' . esc_url( $url ) . '" style="text-decoration:none;color:inherit">' . $n . '</a>' : $n ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	};

	echo '<div class="wrap"><h1>Panel de la Comisión Directiva</h1>';
	echo '<p>Al ' . esc_html( wp_date( 'j/n/Y' ) ) . '. Las cifras salen del padrón y de los pagos confirmados por Tesorería.</p>';

	echo '<h2>Socios</h2><div style="display:flex;gap:12px;flex-wrap:wrap">';
	$tarj( $e['activo'] + $e['por_renovar'], 'con membresía vigente', admin_url( 'admin.php?page=rps-socios&estado=activo' ) );
	$tarj( $e['activo'], 'activos' );
	$tarj( $e['por_renovar'], 'por renovar', admin_url( 'admin.php?page=rps-socios&estado=por_renovar' ) );
	$tarj( $e['admitido'], 'admitidos sin pago', admin_url( 'admin.php?page=rps-socios&estado=admitido' ) );
	$tarj( $e['inactivo'], 'inactivos', admin_url( 'admin.php?page=rps-socios&estado=inactivo' ) );
	echo '</div><div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:12px">';
	$tarj( $d['pendientes'], 'solicitudes para la próxima sesión', admin_url( 'admin.php?page=rps-socios&estado=postulante' ), $d['pendientes'] > 0 );
	$tarj( $d['en_revision'], 'comprobantes por revisar', admin_url( 'admin.php?page=rps-pagos' ), $d['en_revision'] > 0 );
	$tarj( $d['nuevos'], 'socios nuevos en ' . $anio );
	$tarj( $d['directorio'], 'fichas autorizadas en el Directorio', home_url( '/directorio/' ) );
	echo '</div>';

	echo '<h2>Cuotas ' . (int) $anio . '</h2>';
	echo '<p>';
	foreach ( array( $anio - 1, $anio, $anio + 1 ) as $a ) {
		echo $a === $anio ? '<strong>' . (int) $a . '</strong> ' : '<a href="' . esc_url( add_query_arg( 'anio', $a ) ) . '">' . (int) $a . '</a> ';
	}
	echo '</p><div style="display:flex;gap:12px;flex-wrap:wrap">';
	$tarj( rps_guaranies( $d['por_cuota'] ), 'recaudado por la cuota ' . $anio );
	$tarj( $d['completas'], 'vigentes con la anualidad completa (votan en asamblea)', admin_url( 'admin.php?page=rps-asamblea' ) );
	$tarj( $d['parciales'], 'vigentes con pago parcial' );
	echo '</div>';

	$max = max( 1, max( $d['meses'] ) );
	$mes = array( 1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic' );
	echo '<h3>Ingresos por mes de pago (' . (int) $anio . ')</h3><table class="widefat striped" style="max-width:640px"><tbody>';
	foreach ( $d['meses'] as $m => $v ) {
		echo '<tr><td style="width:50px">' . esc_html( $mes[ $m ] ) . '</td><td><div style="background:#2b3a67;height:12px;border-radius:3px;width:' . (int) round( 100 * $v / $max ) . '%"></div></td><td style="width:130px;text-align:right">' . ( $v ? esc_html( rps_guaranies( $v ) ) : '' ) . '</td></tr>';
	}
	echo '<tr><td><strong>Total</strong></td><td></td><td style="text-align:right"><strong>' . esc_html( rps_guaranies( array_sum( $d['meses'] ) ) ) . '</strong></td></tr>';
	echo '</tbody></table>';

	$com = $wpdb->get_results( 'SELECT * FROM ' . rps_tabla( 'envios' ) . " WHERE estado <> 'borrador' ORDER BY id DESC LIMIT 5" );
	echo '<h2>Últimos comunicados</h2>';
	if ( ! $com ) {
		echo '<p>Todavía no se enviaron comunicados desde el sistema.</p>';
	} else {
		echo '<ul>';
		foreach ( $com as $c ) {
			echo '<li>' . esc_html( mysql2date( 'j/n/Y', $c->encolado_at ) ) . ': <a href="' . esc_url( rps_url_comunicados( array( 'ver' => $c->id ) ) ) . '">' . esc_html( $c->asunto ) . '</a> (' . (int) $c->enviados . ' de ' . (int) $c->total . ')</li>';
		}
		echo '</ul>';
	}
	if ( current_user_can( 'rps_gestionar' ) || current_user_can( 'rps_tesoreria' ) ) {
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rps_exportar' ), 'rps_exportar' ) ) . '">Exportar padrón (CSV)</a></p>';
	}
	echo '</div>';
}
