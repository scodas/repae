<?php
/**
 * Ciclo anual de la membresía (fechas en Ajustes):
 * - Aviso anual (5 de enero): los activos sin la cuota del año pasan a "por renovar" y todos
 *   reciben el aviso de cuota con el descuento por pago temprano.
 * - Recordatorios: a quien todavía no completó la anualidad.
 * - Corte (30 de junio): quien no completó el pago ni tiene una excepción aprobada pasa a inactivo.
 * Cada evento corre una sola vez por año y solo dentro de los 7 días siguientes a su fecha,
 * para que un despliegue a mitad de año no dispare eventos ya vencidos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function rps_ciclo_eventos( $anio ) {
	$ev = array( 'aviso' => $anio . '-' . rps_ajuste( 'aviso_anual' ) );
	foreach ( array_filter( array_map( 'trim', explode( ',', (string) rps_ajuste( 'recordatorios' ) ) ), 'rps_mmdd_valido' ) as $mmdd ) {
		$ev[ 'recordatorio-' . $mmdd ] = $anio . '-' . $mmdd;
	}
	// El corte corre el día siguiente a la fecha límite.
	$ev['corte'] = gmdate( 'Y-m-d', strtotime( $anio . '-' . rps_ajuste( 'fecha_corte' ) . ' +1 day' ) );
	asort( $ev );
	return $ev;
}

/**
 * @param string|null $hoy     Y-m-d (para pruebas); por defecto, hoy en la zona del sitio.
 * @param bool        $simular No cambia nada ni envía correos.
 * @return string[] registro de lo hecho
 */
function rps_ciclo_ejecutar( $hoy = null, $simular = false ) {
	$hoy   = $hoy ?: wp_date( 'Y-m-d' );
	$anio  = (int) substr( $hoy, 0, 4 );
	$hecho = get_option( 'rps_ciclo_hecho', array() );
	$log   = array();
	foreach ( rps_ciclo_eventos( $anio ) as $evento => $fecha ) {
		$clave = $anio . ':' . $evento;
		$dias  = ( strtotime( $hoy ) - strtotime( $fecha ) ) / DAY_IN_SECONDS;
		if ( $dias < 0 || $dias > 7 || ! empty( $hecho[ $clave ] ) ) {
			continue;
		}
		if ( 'aviso' === $evento ) {
			$r = rps_ciclo_aviso( $anio, $simular );
		} elseif ( 'corte' === $evento ) {
			$r = rps_ciclo_corte( $anio, $simular );
		} else {
			$r = rps_ciclo_recordatorio( $anio, $simular );
		}
		$log[] = sprintf( '%s %s (%s): %s', $simular ? '[simulación]' : '', $evento, $fecha, $r );
		if ( ! $simular ) {
			$hecho[ $clave ] = rps_ahora();
			update_option( 'rps_ciclo_hecho', $hecho, false );
			rps_registrar( 0, 'ciclo', "Ciclo anual $anio, $evento: $r" );
		}
	}
	return $log;
}

function rps_socios_en( $estados ) {
	global $wpdb;
	$in = implode( ',', array_fill( 0, count( $estados ), '%s' ) );
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'socios' ) . " WHERE estado IN ($in) ORDER BY numero", $estados ) );
}

function rps_ciclo_aviso( $anio, $simular ) {
	$pasan  = 0;
	$avisos = 0;
	foreach ( rps_socios_en( array( 'activo', 'por_renovar', 'admitido' ) ) as $s ) {
		$st = rps_estado_cuota( $s, $anio );
		if ( $st['completa'] ) {
			continue;
		}
		if ( 'activo' === $s->estado && $st['pagado'] <= 0 ) {
			++$pasan;
			if ( ! $simular ) {
				rps_actualizar( $s->id, array( 'estado' => 'por_renovar' ) );
				rps_registrar( $s->id, 'estado', "Estado: Activo → Por renovar (inicio del año $anio)" );
				$s = rps_obtener( $s->id );
			}
		}
		if ( $s->email ) {
			++$avisos;
			if ( ! $simular ) {
				rps_correo_aviso_anual( $s, $anio );
			}
		}
	}
	return "$pasan pasan a por renovar; $avisos avisos de cuota";
}

function rps_ciclo_recordatorio( $anio, $simular ) {
	$n = 0;
	foreach ( rps_socios_en( array( 'activo', 'por_renovar', 'admitido' ) ) as $s ) {
		$st = rps_estado_cuota( $s, $anio );
		if ( $st['completa'] || $st['excepcion'] || ! $s->email ) {
			continue;
		}
		++$n;
		if ( ! $simular ) {
			rps_correo_recordatorio_cuota( $s, $anio );
		}
	}
	return "$n recordatorios";
}

function rps_ciclo_corte( $anio, $simular ) {
	$n = 0;
	foreach ( rps_socios_en( array( 'activo', 'por_renovar' ) ) as $s ) {
		$st = rps_estado_cuota( $s, $anio );
		if ( $st['completa'] || $st['excepcion'] ) {
			continue;
		}
		++$n;
		if ( ! $simular ) {
			rps_actualizar( $s->id, array( 'estado' => 'inactivo' ) );
			rps_registrar( $s->id, 'estado', sprintf( 'Estado: %s → Inactivo (corte del %s sin la anualidad %d completa)', rps_estado_nombre( $s->estado ), rps_dia_mes( rps_ajuste( 'fecha_corte' ) ), $anio ) );
			if ( $s->email ) {
				rps_correo_pase_inactivo( rps_obtener( $s->id ), $anio );
			}
		}
	}
	return "$n pasan a inactivo";
}
